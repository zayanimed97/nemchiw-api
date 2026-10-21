<?php

namespace Modules\Shared\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/** An organiser's monthly invoice was issued. `month` is the billed month (YYYY-MM), `amount` the total in TND as shown, `dueAt` ISO. */
final class InvoiceIssued implements ShouldDispatchAfterCommit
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
