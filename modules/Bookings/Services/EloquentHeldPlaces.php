<?php

namespace Modules\Bookings\Services;

use Carbon\CarbonImmutable;
use Modules\Bookings\Models\Booking;
use Modules\Bookings\Support\BookingStatus;
use Modules\Centres\Contracts\HeldPlaces;

/** Accepted and joined bookings hold their lines and limited extras on every night they cover. */
final class EloquentHeldPlaces implements HeldPlaces
{
    public function held(string $centreId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $held = [];
        $bookings = Booking::query()->where('centre_id', $centreId)->whereIn('status', BookingStatus::HOLDING)
            ->where('check_in', '<=', $to->format('Y-m-d').' 23:59:59.999')
            ->with(['lines', 'extras'])->get();
        foreach ($bookings as $booking) {
            for ($i = 0; $i < $booking->nights; $i++) {
                $night = $booking->check_in->addDays($i);
                if ($night->lt($from->startOfDay()) || $night->gt($to)) {
                    continue;
                }
                $key = $night->format('Y-m-d');
                foreach ($booking->lines as $line) {
                    $held[$key][$line->option_id] = ($held[$key][$line->option_id] ?? 0) + $line->quantity;
                }
                foreach ($booking->extras as $extra) {
                    if ($extra->limited) {
                        $held[$key][$extra->extra_id] = ($held[$key][$extra->extra_id] ?? 0) + $extra->quantity;
                    }
                }
            }
        }

        return $held;
    }
}
