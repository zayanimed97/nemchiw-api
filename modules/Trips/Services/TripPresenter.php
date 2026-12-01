<?php

namespace Modules\Trips\Services;

use Modules\Trips\Models\TripCar;
use Modules\Trips\Models\TripRide;
use Modules\Trips\Support\RideStatus;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Modules\Identity\Contracts\People;
use Modules\Organisers\Contracts\OrganiserRecords;
use Modules\Reviews\Contracts\Ratings;
use Modules\Shared\Support\Iso;
use Modules\Trips\Models\Trip;
use Modules\Trips\Models\TripReport;
use Modules\Trips\Models\TripRequest;
use Modules\Trips\Models\TripRequestMember;
use Modules\Trips\Models\SeriesHike;
use Modules\Trips\Models\TripHike;
use Modules\Trips\Models\TripRoute;
use Modules\Trips\Models\TripSeries;
use Modules\Trips\Models\TripVehicle;
use Modules\Trips\Support\Transport;
use Modules\Trips\Support\RequestStatus;
use Modules\Trips\Support\TripStatus;

/** Builds the app's wire shapes for trips (TripSummary, Trip, MyRequest). */
final class TripPresenter
{
    public function __construct(
        private readonly People $people,
        private readonly OrganiserRecords $records,
        private readonly Ratings $ratings,
    ) {}

    /** @param Collection<int, Trip> $trips @return list<array<string, mixed>> */
    public function summaries(Collection $trips): array
    {
        $organisers = $this->organisers($trips->pluck('organiser_id')->unique()->values()->all());
        $taken = $this->seatsTaken($trips->pluck('id')->all());
        $held = $this->vehicleSeatsHeld($trips->pluck('id')->all());
        (new EloquentCollection($trips->all()))->loadMissing(['vehicles', 'hikes']);
        $this->loadLiveRoutes($trips->flatMap(fn (Trip $t) => $t->hikes->pluck('series_hike_id'))->unique()->values()->all());

        return $trips->map(fn (Trip $trip) => $this->summary($trip, $organisers[$trip->organiser_id], $taken[$trip->id] ?? 0, $held[$trip->id] ?? 0))->values()->all();
    }

    /** @return array<string, mixed> */
    public function detail(Trip $trip, ?string $viewerId): array
    {
        $summary = $this->summaries(collect([$trip]))[0];
        $isOrganiser = $viewerId === $trip->organiser_id;
        $mine = $viewerId === null ? null : $this->latestRequestOf($trip, $viewerId);
        $status = $mine?->status;

        $organiserOnly = $isOrganiser ? ['tripContact' => $trip->contact_phone === null ? null : [
            'name' => $trip->contact_name, 'phone' => $trip->contact_phone, 'locale' => $trip->contact_locale ?? 'ar',
        ]] : [];

        $onTrip = $isOrganiser || in_array($status, [RequestStatus::ACCEPTED, RequestStatus::JOINED], true);
        // Carpools: for the organiser and people accepted on the trip only (kept offline with my trips).
        $carpool = $onTrip && $viewerId !== null ? ['cars' => $this->cars($trip, $viewerId, $mine)] : [];

        return array_merge($summary, $organiserOnly, $carpool, [
            'creditsSpent' => $isOrganiser ? $trip->credits_spent : null,
            'datesLocked' => $trip->first_accepted_at !== null,
            // The organiser's own words: for the organiser and the people who had a request only.
            'cancelReason' => $isOrganiser || $mine !== null ? $trip->cancel_reason : null,
            'cancelledBy' => $trip->cancelled_by,
            'description' => $trip->description,
            'meetup' => $isOrganiser || in_array($status, [RequestStatus::ACCEPTED, RequestStatus::JOINED], true)
                ? ['url' => $trip->meetup_url, 'at' => Iso::format($trip->meetup_at), ...$this->point($trip->meetup_lat, $trip->meetup_lng)]
                : null,
            'driversMeetup' => $trip->drivers_meetup_url !== null
                && ($isOrganiser || in_array($status, [RequestStatus::ACCEPTED, RequestStatus::JOINED], true))
                ? ['url' => $trip->drivers_meetup_url, 'at' => Iso::format($trip->drivers_meetup_at), ...$this->point($trip->drivers_meetup_lat, $trip->drivers_meetup_lng)]
                : null,
            'myRequest' => $mine === null ? null : $this->myRequest($mine, $viewerId),
            'note' => $trip->note,
            // Each hike with its route. The line and its meeting points: for the organiser and campers who were
            // accepted, to keep offline. Only for dates starting within a week, so a weekly hike doesn't send it 20 times.
            'hikes' => (function () use ($trip, $isOrganiser, $status) {
                $detail = ($isOrganiser || in_array($status, [RequestStatus::ACCEPTED, RequestStatus::JOINED], true))
                    && $trip->starts_at->lessThanOrEqualTo(now()->addDays(self::ROUTE_DETAIL_DAYS));

                return $trip->hikes->map(fn (TripHike $h) => $this->hikeSummary($h) + [
                    'route' => $this->routeSummary($this->liveRoute($h->series_hike_id)),
                    'routeDetail' => $detail ? $this->routeDetail($this->liveRoute($h->series_hike_id)) : null,
                ])->values()->all();
            })(),
            'series' => $trip->series_id === null ? null : [
                'id' => $trip->series_id,
                'dates' => Trip::query()->where('series_id', $trip->series_id)->where('id', '!=', $trip->id)
                    ->where('status', TripStatus::PUBLISHED)->where('starts_at', '>', now())
                    ->orderBy('starts_at')->get(['id', 'starts_at'])
                    ->map(fn (Trip $t) => ['tripId' => $t->id, 'startsAt' => Iso::format($t->starts_at)])->values()->all(),
                'rating' => (function () use ($trip) {
                    $r = $this->ratings->for('series', [$trip->series_id])[$trip->series_id];

                    return ['average' => $r['average'], 'count' => $r['ratings']];
                })(),
            ],
            'contact' => $status === RequestStatus::JOINED
                ? ['phone' => $this->records->isCertified($trip->organiser_id)
                    ? ($this->records->publicPhone($trip->organiser_id) ?? $this->people->phone($trip->organiser_id))
                    : $this->people->phone($trip->organiser_id)]
                : null,
        ]);
    }

    private const ROUTE_DETAIL_DAYS = 7;

    /** @var array<string, TripRoute|null> live route per series hike, for one response */
    private array $liveRoutes = [];

    private function liveRoute(?string $seriesHikeId): ?TripRoute
    {
        if ($seriesHikeId === null) {
            return null;
        }
        if (! array_key_exists($seriesHikeId, $this->liveRoutes)) {
            $this->liveRoutes[$seriesHikeId] = TripRoute::liveFor($seriesHikeId);
        }

        return $this->liveRoutes[$seriesHikeId];
    }

    /** @param list<string> $seriesHikeIds one query for a page of trips */
    private function loadLiveRoutes(array $seriesHikeIds): void
    {
        $missing = array_values(array_filter($seriesHikeIds, fn (string $id) => ! array_key_exists($id, $this->liveRoutes)));
        if ($missing === []) {
            return;
        }
        $live = TripRoute::query()->whereIn('series_hike_id', $missing)->where('status', TripRoute::LIVE)->get()->keyBy('series_hike_id');
        foreach ($missing as $id) {
            $this->liveRoutes[$id] = $live->get($id);
        }
    }

    /** A hike as Find and the trip page show it: the route's length and climb once live, else the estimates. @return array<string, mixed> */
    private function hikeSummary(TripHike $hike): array
    {
        $route = $this->liveRoute($hike->series_hike_id);

        return [
            'id' => $hike->id, 'seriesHikeId' => $hike->series_hike_id, 'day' => $hike->day,
            'startsAt' => Iso::format($hike->starts_at), 'endsAt' => Iso::format($hike->ends_at),
            'difficulty' => $hike->difficulty,
            'distanceM' => $route?->length_m ?? $hike->distance_m,
            'climbM' => $route?->climb_m ?? $hike->climb_m,
        ];
    }

    /** @return array{id: string, lengthM: int, climbM: int, meetingPoints: int, status: string}|null */
    public function routeSummary(?TripRoute $route): ?array
    {
        return $route === null ? null : ['id' => $route->id, 'lengthM' => $route->length_m, 'climbM' => $route->climb_m,
            'meetingPoints' => count($route->meeting_points), 'status' => $route->status];
    }

    /** @return array{id: string, points: list<array>, meetingPoints: list<array>, corridorUrl: ?string}|null */
    public function routeDetail(?TripRoute $route): ?array
    {
        return $route === null ? null : ['id' => $route->id, 'points' => $route->points, 'meetingPoints' => $route->meeting_points,
            'corridorUrl' => ($hash = $route->corridor_hash ?? $this->previousCorridor($route)) === null ? null : url("/media/corridors/{$hash}.pmtiles")];
    }

    /** A re-recorded route has no corridor until the next cut: the series' last one stands in meanwhile. */
    private function previousCorridor(TripRoute $route): ?string
    {
        return TripRoute::query()->where('series_hike_id', $route->series_hike_id)->whereNotNull('corridor_hash')
            ->latest('created_at')->value('corridor_hash');
    }

    /** A prepared trip and its dates, for its organiser. @return array<string, mixed> */
    public function series(TripSeries $series): array
    {
        $dates = $series->dates()->orderBy('starts_at')->get();
        $taken = $this->seatsTaken($dates->pluck('id')->all());

        return [
            'id' => $series->id,
            'kind' => $series->kind,
            'title' => $series->title,
            'description' => $series->description,
            'destination' => array_merge(['kind' => $series->destination_kind, 'id' => $series->destination_id], $series->destination),
            'activities' => $series->activities ?? [],
            // Each hike with its live route, or the latest one (pending, rejected) so the organiser sees where it stands.
            'hikes' => $series->hikes()->get()->map(fn (SeriesHike $h) => [
                'id' => $h->id, 'day' => $h->day, 'startsTime' => $h->starts_time, 'endsTime' => $h->ends_time,
                'difficulty' => $h->difficulty,
                'route' => $this->routeSummary(TripRoute::liveFor($h->id)
                    ?? TripRoute::query()->where('series_hike_id', $h->id)->latest('created_at')->first()),
            ])->values()->all(),
            'dates' => $dates->map(fn (Trip $t) => [
                'tripId' => $t->id, 'startsAt' => Iso::format($t->starts_at), 'seats' => $t->seats,
                'seatsTaken' => $taken[$t->id] ?? 0, 'status' => $t->status,
            ])->values()->all(),
        ];
    }

    /** @return array{id: string, status: string, note: ?string, createdAt: string, acceptedAt: ?string, joinedAt: ?string, report: ?array{reason: string, status: string}, partyId: ?string, role: 'leader'|'member', members: int} */
    public function myRequest(TripRequest $request, ?string $viewerId = null): array
    {
        return [
            'id' => $request->id,
            'status' => $request->status,
            'vehicleSeats' => $request->vehicle_seats,
            'pendingVehicleSeats' => $request->pending_vehicle_seats,
            'rideSeats' => $request->rideSeats(),
            'note' => $request->note,
            'createdAt' => Iso::format($request->created_at),
            'acceptedAt' => $request->accepted_at === null ? null : Iso::format($request->accepted_at),
            'joinedAt' => $request->joined_at === null ? null : Iso::format($request->joined_at),
            'report' => $viewerId === null ? null : $this->reportBy($request->id, $viewerId),
            'partyId' => $request->party_id,
            'role' => $viewerId === null || $request->leader_id === $viewerId ? 'leader' : 'member',
            'members' => $request->members()->count(),
        ];
    }

    /** @return array{reason: string, status: string}|null */
    public function reportBy(string $requestId, string $userId): ?array
    {
        $report = TripReport::query()->where('request_id', $requestId)->where('reporter_id', $userId)->latest('created_at')->first();

        return $report === null ? null : ['reason' => $report->reason, 'status' => $report->status];
    }

    public function latestRequestOf(Trip $trip, string $userId): ?TripRequest
    {
        return TripRequest::query()->where('trip_id', $trip->id)
            ->whereIn('id', TripRequestMember::query()->where('user_id', $userId)->select('request_id'))
            ->latest('created_at')->latest('id')->first();
    }

    /** @param array{id: string, firstName: ?string, photo: mixed, certified: bool, record: array<string, int>} $organiser */
    private function summary(Trip $trip, array $organiser, int $taken, int $held = 0): array
    {
        return [
            'id' => $trip->id,
            'kind' => $trip->kind,
            'title' => $trip->title,
            'destination' => array_merge(['kind' => $trip->destination_kind, 'id' => $trip->destination_id], $trip->destination),
            'startsAt' => Iso::format($trip->starts_at),
            'endsAt' => Iso::format($trip->ends_at),
            'seats' => $trip->seats,
            'seatsTaken' => $taken,
            'priceTnd' => $trip->price_tnd,
            'womenOnly' => $trip->women_only,
            'verifiedOnly' => $trip->verified_only || $trip->women_only,
            'transport' => $trip->transport ?? Transport::ON_SITE,
            'vehicles' => $trip->vehicles->map(fn (TripVehicle $v) => ['type' => $v->type, 'seats' => $v->seats])->values()->all(),
            'vehicleSeatsHeld' => $held,
            'getThere' => $this->getThere($trip),
            'activities' => $trip->activities ?? [],
            'hikes' => $trip->hikes->map(fn (TripHike $h) => $this->hikeSummary($h))->values()->all(),
            'status' => $trip->status,
            'organiser' => $organiser,
        ];
    }

    /** @param list<string> $ids @return array<string, array<string, mixed>> */
    private function organisers(array $ids): array
    {
        $profiles = $this->people->publicProfiles($ids);
        $cards = $this->records->cards($ids);

        return collect($ids)->mapWithKeys(fn (string $id) => [$id => [
            'id' => $id,
            'firstName' => $profiles[$id]['firstName'] ?? null,
            'photo' => $profiles[$id]['photo'] ?? null,
            'gender' => $profiles[$id]['gender'] ?? null,
            'certified' => $cards[$id]['certified'],
            'record' => $cards[$id]['record'],
        ]])->all();
    }

    /** @param list<string> $tripIds @return array<string, int> vehicle seats held from accept, per trip */
    /**
     * The trip's cars. The driver sees every live ask and rider in their car; others see only their
     * own request's latest ride in each car.
     *
     * @return list<array<string, mixed>>
     */
    private function cars(Trip $trip, string $viewerId, ?TripRequest $mine): array
    {
        $cars = TripCar::query()->where('trip_id', $trip->id)->whereNull('removed_at')->orderBy('created_at')->orderBy('id')->get();
        if ($cars->isEmpty()) {
            return [];
        }
        $rides = TripRide::query()->whereIn('car_id', $cars->modelKeys())->orderByDesc('created_at')->orderByDesc('id')->get();
        $members = TripRequestMember::query()->whereIn('request_id', $rides->pluck('request_id')->unique()->values()->all())->get()->groupBy('request_id');
        $profiles = $this->people->publicProfiles(array_values(array_unique([...$cars->pluck('driver_id')->all(), ...$members->flatten()->pluck('user_id')->all()])));
        $view = fn (TripRide $ride) => [
            'id' => $ride->id,
            'requestId' => $ride->request_id,
            'seats' => $ride->seats,
            'status' => $ride->status,
            'people' => ($members[$ride->request_id] ?? collect())->map(fn (TripRequestMember $m) => $profiles[$m->user_id] ?? null)->filter()->values()->all(),
        ];

        return $cars->map(function (TripCar $car) use ($rides, $viewerId, $mine, $profiles, $view) {
            $inCar = $rides->where('car_id', $car->id);
            $held = (int) $inCar->where('status', RideStatus::ACCEPTED)->sum('seats');
            $shown = $car->driver_id === $viewerId
                ? $inCar->whereIn('status', RideStatus::LIVE)->sortBy('created_at')
                : $inCar->where('request_id', $mine?->id)->take(1);

            return [
                'id' => $car->id,
                'driver' => $profiles[$car->driver_id] ?? null,
                'seats' => $car->seats,
                'seatsLeft' => max(0, $car->seats - $held),
                'leavingFrom' => $car->leaving_from,
                'leavesAt' => $car->leaves_at === null ? null : Iso::format($car->leaves_at),
                'mine' => $car->driver_id === $viewerId,
                'rides' => $shown->map($view)->values()->all(),
            ];
        })->values()->all();
    }

    /** @return array{lat: float|null, lng: float|null} */
    private function point(mixed $lat, mixed $lng): array
    {
        return ['lat' => $lat === null ? null : (float) $lat, 'lng' => $lng === null ? null : (float) $lng];
    }

    /**
     * Road distance and drive time to the camp from each meeting point that has one, the departure first.
     *
     * @return list<array{from: string, km: int, minutes: int, estimated: bool}>
     */
    private function getThere(Trip $trip): array
    {
        $lines = [];
        foreach (['meetup' => 'meetup_route', 'drivers' => 'drivers_route'] as $from => $prefix) {
            if ($trip->{"{$prefix}_km"} !== null) {
                $lines[] = ['from' => $from, 'km' => (int) $trip->{"{$prefix}_km"}, 'minutes' => (int) $trip->{"{$prefix}_min"}, 'estimated' => (bool) $trip->route_estimated];
            }
        }

        return $lines;
    }

    private function vehicleSeatsHeld(array $tripIds): array
    {
        return TripRequest::query()->whereIn('trip_id', $tripIds)
            ->whereIn('status', [RequestStatus::ACCEPTED, RequestStatus::JOINED])
            ->groupBy('trip_id')->selectRaw('trip_id, sum(vehicle_seats) as held')
            ->pluck('held', 'trip_id')->map(fn ($n) => (int) $n)->all();
    }

    /** @param list<string> $tripIds @return array<string, int> */
    private function seatsTaken(array $tripIds): array
    {
        return TripRequestMember::query()
            ->join('trip_requests', 'trip_requests.id', '=', 'trip_request_members.request_id')
            ->whereIn('trip_requests.trip_id', $tripIds)
            ->where('trip_requests.status', RequestStatus::JOINED)
            ->groupBy('trip_requests.trip_id')
            ->selectRaw('trip_requests.trip_id as trip_id, count(*) as taken')
            ->pluck('taken', 'trip_id')
            ->map(fn ($n) => (int) $n)
            ->all();
    }
}
