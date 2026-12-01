<?php

namespace Modules\Trips\Listeners;

use Illuminate\Support\Facades\DB;
use Modules\Shared\Events\UserBanned;
use Modules\Trips\Actions\RideCascade;
use Modules\Trips\Models\TripCar;
use Modules\Trips\Actions\CancelTrip;
use Modules\Trips\Actions\RequestTransitions;
use Modules\Trips\Models\Trip;
use Modules\Trips\Models\TripRequest;
use Modules\Trips\Support\RequestStatus;
use Modules\Trips\Support\TripStatus;

/**
 * A ban ends what the person is part of. Their trips are cancelled by the admin (nothing
 * counted against them as an organiser cancellation), and their own open requests are
 * withdrawn. Party requests are left to Parties: leaving the party passes the lead on.
 */
final class EndTripsOnBan
{
    public function __construct(private readonly CancelTrip $cancel, private readonly RequestTransitions $transitions) {}

    public function handle(UserBanned $event): void
    {
        Trip::query()->where('organiser_id', $event->userId)
            ->whereIn('status', [TripStatus::DRAFT, TripStatus::PUBLISHED])
            ->each(fn (Trip $trip) => ($this->cancel)($trip, 'admin', 'admin'));

        TripRequest::query()->where('leader_id', $event->userId)->whereNull('party_id')
            ->whereIn('status', RequestStatus::OPEN)
            ->whereHas('trip', fn ($q) => $q->where('status', TripStatus::PUBLISHED))
            ->each(fn (TripRequest $request) => $this->transitions->end($request, RequestStatus::WITHDRAWN, 'system'));

        // A banned person drives nobody, even inside a party that stays on the trip.
        TripCar::query()->where('driver_id', $event->userId)->whereNull('removed_at')
            ->each(fn (TripCar $car) => DB::transaction(fn () => RideCascade::takeDown($car, 'system')));
    }
}
