<?php

namespace Modules\Bookings\Listeners;

use Modules\Bookings\Actions\BookingTransitions;
use Modules\Bookings\Models\Booking;
use Modules\Bookings\Support\BookingStatus;
use Modules\Shared\Events\BookingChanged;
use Modules\Shared\Events\CentreManagerChanged;

/**
 * Bookings belong to the centre: when its manager changes, every open booking follows the new
 * one, and accepted bookings get a new code secret so a former manager's phone can't show a
 * valid code any more.
 */
final class FollowManager
{
    public function __construct(private readonly BookingTransitions $transitions) {}

    public function handle(CentreManagerChanged $event): void
    {
        $this->transitions->locked($event->centreId, function () use ($event) {
            Booking::query()->where('centre_id', $event->centreId)->whereIn('status', BookingStatus::OPEN)->get()
                ->each(function (Booking $b) use ($event) {
                    if ($b->status === BookingStatus::ACCEPTED) {
                        $b->forceFill(['code_secret' => base64_encode(random_bytes(32))])->save();
                    }
                    event(new BookingChanged($b->id, $b->centre_id, $b->leader_id, $event->ownerId, 'manager_changed', 'admin', $event->ownerId));
                });
        });
    }
}
