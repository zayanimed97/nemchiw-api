<?php

namespace Modules\Shared\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/** An admin accepted or rejected an organiser's receipt. `status`: accepted | rejected; `months`: the invoices it covered (YYYY-MM). */
final class PaymentDecided implements ShouldDispatchAfterCommit
{
    public function __construct(
        public readonly string $organiserId,
        public readonly string $paymentId,
        public readonly string $status,
        /** @var list<string> */
        public readonly array $months = [],
    ) {}
}
