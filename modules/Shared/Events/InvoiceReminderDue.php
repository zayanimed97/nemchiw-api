<?php

namespace Modules\Shared\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/** Two days before an open invoice is due, nothing sent for it yet. `month` is the billed month (YYYY-MM), `amount` the total in TND as shown, `dueAt` ISO. */
final class InvoiceReminderDue implements ShouldDispatchAfterCommit
{
    public function __construct(
        public readonly string $organiserId,
        public readonly string $invoiceId,
        public readonly string $month,
        public readonly int $totalMillimes,
        public readonly string $amount,
        public readonly string $dueAt,
    ) {}
}
