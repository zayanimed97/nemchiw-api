<?php

namespace Modules\Trips\Services;

use Modules\Bookings\Contracts\Stays;
use Modules\Identity\Contracts\People;
use Modules\Shared\Support\Iso;
use Modules\Trips\Models\Trip;
use Modules\Trips\Models\TripRequest;
use Modules\Trips\Models\TripCar;
use Modules\Trips\Models\TripRequestMember;
use Modules\Trips\Models\TripRide;
use Modules\Trips\Support\RideStatus;
use Modules\Trips\Support\RequestStatus;

/** The organiser's view of the people asking to join a trip. */
final class HostedRequests
{
    public function __construct(private readonly People $people, private readonly TripPresenter $presenter) {}

    /** @return list<array<string, mixed>> */
    public function for(Trip $trip): array
    {
        $requests = TripRequest::query()->with('members')->where('trip_id', $trip->id)
            ->whereIn('status', RequestStatus::OPEN)->orderBy('created_at')->get();
        $profiles = $this->people->publicProfiles(array_values(array_unique([
            ...$requests->pluck('leader_id')->all(),
            ...$requests->filter(fn (TripRequest $r) => $r->party_id !== null)->flatMap(fn (TripRequest $r) => $r->members->pluck('user_id'))->all(),
        ])));
        $detailsOpen = now()->lessThan($trip->ends_at->copy()->addDays((int) config('trips.details_days')));
        $scanned = fn (TripRequest $r) => $r->members->whereNotNull('scanned_at')
            ->sortBy(fn (TripRequestMember $m) => $m->user_id === $r->leader_id ? 0 : 1)->pluck('user_id')->values()->all();
        $cars = TripCar::query()->where('trip_id', $trip->id)->whereNull('removed_at')->get();
        $rides = TripRide::query()->whereIn('car_id', $cars->modelKeys())->where('status', RideStatus::ACCEPTED)->orderBy('decided_at')->get()->groupBy('request_id');
        $drivers = $this->people->publicProfiles($cars->pluck('driver_id')->unique()->values()->all());
        $carsById = $cars->keyBy('id');
        $details = $this->people->participantDetailsFor($requests
            ->filter(fn (TripRequest $r) => $r->status === RequestStatus::JOINED && $detailsOpen)
            ->flatMap($scanned)->unique()->values()->all());

        return $requests->map(fn (TripRequest $r) => [
            'id' => $r->id,
            'status' => $r->status,
            'note' => $r->note,
            'createdAt' => Iso::format($r->created_at),
            'acceptedAt' => $r->accepted_at === null ? null : Iso::format($r->accepted_at),
            'joinedAt' => $r->joined_at === null ? null : Iso::format($r->joined_at),
            'leader' => $profiles[$r->leader_id] ?? null,
            'party' => $r->party_id === null ? null : [
                'size' => $r->members->count(),
                'members' => $r->members->map(fn (TripRequestMember $m) => $profiles[$m->user_id] ?? null)->filter()->values()->all(),
            ],
            'vehicleSeats' => $r->vehicle_seats,
            'pendingVehicleSeats' => $r->pending_vehicle_seats,
            // How its people travel besides the vehicle: seats in other campers' cars, and the car one of them drives.
            'rides' => ($rides[$r->id] ?? collect())->map(fn (TripRide $ride) => [
                'carId' => $ride->car_id,
                'driverName' => (string) ($drivers[$carsById[$ride->car_id]->driver_id]['firstName'] ?? ''),
                'seats' => $ride->seats,
            ])->values()->all(),
            // A party may have several drivers: their cars add up.
            'drives' => ($own = $cars->where('request_id', $r->id))->isEmpty() ? null : [
                'seats' => (int) $own->sum('seats'),
                'seatsLeft' => (int) $own->sum(fn (TripCar $car) => $car->seatsLeft()),
            ],
            'totalTnd' => $trip->price_tnd > 0 ? $trip->price_tnd * max(1, $r->members->count()) : null,
            'history' => $this->history($r->leader_id),
            'members' => $r->members->map(fn (TripRequestMember $m) => [
                'userId' => $m->user_id,
                'scannedAt' => $m->scanned_at === null ? null : Iso::format($m->scanned_at),
            ])->values()->all(),
            'codeSecret' => $r->status === RequestStatus::ACCEPTED ? $r->code_secret : null,
            'report' => $this->presenter->reportBy($r->id, $trip->organiser_id),
            'details' => $r->status === RequestStatus::JOINED && $detailsOpen ? $this->people->participantDetails($r->leader_id) : null,
            'memberDetails' => $r->status === RequestStatus::JOINED && $detailsOpen
                ? collect($scanned($r))->filter(fn (string $id) => isset($details[$id]))->map(fn (string $id) => ['userId' => $id, ...$details[$id]])->values()->all()
                : null,
        ])->values()->all();
    }

    /**
     * One record for trips and stays: what an organiser or a centre sees of a camper.
     *
     * @return array{tripsJoined: int, staysJoined: int, withdrawals: array{pending: int, accepted: int, joined: int}}
     */
    public function history(string $userId): array
    {
        $withdrawals = TripRequest::query()->where('leader_id', $userId)->where('status', RequestStatus::WITHDRAWN)
            ->groupBy('withdrawn_from')->selectRaw('withdrawn_from, count(*) as n')->pluck('n', 'withdrawn_from');
        $stays = app(Stays::class)->historyOf($userId); // lazy: Bookings reads this history back

        return [
            'tripsJoined' => TripRequest::query()->where('leader_id', $userId)->where('status', RequestStatus::JOINED)->count(),
            'staysJoined' => $stays['staysJoined'],
            'withdrawals' => [
                'pending' => (int) ($withdrawals['pending'] ?? 0) + $stays['withdrawals']['pending'],
                'accepted' => (int) ($withdrawals['accepted'] ?? 0) + $stays['withdrawals']['accepted'],
                'joined' => (int) ($withdrawals['joined'] ?? 0) + $stays['withdrawals']['joined'],
            ],
        ];
    }
}
