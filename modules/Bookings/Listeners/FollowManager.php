<?php

namespace Modules\Bookings\Listeners;

use Modules\Bookings\Models\Booking;
use Modules\Bookings\Support\BookingStatus;
use Modules\Shared\Events\BookingChanged;
use Modules\Shared\Events\CentreManagerChanged;

/** Bookings belong to the centre: when its manager changes, every open booking follows the new one. */
final class FollowManager
{
    public function handle(CentreManagerChanged $event): void
    {
        Booking::query()->where('centre_id', $event->centreId)->whereIn('status', BookingStatus::OPEN)->get()
            ->each(fn (Booking $b) => event(new BookingChanged($b->id, $b->centre_id, $b->leader_id, $event->ownerId, 'manager_changed', 'admin', $event->ownerId)));
    }
}
