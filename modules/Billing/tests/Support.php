<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Billing\Models\Invoice;
use Modules\Billing\Models\Payment;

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

/** An open invoice for the organiser, issued 1 April 2026 (due 8 April 00:00 Tunis). */
function openInvoice(string $organiserId, string $month = '2026-03', int $total = 75000, string $dueAt = '2026-04-07 23:00:00.000'): Invoice
{
    return Invoice::query()->create([
        'organiser_id' => $organiserId, 'month' => $month, 'campers' => intdiv($total, 5000), 'total_millimes' => $total,
        'status' => 'open', 'reference' => 'NMW-'.$month.'-'.strtoupper(Str::random(6)), 'due_at' => $dueAt,
    ]);
}

/** A payment covering the invoices, in the given status. */
function paymentFor(string $organiserId, array $invoices, string $status = 'pending'): Payment
{
    $payment = Payment::query()->create([
        'organiser_id' => $organiserId, 'amount_millimes' => array_sum(array_map(fn ($i) => $i->total_millimes, $invoices)),
        'receipt_hash' => str_repeat('a', 32), 'status' => $status,
    ]);
    $payment->invoices()->attach(array_map(fn ($i) => $i->id, $invoices));

    return $payment;
}
