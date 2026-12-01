<?php

namespace Modules\Trips\Actions;

use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Errors\ApiErrorCode;
use Modules\Shared\Errors\ApiException;
use Modules\Shared\Events\RequestChanged;
use Modules\Trips\Models\Trip;
use Modules\Trips\Models\TripCar;
use Modules\Trips\Models\TripRequest;
use Modules\Trips\Support\RequestStatus;
use Modules\Trips\Support\Transport;

/**
 * How a request's people get there, after asking (trips with a vehicle and drivers only).
 * Fewer vehicle seats: at once. More: at once while the request is pending (if they fit),
 * else an ask the organiser accepts or declines; until then nothing is held.
 */
final class ChangeTransport
{
    public function __construct(private readonly RequestTransitions $transitions) {}

    public function change(TripRequest $request, string $actorId, int $seats): TripRequest
    {
        return $this->onRequest($request, function (TripRequest $request, Trip $trip) use ($actorId, $seats) {
            $this->assertLeader($request, $actorId);
            $this->assertChangeable($request, $trip);
            $people = $request->members()->count();
            if ($trip->transport !== Transport::BOTH || $seats < 0 || $seats > $people) {
                throw ValidationException::withMessages(['vehicleSeats' => 'That many people can\'t ride in the vehicle on this trip']);
            }
            if ($request->pending_vehicle_seats !== null) {
                throw new ApiException(ApiErrorCode::ChangePending, 'A change is already waiting for the organiser');
            }
            $current = (int) $request->vehicle_seats;
            if ($seats > $current) {
                $this->assertRoom($request, $seats, $people);
            }
            if ($seats === $current) {
                return;
            }
            if ($request->status === RequestStatus::PENDING) {
                // Nothing is held before the accept: more seats must fit now, as the ask did; fewer always go.
                if ($seats > $current) {
                    $this->transitions->assertVehicleFits($trip, $seats);
                }
                $this->setSeats($request, $trip, $seats, 'camper');
            } elseif ($seats < $current) {
                $this->setSeats($request, $trip, $seats, 'camper');
            } else {
                $request->forceFill(['pending_vehicle_seats' => $seats, 'pending_vehicle_at' => now()])->save();
                $this->changed($request, $trip, 'transport_asked', 'camper', $seats);
            }
        });
    }

    /** Fewer seats, without the organiser: also used when a ride takes seats from the vehicle. */
    public function setSeats(TripRequest $request, Trip $trip, int $seats, string $by): void
    {
        $request->forceFill(['vehicle_seats' => $seats])->save();
        $this->changed($request, $trip, 'transport_changed', $by, $seats);
    }

    public function accept(TripRequest $request, string $organiserId): TripRequest
    {
        return $this->onRequest($request, function (TripRequest $request, Trip $trip) use ($organiserId) {
            $this->assertOrganiser($trip, $organiserId);
            $pending = $this->pending($request);
            $this->assertChangeable($request, $trip);
            $people = $request->members()->count();
            $this->assertRoom($request, $pending, $people);
            $this->transitions->assertVehicleFits($trip, $pending - (int) $request->vehicle_seats);
            if ($pending >= $people) {
                // The whole party rides with the organiser now: their car (no riders, checked above) goes quietly.
                TripCar::query()->where('request_id', $request->id)->whereNull('removed_at')->get()
                    ->each(fn (TripCar $car) => RideCascade::takeDown($car, 'system'));
            }
            $request->forceFill(['vehicle_seats' => $pending, 'pending_vehicle_seats' => null, 'pending_vehicle_at' => null])->save();
            $this->changed($request, $trip, 'transport_accepted', 'organiser', $pending);
        });
    }

    public function decline(TripRequest $request, string $organiserId): TripRequest
    {
        return $this->onRequest($request, function (TripRequest $request, Trip $trip) use ($organiserId) {
            $this->assertOrganiser($trip, $organiserId);
            $seats = $this->pending($request);
            $request->forceFill(['pending_vehicle_seats' => null, 'pending_vehicle_at' => null])->save();
            $this->changed($request, $trip, 'transport_declined', 'organiser', $seats);
        });
    }

    public function cancel(TripRequest $request, string $actorId): TripRequest
    {
        return $this->onRequest($request, function (TripRequest $request) use ($actorId) {
            $this->assertLeader($request, $actorId);
            $this->pending($request);
            $request->forceFill(['pending_vehicle_seats' => null, 'pending_vehicle_at' => null])->save();
        });
    }

    /** Hourly, once trips have started: asks nobody answered just go (no push). */
    public static function lapseStarted(): void
    {
        TripRequest::query()->whereNotNull('pending_vehicle_seats')
            ->whereIn('trip_id', Trip::query()->where('starts_at', '<=', now())->select('id'))
            ->update(['pending_vehicle_seats' => null, 'pending_vehicle_at' => null]);
    }

    /** Vehicle seats + car seats ≤ people; a party can't all ride the vehicle while its car carries others. */
    private function assertRoom(TripRequest $request, int $seats, int $people): void
    {
        if ($seats + $request->rideSeats() > $people) {
            throw new ApiException(ApiErrorCode::AlreadyInCar, 'Some of them ride in a car: leave it first');
        }
        if ($seats >= $people) {
            $carried = TripCar::query()->where('request_id', $request->id)->whereNull('removed_at')->get()
                ->contains(fn (TripCar $car) => $car->seatsHeld() > 0);
            if ($carried) {
                throw new ApiException(ApiErrorCode::CarHasRiders, 'People ride in your car: remove them or the car first');
            }
        }
    }

    private function pending(TripRequest $request): int
    {
        if ($request->pending_vehicle_seats === null) {
            throw new ApiException(ApiErrorCode::TripNotOpen, 'No change is waiting');
        }

        return (int) $request->pending_vehicle_seats;
    }

    private function assertChangeable(TripRequest $request, Trip $trip): void
    {
        if (! in_array($request->status, RequestStatus::OPEN, true) || ! $trip->starts_at->isFuture()) {
            throw new ApiException(ApiErrorCode::TripNotOpen, 'This request can no longer change');
        }
    }

    private function assertLeader(TripRequest $request, string $actorId): void
    {
        if ($request->leader_id !== $actorId) {
            throw new ApiException(ApiErrorCode::Forbidden, 'This is not your request to change');
        }
    }

    private function assertOrganiser(Trip $trip, string $actorId): void
    {
        if ($trip->organiser_id !== $actorId) {
            throw new ApiException(ApiErrorCode::Forbidden, 'Only the organiser decides');
        }
    }

    private function changed(TripRequest $request, Trip $trip, string $change, string $by, int $seats): void
    {
        event(new RequestChanged($request->id, $trip->id, $request->leader_id, $trip->organiser_id, $change, $by, (string) $seats));
    }

    /** @param Closure(TripRequest, Trip): void $change */
    private function onRequest(TripRequest $request, Closure $change): TripRequest
    {
        return DB::transaction(function () use ($request, $change) {
            $trip = Trip::query()->lockForUpdate()->findOrFail($request->trip_id);
            $request = TripRequest::query()->findOrFail($request->id);
            $change($request, $trip);

            return $request;
        });
    }
}
