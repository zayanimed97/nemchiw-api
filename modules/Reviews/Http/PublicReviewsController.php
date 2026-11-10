<?php

namespace Modules\Reviews\Http;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Contracts\People;
use Modules\Reviews\Contracts\Ratings;
use Modules\Reviews\Services\ReviewPresenter;
use Modules\Shared\Places\PlaceDirectory;
use Modules\Trips\Contracts\TripRequests;

/**
 * Public, no sign-in: approved reviews with words and approved camper photos, newest decision
 * first, paged by a keyset cursor (decision time with milliseconds + review id).
 */
final class PublicReviewsController
{
    public function __construct(
        private readonly People $people,
        private readonly PlaceDirectory $places,
        private readonly ReviewPresenter $present,
    ) {}

    public function organiser(Request $request, string $id): JsonResponse
    {
        $query = $this->live('organiser')->where('reviews.organiser_id', strtolower($id));

        return $this->reviews($request, $query, 'organiser');
    }

    /** Every date of a recurring trip: its organiser reviews add up (S.3). */
    public function series(Request $request, string $id, TripRequests $trips): JsonResponse
    {
        $query = $this->live('organiser')->whereIn('reviews.trip_id', $trips->tripIdsOfSeries(strtolower($id)));

        return $this->reviews($request, $query, 'organiser');
    }

    public function place(Request $request, string $kind, string $id): JsonResponse
    {
        return $this->reviews($request, $this->placeQuery($kind, $id, 'place'), 'place');
    }

    public function photos(Request $request, string $kind, string $id): JsonResponse
    {
        $query = $this->placeQuery($kind, $id, 'place', withText: false)->where('review_versions.photos', '!=', '[]');
        [$rows, $next] = $this->page($request, $query);
        $names = $this->firstNames($rows);
        $photos = [];
        foreach ($rows as $row) {
            foreach (json_decode($row->photos, true) as $hash) {
                $photos[] = $this->present->publicPhoto($hash) + [
                    'reviewId' => $row->id,
                    'firstName' => $names[$row->user_id] ?? '',
                    'month' => substr((string) $row->created_at, 0, 7),
                ];
            }
        }

        return new JsonResponse(['data' => $photos, 'nextCursor' => $next]);
    }

    private function placeQuery(string $kind, string $id, string $part, bool $withText = true): Builder
    {
        abort_unless(in_array($kind, array_diff(Ratings::SUBJECTS, ['organiser']), true), 404);

        return $this->live($part, $withText)->where('reviews.place_kind', $kind)->where('reviews.place_id', $id);
    }

    /** Live, not removed, not hidden; with words for that part unless `withText` is false. */
    private function live(string $part, bool $withText = true): Builder
    {
        return DB::table('reviews')
            ->join('review_versions', 'review_versions.id', '=', 'reviews.live_version_id')
            ->whereNull('reviews.removed_at')->whereNull('reviews.hidden_at')
            ->whereNotNull("review_versions.{$part}_stars")
            ->when($withText, fn ($q) => $q->whereNotNull("review_versions.{$part}_text"))
            ->select('reviews.*', 'review_versions.organiser_stars', 'review_versions.organiser_text',
                'review_versions.place_stars', 'review_versions.place_text', 'review_versions.photos',
                'review_versions.decided_at');
    }

    private function reviews(Request $request, Builder $query, string $part): JsonResponse
    {
        [$rows, $next] = $this->page($request, $query);
        $names = $this->firstNames($rows);
        $places = [];

        $data = $rows->map(function ($row) use ($part, $names, &$places) {
            $key = "{$row->place_kind}:{$row->place_id}";
            $places[$key] ??= $this->places->find($row->place_kind, $row->place_id)['name'] ?? [];

            return [
                'id' => $row->id,
                'stars' => (int) $row->{"{$part}_stars"},
                'text' => $row->{"{$part}_text"},
                'firstName' => $names[$row->user_id] ?? '',
                'place' => ['kind' => $row->place_kind, 'id' => $row->place_id, 'name' => $places[$key]],
                'month' => substr((string) $row->created_at, 0, 7),
                'photos' => $part === 'place' ? array_map(fn (string $h) => $this->present->publicPhoto($h), json_decode($row->photos, true)) : [],
            ];
        })->values()->all();

        return new JsonResponse(['data' => $data, 'nextCursor' => $next]);
    }

    /** @return array{Collection<int, object>, ?string} */
    private function page(Request $request, Builder $query): array
    {
        $size = (int) config('reviews.page_size');
        $cursor = $request->query('cursor');
        if (is_string($cursor) && $cursor !== '') {
            $parts = explode('|', (string) base64_decode($cursor, true), 2);
            abort_unless(count($parts) === 2, 422);
            [$at, $id] = $parts;
            $query->where(fn ($q) => $q->where('review_versions.decided_at', '<', $at)
                ->orWhere(fn ($q) => $q->where('review_versions.decided_at', $at)->where('reviews.id', '<', $id)));
        }
        $rows = $query->orderByDesc('review_versions.decided_at')->orderByDesc('reviews.id')->limit($size + 1)->get();
        $page = $rows->take($size);
        $last = $page->last();
        $next = $rows->count() > $size && $last !== null ? base64_encode("{$last->decided_at}|{$last->id}") : null;

        return [$page, $next];
    }

    /** @param Collection<int, object> $rows @return array<string, string> */
    private function firstNames(Collection $rows): array
    {
        return collect($this->people->publicProfiles($rows->pluck('user_id')->unique()->values()->all()))
            ->map(fn (array $p) => (string) ($p['firstName'] ?? ''))->all();
    }
}
