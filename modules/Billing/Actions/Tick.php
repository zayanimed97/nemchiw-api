<?php

namespace Modules\Billing\Actions;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Billing\Models\BillingLine;
use Modules\Billing\Models\Invoice;
use Modules\Billing\Models\Payment;
use Modules\Billing\Support\Money;
use Modules\Billing\Support\Months;
use Modules\Billing\Support\Reference;
use Modules\Shared\Events\InvoiceIssued;
use Modules\Shared\Events\InvoiceReminderDue;
use Modules\Shared\Support\Iso;

/**
 * Hourly. From the 1st at 09:00 Tunis, invoices every past month with unbilled lines (one per
 * organiser and month); from two days before the due date at 09:00, reminds once. Safe to run
 * as often as you like.
 */
final class Tick
{
    /** @return array{issued: int, reminded: int} */
    public function __invoke(): array
    {
        return ['issued' => $this->issue(), 'reminded' => $this->remind()];
    }

    private function issue(): int
    {
        $now = CarbonImmutable::now(Months::TZ);
        $current = $now->format('Y-m');
        $cutoff = $now->hour < 9 ? Months::previous($current) : $current; // before 09:00 on the 1st, last month waits

        $groups = BillingLine::query()->whereNull('invoice_id')->whereNull('voided_at')
            ->where('month', '<', $cutoff)
            ->select('organiser_id', 'month')->distinct()->get();
        $issued = 0;
        foreach ($groups as $group) {
            $invoice = DB::transaction(function () use ($group, $current) {
                $lines = BillingLine::query()->whereNull('invoice_id')->whereNull('voided_at')
                    ->where('organiser_id', $group->organiser_id)->where('month', $group->month)->lockForUpdate()->get();
                if ($lines->isEmpty() || Invoice::query()->where('organiser_id', $group->organiser_id)->where('month', $group->month)->exists()) {
                    return null;
                }
                $invoice = Invoice::query()->create([
                    'organiser_id' => $group->organiser_id,
                    'month' => $group->month,
                    'campers' => $lines->count(),
                    'total_millimes' => (int) $lines->sum('fee_millimes'),
                    'status' => Invoice::OPEN,
                    'reference' => Reference::make($group->month),
                    // The 8th, or a full week when issued late (the scheduler was down).
                    'due_at' => max(Months::dueAt($current), CarbonImmutable::now(Months::TZ)->startOfDay()->addDays(7)->utc()),
                ]);
                BillingLine::query()->whereKey($lines->modelKeys())->update(['invoice_id' => $invoice->id]);
                event(new InvoiceIssued($invoice->organiser_id, $invoice->id, $invoice->month, $invoice->total_millimes,
                    Money::format($invoice->total_millimes), Iso::format($invoice->due_at)));

                return $invoice;
            });
            $issued += $invoice === null ? 0 : 1;
        }

        return $issued;
    }

    private function remind(): int
    {
        $now = now();
        $reminded = 0;
        $due = Invoice::query()->where('status', Invoice::OPEN)->whereNull('reminded_at')->where('due_at', '>', $now)
            ->whereNotIn('id', DB::table('billing_payment_invoice')->join('billing_payments', 'billing_payments.id', '=', 'billing_payment_invoice.payment_id')
                ->where('billing_payments.status', Payment::PENDING)->select('billing_payment_invoice.invoice_id'))
            ->get();
        foreach ($due as $invoice) {
            $from = CarbonImmutable::instance($invoice->due_at)->setTimezone(Months::TZ)->startOfDay()->subDays(2)->setTime(9, 0);
            if ($now->lt($from)) {
                continue;
            }
            $claimed = Invoice::query()->whereKey($invoice->id)->whereNull('reminded_at')->update(['reminded_at' => $now]);
            if ($claimed === 1) {
                event(new InvoiceReminderDue($invoice->organiser_id, $invoice->id, $invoice->month, $invoice->total_millimes,
                    Money::format($invoice->total_millimes), Iso::format($invoice->due_at)));
                $reminded++;
            }
        }

        return $reminded;
    }
}
