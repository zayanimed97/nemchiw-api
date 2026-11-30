<?php

namespace Modules\Trips\Http;

use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Billing\Contracts\TripCredits;
use Modules\Shared\Places\PlaceDirectory;
use Modules\Trips\Actions\SaveTrip;
use Modules\Trips\Models\Trip;
use Modules\Trips\Services\TripPresenter;
use Modules\Trips\Services\TripWeatherChecks;
use Modules\Trips\Models\SeriesHike;
use Modules\Trips\Models\TripHike;
use Modules\Trips\Support\TripKind;
use Modules\Trips\Support\TripStatus;

final class TripsController
{
    public function __construct(private readonly TripPresenter $presenter) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'kind' => ['sometimes', Rule::in(TripKind::ALL)],
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date'],
            'womenOnly' => ['sometimes', 'boolean'],
            'activities' => ['sometimes', 'array', 'max:9'],
            'activities.*' => ['distinct', Rule::in(['hiking', ...TripHike::ACTIVITIES])],
            'difficulty' => ['sometimes', 'array', 'max:4'],
            'difficulty.*' => ['distinct', Rule::in(SeriesHike::DIFFICULTIES)],
            'cursor' => ['sometimes', 'string'],
        ]);
        $size = (int) config('trips.page_size');
        $after = $this->decodeCursor($filters['cursor'] ?? null);
        $trips = Trip::query()
            ->where('status', TripStatus::PUBLISHED)
            ->where('starts_at', '>', now())
            ->when($filters['kind'] ?? null, fn ($q, $kind) => $q->where('kind', $kind))
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->where('starts_at', '>=', CarbonImmutable::parse($from)->utc()))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->where('starts_at', '<', CarbonImmutable::parse($to)->utc()))
            ->when($request->boolean('womenOnly'), fn ($q) => $q->where('women_only', true))
            // Activities add up (a trip with every one picked; hiking = it has a hike); levels widen (any hike at one).
            ->when($filters['activities'] ?? [], function ($q, array $activities) {
                foreach ($activities as $activity) {
                    $activity === 'hiking' ? $q->whereHas('hikes') : $q->whereJsonContains('activities', $activity);
                }
            })
            ->when($filters['difficulty'] ?? [], fn ($q, array $levels) => $q->whereHas('hikes', fn ($h) => $h->whereIn('difficulty', $levels)))
            ->when($after, fn ($q, $after) => $q->where(fn ($q) => $q->where('starts_at', '>', $after[0])
                ->orWhere(fn ($q) => $q->where('starts_at', $after[0])->where('id', '>', $after[1]))))
            ->orderBy('starts_at')->orderBy('id')
            ->limit($size + 1)
            ->get();
        $more = $trips->count() > $size;
        $trips = $trips->take($size);
        $last = $trips->last();

        return new JsonResponse([
            'data' => $this->presenter->summaries($trips),
            'nextCursor' => $more ? $this->encodeCursor($last) : null,
        ]);
    }

    /**
     * Keyset cursor over the stored start (raw, with milliseconds) and id. Laravel's
     * cursorPaginate drops the milliseconds and repeats the last row of a page.
     */
    private function encodeCursor(Trip $trip): string
    {
        return rtrim(strtr(base64_encode(json_encode([$trip->getRawOriginal('starts_at'), $trip->id])), '+/', '-_'), '=');
    }

    /** @return array{0: string, 1: string}|null */
    private function decodeCursor(?string $cursor): ?array
    {
        $value = $cursor === null ? null : json_decode((string) base64_decode(strtr($cursor, '-_', '+/')), true);

        return is_array($value) && count($value) === 2 && is_string($value[0]) && is_string($value[1]) ? $value : null;
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $viewer = $request->user('sanctum')?->getAuthIdentifier();
        $trip = Trip::query()->findOrFail($id);
        abort_if($trip->status === TripStatus::DRAFT && $trip->organiser_id !== $viewer, 404);

        return new JsonResponse($this->presenter->detail($trip, $viewer === null ? null : (string) $viewer));
    }

    public function store(SaveTripRequest $request, SaveTrip $save): JsonResponse
    {
        $userId = (string) $request->user()->getAuthIdentifier();
        $trip = $save->create($userId, $request->validated());

        return new JsonResponse($this->presenter->detail($trip, $userId), 201);
    }

    public function update(SaveTripRequest $request, string $id, SaveTrip $save): JsonResponse
    {
        $userId = (string) $request->user()->getAuthIdentifier();
        $trip = $save->update(Trip::query()->findOrFail($id), $userId, $request->validated());

        return new JsonResponse($this->presenter->detail($trip, $userId));
    }

    /**
     * GET /trips/quote: what publishing (or moving) a trip costs, the organiser's balance, and the
     * forecast for each day. `tripId` (editing): what that trip has already spent.
     */
    public function quote(Request $request, TripCredits $credits, PlaceDirectory $places, TripWeatherChecks $weather): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(TripKind::ALL)],
            'startsAt' => ['required', 'date'],
            'endsAt' => ['required', 'date', 'after:startsAt'],
            'destinationKind' => ['required', 'string', 'max:16'],
            'destinationId' => ['required', 'string', 'max:64'],
            'tripId' => ['nullable', 'string', 'max:26'],
        ]);
        $userId = (string) $request->user()->getAuthIdentifier();
        $starts = CarbonImmutable::parse($data['startsAt']);
        $ends = CarbonImmutable::parse($data['endsAt']);
        $quote = $credits->quote($starts, $ends);
        $certified = in_array($data['kind'], TripKind::CERTIFIED, true);
        $place = $places->find($data['destinationKind'], $data['destinationId']);
        $forecast = $place === null ? null : $weather->now($data['destinationKind'],
            isset($place['latitude']) ? (float) $place['latitude'] : null, isset($place['longitude']) ? (float) $place['longitude'] : null, $starts, $ends);
        $byDate = collect($forecast ?? [])->keyBy('date');
        $trip = isset($data['tripId']) ? Trip::query()->whereKey($data['tripId'])->where('organiser_id', $userId)->first() : null;

        return new JsonResponse([
            'credits' => $certified ? $quote['credits'] : 0,
            'balance' => $credits->balance($userId),
            'spent' => $trip?->credits_spent,
            'weather' => $forecast === null ? 'unavailable' : 'ok',
            'days' => array_map(fn (array $day) => array_merge($day, [
                'credits' => $certified ? $day['credits'] : 0,
                'verdict' => $byDate[$day['date']]['verdict'] ?? null,
                'reasons' => $byDate[$day['date']]['reasons'] ?? [],
            ]), $quote['days']),
        ]);
    }
}
