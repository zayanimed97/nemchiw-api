<?php

namespace Modules\Trips\Services;

use Modules\Trips\Models\TripCar;
use Modules\Trips\Models\TripRide;
use Modules\Trips\Support\RideStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Modules\Identity\Contracts\People;
use Modules\Shared\Support\Iso;
use Modules\Trips\Actions\RequestTransitions;
use Modules\Trips\Contracts\TripRequests;
use Modules\Trips\Models\Trip;
use Modules\Trips\Models\TripRequest;
use Modules\Trips\Models\TripRequestMember;
use Modules\Trips\Support\RequestStatus;
use Modules\Trips\Support\TripStatus;

final class EloquentTripRequests implements TripRequests
{
    public function __construct(private readonly RequestTransitions $transitions, private readonly People $people) {}

    public function car(string $carId): ?array
    {
        $car = TripCar::query()->find($carId);
        if ($car === null) {
            return null;
        }
        $rides = TripRide::query()->where('car_id', $car->id)->get();

        return [
            'carId' => $car->id,
            'tripId' => $car->trip_id,
            'driverId' => $car->driver_id,
            'requestId' => $car->request_id,
            'seats' => $car->seats,
            'removed' => $car->removed_at !== null,
            'riderRequestIds' => $rides->where('status', RideStatus::ACCEPTED)->pluck('request_id')->values()->all(),
            'endedByRemoval' => $car->removed_at === null ? [] : $rides
                ->filter(fn (TripRide $r) => $r->status === RideStatus::ENDED && $r->decided_at?->equalTo($car->removed_at))
                ->pluck('request_id')->values()->all(),
        ];
    }

    public function ride(string $rideId): ?array
    {
        $ride = TripRide::query()->find($rideId);

        return $ride === null ? null : [
            'rideId' => $ride->id, 'carId' => $ride->car_id, 'requestId' => $ride->request_id, 'seats' => $ride->seats, 'status' => $ride->status,
        ];
    }

    public function context(array $requestIds): array
    {
        if ($requestIds === []) {
            return [];
        }

        $members = TripRequestMember::query()->whereIn('request_id', $requestIds)->orderBy('user_id')->get(['request_id', 'user_id'])
            ->groupBy('request_id')->map(fn ($rows) => $rows->pluck('user_id')->map(fn ($id) => (string) $id)->values()->all());

        return TripRequest::query()->with('trip')->whereIn('id', $requestIds)->get()
            ->mapWithKeys(fn (TripRequest $r) => [$r->id => [
                'requestId' => $r->id,
                'tripId' => $r->trip_id,
                'tripTitle' => $r->trip->title,
                'tripKind' => $r->trip->kind,
                'startsAt' => Iso::format($r->trip->starts_at),
                'endsAt' => Iso::format($r->trip->ends_at),
                'meetupAt' => Iso::format($r->trip->meetup_at),
                'tripStatus' => $r->trip->status,
                'requestStatus' => $r->status,
                'leaderId' => $r->leader_id,
                'organiserId' => $r->trip->organiser_id,
                'memberIds' => $members[$r->id] ?? [],
                'partyId' => $r->party_id === null ? null : (string) $r->party_id,
            ]])
            ->all();
    }

    public function summaries(array $tripIds): array
    {
        if ($tripIds === []) {
            return [];
        }

        return Trip::query()->whereKey($tripIds)->get()->mapWithKeys(fn (Trip $t) => [$t->id => [
            'id' => $t->id, 'title' => $t->title, 'kind' => $t->kind,
            'startsAt' => Iso::format($t->starts_at), 'endsAt' => Iso::format($t->ends_at),
        ]])->all();
    }

    public function trip(string $tripId): ?array
    {
        $trip = Trip::query()->find($tripId);

        return $trip === null ? null : [
            'tripId' => $trip->id,
            'title' => $trip->title,
            'kind' => $trip->kind,
            'organiserId' => $trip->organiser_id,
            'startsAt' => Iso::format($trip->starts_at),
            'endsAt' => Iso::format($trip->ends_at),
            'meetupAt' => Iso::format($trip->meetup_at),
            'status' => $trip->status,
            'seats' => $trip->seats,
            'joined' => $trip->joinedCount(),
            'womenOnly' => $trip->women_only,
            'verifiedOnly' => $trip->verified_only || $trip->women_only,
            'place' => $this->placeName($trip),
            'placeKind' => $trip->destination_kind,
            'placeId' => $trip->destination_id,
            'latitude' => isset($trip->destination['latitude']) ? (float) $trip->destination['latitude'] : null,
            'longitude' => isset($trip->destination['longitude']) ? (float) $trip->destination['longitude'] : null,
            'placeNames' => (array) ($trip->destination['name'] ?? []),
            'contact' => $trip->contact_phone === null ? null : ['name' => (string) $trip->contact_name, 'phone' => $trip->contact_phone, 'locale' => $trip->contact_locale ?? 'ar'],
            'cancelReason' => $trip->cancel_reason,
            'cancelledBy' => $trip->cancelled_by,
        ];
    }

    private function placeName(Trip $trip): string
    {
        return (string) ($trip->destination['name']['en'] ?? collect($trip->destination['name'] ?? [])->first() ?? $trip->title);
    }

    public function requestsOfTrip(string $tripId, array $statuses): array
    {
        return TripRequest::query()->where('trip_id', $tripId)->whereIn('status', $statuses)->orderBy('id')->get()
            ->map(fn (TripRequest $r) => ['requestId' => $r->id, 'leaderId' => $r->leader_id, 'status' => $r->status])
            ->values()
            ->all();
    }

    public function blockingRequestFor(string $tripId, string $userId): ?string
    {
        $id = $this->transitions->blockingRequests($tripId, [$userId])->orderBy('id')->value('id');

        return $id === null ? null : (string) $id;
    }

    public function removePartyMember(string $requestId, string $userId, string $by): void
    {
        $this->transitions->removeMember($requestId, $userId, $by);
    }

    public function changeLeader(string $requestId, string $leaderId): void
    {
        $this->transitions->changeLeader($requestId, $leaderId);
    }

    public function partyIdOf(string $requestId): ?string
    {
        $id = TripRequest::query()->whereKey($requestId)->value('party_id');

        return $id === null ? null : (string) $id;
    }

    public function withdrawForParty(string $requestId): void
    {
        $this->transitions->withdrawForParty($requestId);
    }

    public function sharedTrips(string $a, string $b): array
    {
        $scanned = fn (string $user) => TripRequestMember::query()
            ->join('trip_requests', 'trip_requests.id', '=', 'trip_request_members.request_id')
            ->where('trip_request_members.user_id', $user)->whereNotNull('trip_request_members.scanned_at')
            ->select('trip_requests.trip_id');
        $trips = Trip::query()->whereIn('id', $scanned($a))->whereIn('id', $scanned($b))
            ->orderByDesc('starts_at')->orderByDesc('id')->get();
        if ($trips->isEmpty()) {
            return [];
        }

        $people = TripRequestMember::query()
            ->join('trip_requests', 'trip_requests.id', '=', 'trip_request_members.request_id')
            ->whereIn('trip_requests.trip_id', $trips->pluck('id'))->whereNotNull('trip_request_members.scanned_at')
            ->whereNotIn('trip_request_members.user_id', [$a, $b])
            ->orderBy('trip_request_members.user_id')->get(['trip_requests.trip_id', 'trip_request_members.user_id'])
            ->groupBy('trip_id')->map(fn ($rows) => $rows->pluck('user_id')->unique()->values());
        $names = $this->people->publicProfiles($people->map(fn ($ids) => $ids->first())->unique()->values()->all());

        return $trips->map(fn (Trip $t) => [
            'tripId' => $t->id,
            'title' => $t->title,
            'place' => $this->placeName($t),
            'startsAt' => Iso::format($t->starts_at),
            'cover' => is_string($t->destination['cover'] ?? null) ? $t->destination['cover'] : null,
            'others' => ($people[$t->id] ?? collect())->count(),
            'otherName' => ($first = ($people[$t->id] ?? collect())->first()) === null ? null : ($names[$first]['firstName'] ?? null),
        ])->values()->all();
    }

    public function sharedTripCounts(string $userId, array $otherIds): array
    {
        $counts = array_fill_keys($otherIds, 0);
        if ($otherIds === []) {
            return $counts;
        }

        $mine = TripRequestMember::query()
            ->join('trip_requests', 'trip_requests.id', '=', 'trip_request_members.request_id')
            ->where('trip_request_members.user_id', $userId)->whereNotNull('trip_request_members.scanned_at')
            ->select('trip_requests.trip_id');
        TripRequestMember::query()
            ->join('trip_requests', 'trip_requests.id', '=', 'trip_request_members.request_id')
            ->whereIn('trip_request_members.user_id', $otherIds)->whereNotNull('trip_request_members.scanned_at')
            ->whereIn('trip_requests.trip_id', $mine)
            ->selectRaw('trip_request_members.user_id as other, count(distinct trip_requests.trip_id) as shared')
            ->groupBy('trip_request_members.user_id')->get()
            ->each(function ($row) use (&$counts) {
                $counts[(string) $row->other] = (int) $row->shared;
            });

        return $counts;
    }

    public function reviewable(string $tripId, string $userId): ?array
    {
        $trip = Trip::query()->where('status', TripStatus::FINISHED)->find(strtolower($tripId));
        if ($trip === null || $trip->organiser_id === $userId || ! $this->scannedOn($trip->id)->where('trip_request_members.user_id', $userId)->exists()) {
            return null;
        }

        return [
            'tripId' => $trip->id,
            'organiserId' => $trip->organiser_id,
            'placeKind' => $trip->destination_kind,
            'placeId' => $trip->destination_id,
            'placeName' => $trip->destination['name'] ?? [],
            'endsAt' => Iso::format($trip->ends_at),
        ];
    }

    public function finishedEndingBetween(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $trips = Trip::query()->where('status', TripStatus::FINISHED)
            // Bound as strings: the default binding format drops milliseconds.
            ->where('ends_at', '>=', $from->utc()->format('Y-m-d H:i:s.v'))
            ->where('ends_at', '<', $to->utc()->format('Y-m-d H:i:s.v'))
            ->orderBy('ends_at')->orderBy('id')->get();
        $names = $this->people->publicProfiles($trips->pluck('organiser_id')->unique()->values()->all());

        return $trips->map(fn (Trip $trip) => [
            'tripId' => $trip->id,
            'organiserId' => $trip->organiser_id,
            'organiserName' => $names[$trip->organiser_id]['firstName'] ?? null,
            'placeName' => $trip->destination['name'] ?? [],
            'memberIds' => $this->scannedOn($trip->id)->orderBy('trip_request_members.id')->pluck('trip_request_members.user_id')->all(),
        ])->values()->all();
    }

    public function seriesOf(string $tripId): ?string
    {
        return Trip::query()->whereKey($tripId)->value('series_id');
    }

    public function tripIdsOfSeries(string $seriesId): array
    {
        return Trip::query()->where('series_id', $seriesId)->pluck('id')->all();
    }

    public function wentTo(string $kind, string $placeId): int
    {
        return TripRequestMember::query()
            ->join('trip_requests', 'trip_requests.id', '=', 'trip_request_members.request_id')
            ->join('trips', 'trips.id', '=', 'trip_requests.trip_id')
            ->where('trips.status', TripStatus::FINISHED)
            ->where('trips.destination_kind', $kind)
            ->where('trips.destination_id', $placeId)
            ->where('trip_requests.status', RequestStatus::JOINED)
            ->whereNotNull('trip_request_members.scanned_at')
            ->count();
    }

    /** @return Builder<TripRequestMember> scanned members of joined requests of the trip */
    private function scannedOn(string $tripId): Builder
    {
        return TripRequestMember::query()
            ->join('trip_requests', 'trip_requests.id', '=', 'trip_request_members.request_id')
            ->where('trip_requests.trip_id', $tripId)
            ->where('trip_requests.status', RequestStatus::JOINED)
            ->whereNotNull('trip_request_members.scanned_at');
    }

    public function scannedMembers(string $requestId): ?array
    {
        $request = TripRequest::query()->with('trip')->find($requestId);
        if ($request === null) {
            return null;
        }

        return [
            'tripId' => $request->trip_id,
            'organiserId' => $request->trip->organiser_id,
            'priceTnd' => $request->trip->price_tnd === null ? null : (int) $request->trip->price_tnd,
            'members' => TripRequestMember::query()->where('request_id', $requestId)->whereNotNull('scanned_at')->orderBy('id')->get()
                ->map(fn (TripRequestMember $m) => ['userId' => $m->user_id, 'scannedAt' => Iso::format($m->scanned_at)])
                ->values()->all(),
        ];
    }

    public function camperHistory(string $userId): array
    {
        return app(HostedRequests::class)->history($userId);
    }
}
