<?php

namespace Modules\Bookings\Actions;

use Carbon\CarbonImmutable;
use Modules\Bookings\Models\Booking;
use Modules\Bookings\Support\BookingStatus;
use Modules\Shared\Events\StayReminderDue;

/**
 * Every 15 minutes: lapses requests nobody answered and accepted stays nobody scanned once
 * their check-in day is over (Tunis), and reminds accepted stays the evening before, once.
 */
final class Tick
{
    private const TZ = 'Africa/Tunis';

    private const REMINDER_HOUR = 18;

    public function __construct(private readonly BookingTransitions $transitions) {}

    public function __invoke(): void
    {
        $now = CarbonImmutable::now(self::TZ);
        $today = $now->format('Y-m-d');

        Booking::query()->whereIn('status', [BookingStatus::PENDING, BookingStatus::ACCEPTED])
            ->where('check_in', '<', $today)->get()
            ->each(fn (Booking $b) => $this->transitions->locked($b->centre_id, function () use ($b) {
                $fresh = Booking::query()->find($b->id);
                if ($fresh !== null && in_array($fresh->status, [BookingStatus::PENDING, BookingStatus::ACCEPTED], true)) {
                    $this->transitions->end($fresh, BookingStatus::LAPSED, 'system');
                }
            }));

        if ($now->hour >= self::REMINDER_HOUR) {
            $tomorrow = $now->addDay()->format('Y-m-d');
            Booking::query()->whereIn('status', BookingStatus::HOLDING)->whereNull('reminded_at')
                ->whereBetween('check_in', [$tomorrow, $tomorrow.' 23:59:59.999'])->get()
                ->each(function (Booking $b) {
                    $b->forceFill(['reminded_at' => now()])->save();
                    event(new StayReminderDue($b->id));
                });
        }
    }
}
