<?php

namespace Modules\Shared\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * The team accepted or rejected a receipt. `status`: accepted | rejected; `kind`: credits |
 * subscription. Credits: what the pack held and the balance after. Subscription: the new end date.
 */
final class PaymentDecided implements ShouldDispatchAfterCommit
{
    public function __construct(
        public readonly string $userId,
        public readonly string $paymentId,
        public readonly string $status,
        public readonly string $kind,
        public readonly ?int $credits = null,
        public readonly ?int $balance = null,
        public readonly ?string $until = null,
    ) {}
}
