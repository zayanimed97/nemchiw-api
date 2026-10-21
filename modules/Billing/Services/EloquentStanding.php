<?php

namespace Modules\Billing\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Billing\Contracts\BillingStanding;
use Modules\Billing\Models\Invoice;
use Modules\Billing\Models\Payment;

final class EloquentStanding implements BillingStanding
{
    public function isOverdue(string $organiserId): bool
    {
        return $this->overdue()->where('organiser_id', $organiserId)->exists();
    }

    public function overdueOrganiserIds(): array
    {
        return $this->overdue()->distinct()->orderBy('organiser_id')->pluck('organiser_id')->all();
    }

    /** @return Builder<Invoice> */
    private function overdue(): Builder
    {
        return Invoice::query()->where('status', Invoice::OPEN)->where('due_at', '<', now())
            ->whereNotIn('id', DB::table('billing_payment_invoice')
                ->join('billing_payments', 'billing_payments.id', '=', 'billing_payment_invoice.payment_id')
                ->where('billing_payments.status', Payment::PENDING)
                ->select('billing_payment_invoice.invoice_id'));
    }
}
