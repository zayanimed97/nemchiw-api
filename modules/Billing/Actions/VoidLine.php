<?php

namespace Modules\Billing\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Billing\Models\BillingLine;
use Modules\Billing\Models\Invoice;

/**
 * A wrong scan, or a dispute the team upheld: the line stops counting. An open invoice is
 * recounted (one left at zero is closed); a paid one is never changed (no credits).
 */
final class VoidLine
{
    public function __invoke(int $lineId, string $reason, string $adminId): void
    {
        DB::transaction(function () use ($lineId, $reason) {
            $line = BillingLine::query()->lockForUpdate()->findOrFail($lineId);
            $invoice = $line->invoice_id === null ? null : Invoice::query()->lockForUpdate()->find($line->invoice_id);
            if ($line->voided_at !== null || $invoice?->status === Invoice::PAID) {
                throw new \InvalidArgumentException("Line {$lineId} can't be voided");
            }
            $line->forceFill(['voided_at' => now(), 'void_reason' => $reason])->save();
            if ($invoice !== null) {
                $live = $invoice->lines()->whereNull('voided_at');
                $total = (int) $live->sum('fee_millimes');
                $invoice->forceFill(['campers' => $live->count(), 'total_millimes' => $total]);
                if ($total === 0) {
                    $invoice->forceFill(['status' => Invoice::PAID, 'paid_at' => now(), 'paid_by' => 'admin']);
                }
                $invoice->save();
            }
        });
    }
}
