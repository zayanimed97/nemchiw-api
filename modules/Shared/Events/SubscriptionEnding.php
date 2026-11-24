<?php

namespace Modules\Shared\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/** A centre's subscription ends in 7 days or 1 day. `until` is the last covered day (Y-m-d, Tunis). */
final class SubscriptionEnding implements ShouldDispatchAfterCommit
{
    public function __construct(
        public readonly string $managerId,
        public readonly string $centreId,
        public readonly string $until,
        public readonly int $daysLeft,
    ) {}
}
