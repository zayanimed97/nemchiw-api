<?php

namespace Modules\Shared\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * A car on a trip or a ride in it moved. `change`: offered, edited, removed, asked, accepted, declined,
 * withdrawn, left, rider_removed, shrunk, ended. `rideId`/`requestId` name the rider's side when there is one.
 * `by`: driver, rider, system, trip (taken down by a trip cancel: no car push). Dispatched after the transaction commits.
 */
final class CarChanged implements ShouldDispatchAfterCommit
{
    public function __construct(
        public readonly string $carId,
        public readonly string $tripId,
        public readonly string $driverId,
        public readonly string $change,
        public readonly ?string $rideId = null,
        public readonly ?string $requestId = null,
        public readonly string $by = 'system',
    ) {}
}
