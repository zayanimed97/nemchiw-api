<?php

namespace Modules\Trips\Actions;

use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Errors\ApiErrorCode;
use Modules\Shared\Errors\ApiException;
use Modules\Shared\Events\CarChanged;
use Modules\Trips\Models\Trip;
use Modules\Trips\Models\TripCar;
use Modules\Trips\Models\TripRequest;
use Modules\Trips\Models\TripRequestMember;
use Modules\Trips\Models\TripRide;
use Modules\Trips\Support\RequestStatus;
use Modules\Trips\Support\RideStatus;
use Modules\Trips\Support\Transport;

/**
 * Campers who drive offer seats; others ask; the driver decides. Everything runs under the trip
 * row lock, with one rule per request: vehicle seats + car seats ≤ its people. A ride takes from
 * the people coming their own way first, then gives seats in the organiser's vehicle back.
 */
final class Carpool
{
    public const MAX_SEATS = 8;

    public function __construct(private readonly ChangeTransport $transport) {}

    /** @param array{seats: int, leavingFrom?: ?string, leavesAt?: ?string} $input */
    public function offer(Trip $trip, string $userId, array $input): TripCar
    {
        return $this->locked($trip->id, function (Trip $trip) use ($userId, $input) {
            if (! in_array($trip->transport ?? Transport::ON_SITE, [Transport::ON_SITE, Transport::BOTH], true)) {
                throw ValidationException::withMessages(['trip' => 'Everyone rides with the organiser on this trip']);
            }
            $request = $this->requestOf($trip, $userId);
            if ($this->carOf($trip->id, $userId) !== null) {
                throw new ApiException(ApiErrorCode::AlreadyInCar, 'You already offer seats on this trip');
            }
            $people = $this->people($request);
            if ($people > 0 && $request->vehicle_seats >= $people) {
                throw new ApiException(ApiErrorCode::NotDriving, 'Your whole party rides with the organiser');
            }
            $car = TripCar::query()->create([
                'trip_id' => $trip->id, 'driver_id' => $userId, 'request_id' => $request->id, 'seats' => $input['seats'],
                'leaving_from' => $input['leavingFrom'] ?? null, 'leaves_at' => $input['leavesAt'] ?? null,
            ]);
            $this->changed($car, 'offered', null, 'driver');

            return $car;
        });
    }

    /** @param array{seats?: int, leavingFrom?: ?string, leavesAt?: ?string} $input */
    public function edit(TripCar $car, string $userId, array $input): TripCar
    {
        return $this->onCar($car, function (TripCar $car) use ($userId, $input) {
            $this->assertDriver($car, $userId);
            if (isset($input['seats']) && $input['seats'] < $car->seatsHeld()) {
                throw new ApiException(ApiErrorCode::CarFull, 'People already ride in these seats', details: ['left' => 0]);
            }
            $map = ['seats' => 'seats', 'leavingFrom' => 'leaving_from', 'leavesAt' => 'leaves_at'];
            $car->fill(collect($map)->filter(fn ($_, $key) => array_key_exists($key, $input))->mapWithKeys(fn ($column, $key) => [$column => $input[$key]])->all())->save();
            $this->changed($car, 'edited', null, 'driver');

            return $car;
        });
    }

    public function remove(TripCar $car, string $userId): TripCar
    {
        return $this->onCar($car, function (TripCar $car) use ($userId) {
            $this->assertDriver($car, $userId);
            $this->takeDown($car, 'driver');

            return $car;
        });
    }

    public function ask(TripCar $car, string $userId, int $seats): TripRide
    {
        return $this->onCar($car, function (TripCar $car, Trip $trip) use ($userId, $seats) {
            $request = $this->requestOf($trip, $userId, leaderOnly: true);
            if ($request->id === $car->request_id) {
                throw new ApiException(ApiErrorCode::Forbidden, 'This is your own car');
            }
            if (TripRide::query()->where('car_id', $car->id)->where('request_id', $request->id)->whereIn('status', RideStatus::LIVE)->exists()) {
                throw new ApiException(ApiErrorCode::AlreadyInCar, 'You already asked this car');
            }
            $this->assertFits($car, $request, $seats);
            $ride = TripRide::query()->create(['car_id' => $car->id, 'request_id' => $request->id, 'seats' => $seats, 'status' => RideStatus::PENDING]);
            $this->changed($car, 'asked', $ride, 'rider');

            return $ride;
        });
    }

    public function accept(TripRide $ride, string $userId): TripRide
    {
        return $this->onRide($ride, function (TripRide $ride, TripCar $car, Trip $trip) use ($userId) {
            $this->assertDriver($car, $userId);
            $this->assertStatus($ride, RideStatus::PENDING);
            $request = TripRequest::query()->findOrFail($ride->request_id);
            $this->assertFits($car, $request, $ride->seats);
            $ownWay = max(0, $this->people($request) - (int) $request->vehicle_seats - $request->rideSeats());
            if ($ride->seats > $ownWay) {
                // Not enough of them were coming their own way: the rest leave the organiser's vehicle.
                $this->transport->setSeats($request, $trip, (int) $request->vehicle_seats - ($ride->seats - $ownWay), 'camper');
            }
            $ride->forceFill(['status' => RideStatus::ACCEPTED, 'decided_at' => now()])->save();
            $this->changed($car, 'accepted', $ride, 'driver');

            return $ride;
        });
    }

    public function decline(TripRide $ride, string $userId): TripRide
    {
        return $this->decide($ride, $userId, 'driver', RideStatus::PENDING, RideStatus::DECLINED, 'declined');
    }

    public function withdraw(TripRide $ride, string $userId): TripRide
    {
        return $this->decide($ride, $userId, 'rider', RideStatus::PENDING, RideStatus::WITHDRAWN, 'withdrawn');
    }

    public function leave(TripRide $ride, string $userId): TripRide
    {
        return $this->decide($ride, $userId, 'rider', RideStatus::ACCEPTED, RideStatus::LEFT, 'left');
    }

    public function removeRider(TripRide $ride, string $userId): TripRide
    {
        return $this->decide($ride, $userId, 'driver', RideStatus::ACCEPTED, RideStatus::REMOVED, 'rider_removed');
    }

    /** Called with the trip locked: the car goes, every live ride in it ends. */
    public function takeDown(TripCar $car, string $by): void
    {
        $car->forceFill(['removed_at' => now()])->save();
        TripRide::query()->where('car_id', $car->id)->whereIn('status', RideStatus::LIVE)
            ->update(['status' => RideStatus::ENDED, 'decided_at' => now()]);
        $this->changed($car, 'removed', null, $by);
    }

    private function decide(TripRide $ride, string $userId, string $who, string $from, string $to, string $change): TripRide
    {
        return $this->onRide($ride, function (TripRide $ride, TripCar $car) use ($userId, $who, $from, $to, $change) {
            if ($who === 'driver') {
                $this->assertDriver($car, $userId);
            } elseif (TripRequest::query()->whereKey($ride->request_id)->value('leader_id') !== $userId) {
                throw new ApiException(ApiErrorCode::Forbidden, 'This is not your ride');
            }
            $this->assertStatus($ride, $from);
            $ride->forceFill(['status' => $to, 'decided_at' => now()])->save();
            $this->changed($car, $change, $ride, $who);

            return $ride;
        });
    }

    private function assertFits(TripCar $car, TripRequest $request, int $seats): void
    {
        $room = $this->people($request) - $request->rideSeats();
        if ($room <= 0 || $seats > $room) {
            throw new ApiException(ApiErrorCode::AlreadyInCar, 'Your people already have seats in cars');
        }
        $left = $car->seatsLeft();
        if ($seats > $left) {
            throw new ApiException(ApiErrorCode::CarFull, 'Not enough seats left in this car', details: ['left' => $left]);
        }
    }

    /** The open, accepted or joined request this person is on (any member), or 403. Never the organiser. */
    private function requestOf(Trip $trip, string $userId, bool $leaderOnly = false): TripRequest
    {
        $request = $trip->organiser_id === $userId ? null : TripRequest::query()
            ->where('trip_id', $trip->id)
            ->whereIn('status', [RequestStatus::ACCEPTED, RequestStatus::JOINED])
            ->when($leaderOnly, fn ($q) => $q->where('leader_id', $userId))
            ->when(! $leaderOnly, fn ($q) => $q->whereIn('id', TripRequestMember::query()->where('user_id', $userId)->select('request_id')))
            ->first();
        if ($request === null) {
            throw new ApiException(ApiErrorCode::NotOnTrip, 'Only people accepted on this trip can do this');
        }

        return $request;
    }

    public function carOf(string $tripId, string $userId): ?TripCar
    {
        return TripCar::query()->where('trip_id', $tripId)->where('driver_id', $userId)->whereNull('removed_at')->first();
    }

    private function people(TripRequest $request): int
    {
        return TripRequestMember::query()->where('request_id', $request->id)->count();
    }

    private function assertDriver(TripCar $car, string $userId): void
    {
        if ($car->driver_id !== $userId) {
            throw new ApiException(ApiErrorCode::Forbidden, 'Only the driver can do this');
        }
    }

    private function assertStatus(TripRide $ride, string $status): void
    {
        if ($ride->status !== $status) {
            throw new ApiException(ApiErrorCode::TripNotOpen, 'This ride has moved on');
        }
    }

    private function changed(TripCar $car, string $change, ?TripRide $ride, string $by): void
    {
        event(new CarChanged($car->id, $car->trip_id, $car->driver_id, $change, $ride?->id, $ride?->request_id, $by));
    }

    /** @param Closure(TripCar, Trip): mixed $work */
    private function onCar(TripCar $car, Closure $work): mixed
    {
        return $this->locked($car->trip_id, function (Trip $trip) use ($car, $work) {
            $car = TripCar::query()->findOrFail($car->id);
            if ($car->removed_at !== null) {
                throw new ApiException(ApiErrorCode::TripNotOpen, 'This car was removed');
            }

            return $work($car, $trip);
        });
    }

    /** @param Closure(TripRide, TripCar, Trip): mixed $work */
    private function onRide(TripRide $ride, Closure $work): mixed
    {
        return $this->onCar($ride->car()->firstOrFail(), fn (TripCar $car, Trip $trip) => $work(TripRide::query()->findOrFail($ride->id), $car, $trip));
    }

    /** @param Closure(Trip): mixed $work */
    private function locked(string $tripId, Closure $work): mixed
    {
        return DB::transaction(function () use ($tripId, $work) {
            $trip = Trip::query()->lockForUpdate()->findOrFail($tripId);
            if (! $trip->starts_at->isFuture()) {
                throw new ApiException(ApiErrorCode::TripNotOpen, 'The trip has started');
            }

            return $work($trip);
        });
    }
}
