<?php

namespace Modules\Billing\Listeners;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Billing\Services\Settings;
use Modules\Billing\Support\Money;
use Modules\Billing\Support\Months;
use Modules\Bookings\Contracts\Stays;
use Modules\Shared\Events\BookingChanged;

/** A scanned stay writes one line for the centre's owner, at the accepted total and that moment's rate. */
final class WriteStayLine
{
    public function __construct(private readonly Stays $stays, private readonly Settings $settings) {}

    public function handle(BookingChanged $event): void
    {
        if ($event->change !== 'scanned') {
            return;
        }
        // The scan is committed: a billing failure is reported, never the camper's error.
        try {
            $this->write($event);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function write(BookingChanged $event): void
    {
        $scan = $this->stays->scanned($event->bookingId);
        if ($scan === null || $scan['ownerId'] === null || $scan['totalTnd'] === 0) {
            return;
        }
        $bps = $this->settings->get()['feeBps'];
        $at = CarbonImmutable::parse($scan['scannedAt']);
        DB::table('billing_lines')->insertOrIgnore([
            'organiser_id' => $scan['ownerId'],
            'booking_id' => $event->bookingId,
            'user_id' => $scan['leaderId'],
            'price_tnd' => $scan['totalTnd'],
            'fee_bps' => $bps,
            'fee_millimes' => Money::fee($scan['totalTnd'], $bps),
            'month' => Months::of($at),
            'scanned_at' => $at->utc()->format('Y-m-d H:i:s.v'),
        ]);
    }
}
