<?php

namespace Modules\Reviews\Listeners;

use Modules\Reviews\Actions\Recount;
use Modules\Shared\Events\TripFinished;
use Modules\Trips\Contracts\TripRequests;

/** A finished trip adds its scanned campers to its place's "went". */
final class CountWent
{
    public function __construct(private readonly TripRequests $trips, private readonly Recount $recount) {}

    public function handle(TripFinished $event): void
    {
        $trip = $this->trips->trip($event->tripId);
        if ($trip !== null) {
            $this->recount->subject($trip['placeKind'], $trip['placeId']);
        }
    }
}
