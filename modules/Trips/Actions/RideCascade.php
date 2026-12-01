<?php

namespace Modules\Trips\Actions;

use Modules\Shared\Events\CarChanged;
use Modules\Trips\Models\TripCar;
use Modules\Trips\Models\TripRequest;
use Modules\Trips\Models\TripRequestMember;
use Modules\Trips\Models\TripRide;
use Modules\Trips\Support\RideStatus;

/**
 * Rides follow their requests (called with the trip row locked, no dependencies so request
 * transitions can use it): an ended request ends its rides and takes its car down; a request
 * that lost people shrinks its latest rides until vehicle seats + car seats ≤ people again.
 */
final class RideCascade
{
    /** @param 'system'|'trip' $by  'trip': the whole trip was cancelled, nobody needs a car push */
    public static function endFor(TripRequest $request, string $by = 'system'): void
    {
        TripRide::query()->where('request_id', $request->id)->whereIn('status', RideStatus::LIVE)->get()
            ->each(fn (TripRide $ride) => self::endRide($ride));
        TripCar::query()->where('request_id', $request->id)->whereNull('removed_at')->get()
            ->each(fn (TripCar $car) => self::takeDown($car, $by));
    }

    public static function fitRequest(TripRequest $request): void
    {
        $people = TripRequestMember::query()->where('request_id', $request->id)->count();
        $over = (int) $request->vehicle_seats + $request->rideSeats() - $people;
        if ($over <= 0) {
            return;
        }
        $rides = TripRide::query()->where('request_id', $request->id)->where('status', RideStatus::ACCEPTED)
            ->orderByDesc('decided_at')->orderByDesc('id')->get();
        foreach ($rides as $ride) {
            if ($over <= 0) {
                break;
            }
            $cut = min($over, $ride->seats);
            $over -= $cut;
            if ($cut === $ride->seats) {
                self::endRide($ride);
            } else {
                $ride->forceFill(['seats' => $ride->seats - $cut])->save();
                self::changed($ride->car()->firstOrFail(), 'shrunk', $ride);
            }
        }
    }

    /** A person's own car goes when they leave the party or are banned. */
    public static function takeDownCarOf(string $tripId, string $userId): void
    {
        TripCar::query()->where('trip_id', $tripId)->where('driver_id', $userId)->whereNull('removed_at')->get()
            ->each(fn (TripCar $car) => self::takeDown($car, 'system'));
    }

    public static function takeDown(TripCar $car, string $by): void
    {
        // One instant for both, so the people whose ride ended with the car can be told.
        $at = now()->startOfSecond();
        $car->forceFill(['removed_at' => $at])->save();
        TripRide::query()->where('car_id', $car->id)->whereIn('status', RideStatus::LIVE)
            ->update(['status' => RideStatus::ENDED, 'decided_at' => $at]);
        self::changed($car, 'removed', null, $by);
    }

    private static function endRide(TripRide $ride): void
    {
        $ride->forceFill(['status' => RideStatus::ENDED, 'decided_at' => now()])->save();
        self::changed($ride->car()->firstOrFail(), 'ended', $ride);
    }

    private static function changed(TripCar $car, string $change, ?TripRide $ride, string $by = 'system'): void
    {
        event(new CarChanged($car->id, $car->trip_id, $car->driver_id, $change, $ride?->id, $ride?->request_id, $by));
    }
}
