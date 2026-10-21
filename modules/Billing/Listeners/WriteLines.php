<?php

namespace Modules\Billing\Listeners;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Billing\Services\Settings;
use Modules\Billing\Support\Money;
use Modules\Billing\Support\Months;
use Modules\Shared\Events\RequestChanged;
use Modules\Trips\Contracts\TripRequests;

/** A scan writes one billing line per scanned person, at the price and rate of that moment. Free trips write none. */
final class WriteLines
{
    public function __construct(private readonly TripRequests $requests, private readonly Settings $settings) {}

    public function handle(RequestChanged $event): void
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

    private function write(RequestChanged $event): void
    {
        $scan = $this->requests->scannedMembers($event->requestId);
        if ($scan === null || $scan['priceTnd'] === null) {
            return;
        }
        $bps = $this->settings->get()['feeBps'];
        foreach ($scan['members'] as $member) {
            $at = CarbonImmutable::parse($member['scannedAt']);
            DB::table('billing_lines')->insertOrIgnore([
                'organiser_id' => $scan['organiserId'],
                'trip_id' => $scan['tripId'],
                'request_id' => $event->requestId,
                'user_id' => $member['userId'],
                'price_tnd' => $scan['priceTnd'],
                'fee_bps' => $bps,
                'fee_millimes' => Money::fee($scan['priceTnd'], $bps),
                'month' => Months::of($at),
                'scanned_at' => $at->utc()->format('Y-m-d H:i:s.v'),
            ]);
        }
    }
}
