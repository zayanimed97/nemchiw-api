<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Inserts `$count` unattached lines for the organiser in `$month` (Tunis), `$fee` millimes each. */
function linesFor(string $organiserId, string $month, int $count, int $fee = 6000, array $extra = []): void
{
    static $sequence = 0;
    for ($i = 0; $i < $count; $i++) {
        $sequence++;
        DB::table('billing_lines')->insert(array_merge([
            'organiser_id' => $organiserId,
            'trip_id' => strtolower((string) Str::ulid()),
            'request_id' => strtolower((string) Str::ulid()),
            'user_id' => strtolower((string) Str::ulid()),
            'price_tnd' => intdiv($fee, 100),
            'fee_bps' => 1000,
            'fee_millimes' => $fee,
            'month' => $month,
            'scanned_at' => $month.'-10 10:00:00.000',
        ], $extra));
    }
}
