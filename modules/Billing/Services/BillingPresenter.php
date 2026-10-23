<?php

namespace Modules\Billing\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Modules\Billing\Contracts\BillingStanding;
use Modules\Bookings\Contracts\Stays;
use Modules\Centres\Contracts\CentreManagers;
use Modules\Billing\Models\BillingLine;
use Modules\Billing\Models\Invoice;
use Modules\Billing\Models\Payment;
use Modules\Billing\Support\Months;
use Modules\Shared\Support\Iso;
use Modules\Trips\Contracts\TripRequests;

/** What the organiser's phone shows: the balance and its state, this month, the trend, invoices. */
final class BillingPresenter
{
    public function __construct(
        private readonly BillingStanding $standing,
        private readonly Settings $settings,
        private readonly TripRequests $trips,
        private readonly CentreManagers $centres,
        private readonly Stays $stays,
    ) {}

    /** @return array<string, mixed> */
    public function state(string $organiserId): array
    {
        $open = Invoice::query()->where('organiser_id', $organiserId)->where('status', Invoice::OPEN)->orderBy('month')->get();
        $pending = Payment::query()->where('organiser_id', $organiserId)->where('status', Payment::PENDING)->latest('created_at')->first();
        $covered = $pending?->invoices()->pluck('billing_invoices.id')->all() ?? [];
        $status = match (true) {
            $open->isEmpty() => 'clear',
            $this->standing->isOverdue($organiserId) => 'overdue',
            $open->every(fn (Invoice $i) => in_array($i->id, $covered, true)) => 'checking',
            default => 'due',
        };
        $settings = $this->settings->get();
        $current = Months::of(now());

        return [
            // A centre manager is billed exactly like an organiser; the app words lines as stays.
            // Read from the lines, so a former manager still sees their stays as stays.
            'kind' => $this->centres->isManager($organiserId) || BillingLine::query()->where('organiser_id', $organiserId)->whereNotNull('booking_id')->exists()
                ? 'centre' : 'organiser',
            'status' => $status,
            'balanceMillimes' => (int) $open->sum('total_millimes'),
            'dueAt' => $open->isEmpty() ? null : Iso::format($open->min('due_at')),
            'openInvoices' => $open->map(fn (Invoice $i) => $this->invoice($i))->values()->all(),
            'month' => $this->month($organiserId, $current),
            'trend' => $this->trend($organiserId, $current),
            'invoices' => Invoice::query()->where('organiser_id', $organiserId)->orderByDesc('month')
                ->limit((int) config('billing.invoice_history'))->get()->map(fn (Invoice $i) => $this->invoice($i))->values()->all(),
            'payment' => $this->payment($organiserId, $pending),
            'account' => $settings['rib'] !== null && $settings['holderName'] !== null
                ? ['rib' => $settings['rib'], 'holderName' => $settings['holderName']] : null,
            'serverTime' => Iso::format(now()),
        ];
    }

    /** @return array{invoice: array<string, mixed>, trips: list<array<string, mixed>>} */
    public function detail(Invoice $invoice): array
    {
        $groups = $invoice->lines()->whereNull('voided_at')->get()->groupBy(fn (BillingLine $l) => ($l->trip_id ?? $l->booking_id).'|'.$l->fee_millimes);
        $trips = $groups->map(function (Collection $lines) {
            $first = $lines->first();
            if ($first->booking_id !== null) {
                $stay = $this->stays->billingLabel($first->booking_id);

                return [
                    'tripId' => null,
                    'bookingId' => $first->booking_id,
                    'title' => $stay['title'] ?? '',
                    'startsAt' => $stay['startsAt'] ?? null,
                    'endsAt' => $stay['endsAt'] ?? null,
                    'campers' => $lines->count(),
                    'feeMillimes' => $first->fee_millimes,
                ];
            }
            $trip = $this->trips->trip($first->trip_id);

            return [
                'tripId' => $first->trip_id,
                'title' => $trip['title'] ?? '',
                'startsAt' => $trip['startsAt'] ?? null,
                'endsAt' => $trip['endsAt'] ?? null,
                'campers' => $lines->count(),
                'feeMillimes' => $first->fee_millimes,
            ];
        })->sortBy('startsAt')->values()->all();

        return ['invoice' => $this->invoice($invoice), 'trips' => $trips];
    }

    /** @return array<string, mixed> */
    private function invoice(Invoice $i): array
    {
        return [
            'id' => $i->id,
            'month' => $i->month,
            'campers' => $i->campers,
            'totalMillimes' => $i->total_millimes,
            // What the organiser took in cash for these campers (price × campers).
            'collectedMillimes' => (int) $i->lines()->whereNull('voided_at')->sum('price_tnd') * 1000,
            'status' => $i->status,
            'dueAt' => Iso::format($i->due_at),
            'paidAt' => $i->paid_at === null ? null : Iso::format($i->paid_at),
            'reference' => $i->reference,
        ];
    }

    /** @return array{month: string, campers: int, collectedMillimes: int, feeMillimes: int} */
    private function month(string $organiserId, string $month): array
    {
        $lines = $this->lines($organiserId)->where('month', $month)->get(['price_tnd', 'fee_millimes']);

        return [
            'month' => $month,
            'campers' => $lines->count(),
            'collectedMillimes' => (int) $lines->sum(fn ($l) => $l->price_tnd * 1000),
            'feeMillimes' => (int) $lines->sum('fee_millimes'),
        ];
    }

    /** @return list<array{month: string, campers: int, feeMillimes: int}> */
    private function trend(string $organiserId, string $current): array
    {
        $months = [$current];
        while (count($months) < (int) config('billing.trend_months')) {
            array_unshift($months, Months::previous($months[0]));
        }
        $rows = $this->lines($organiserId)->whereIn('month', $months)
            ->selectRaw('month, count(*) as campers, sum(fee_millimes) as fee')->groupBy('month')->get()->keyBy('month');

        return array_map(fn (string $m) => [
            'month' => $m,
            'campers' => (int) ($rows[$m]->campers ?? 0),
            'feeMillimes' => (int) ($rows[$m]->fee ?? 0),
        ], $months);
    }

    /** @return Builder<BillingLine> */
    private function lines(string $organiserId)
    {
        return BillingLine::query()->where('organiser_id', $organiserId)->whereNull('voided_at');
    }

    /** The waiting payment, else a rejection newer than the last accepted one. */
    private function payment(string $organiserId, ?Payment $pending): ?array
    {
        $payment = $pending;
        if ($payment === null) {
            $rejected = Payment::query()->where('organiser_id', $organiserId)->where('status', Payment::REJECTED)->latest('created_at')->first();
            $accepted = Payment::query()->where('organiser_id', $organiserId)->where('status', Payment::ACCEPTED)->latest('created_at')->first();
            $payment = $rejected !== null && ($accepted === null || $rejected->created_at->gt($accepted->created_at)) ? $rejected : null;
        }
        if ($payment === null) {
            return null;
        }

        return [
            'id' => $payment->id,
            'status' => $payment->status,
            'amountMillimes' => $payment->amount_millimes,
            'sentAt' => Iso::format($payment->created_at),
            'reason' => $payment->reason,
            'invoiceIds' => $payment->invoices()->pluck('billing_invoices.id')->all(),
        ];
    }
}
