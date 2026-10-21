<?php

namespace Modules\Billing\Actions;

use Modules\Billing\Models\Invoice;

/** Money that arrived another way: the admin settles an open invoice without a receipt. No push. */
final class MarkPaid
{
    public function __invoke(string $invoiceId, string $adminId): void
    {
        $updated = Invoice::query()->whereKey($invoiceId)->where('status', Invoice::OPEN)
            ->update(['status' => Invoice::PAID, 'paid_at' => now(), 'paid_by' => 'admin']);
        if ($updated !== 1) {
            throw new \InvalidArgumentException("Invoice {$invoiceId} is not open");
        }
    }
}
