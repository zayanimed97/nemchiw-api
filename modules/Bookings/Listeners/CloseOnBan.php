<?php

namespace Modules\Bookings\Listeners;

use Modules\Bookings\Actions\BookingTransitions;
use Modules\Bookings\Models\Booking;
use Modules\Bookings\Support\BookingStatus;
use Modules\Shared\Events\UserBanned;

/** A banned camper's open bookings close with no record for anyone, freeing their places. */
final class CloseOnBan
{
    public function __construct(private readonly BookingTransitions $transitions) {}

    public function handle(UserBanned $event): void
    {
        $centres = Booking::query()->where('leader_id', $event->userId)->whereIn('status', BookingStatus::OPEN)->distinct()->pluck('centre_id');
        foreach ($centres as $centreId) {
            $this->transitions->locked($centreId, function () use ($centreId, $event) {
                Booking::query()->where('centre_id', $centreId)->where('leader_id', $event->userId)
                    ->whereIn('status', BookingStatus::OPEN)->get()
                    ->each(fn (Booking $b) => $this->transitions->end($b, BookingStatus::CLOSED, 'admin'));
            });
        }
    }
}
