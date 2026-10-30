<?php

namespace Modules\Safety\Listeners;

use Modules\Safety\Actions\JoinNetwork;
use Modules\Shared\Events\BookingChanged;
use Modules\Shared\Events\RequestChanged;

/** A scan puts the person in the trip's or stay's safety network. */
final class JoinOnScan
{
    public function __construct(private readonly JoinNetwork $join) {}

    public function handle(RequestChanged|BookingChanged $event): void
    {
        if ($event->change !== 'scanned') {
            return;
        }
        $event instanceof RequestChanged
            ? ($this->join)('trip', $event->tripId)
            : ($this->join)('stay', $event->bookingId);
    }
}
