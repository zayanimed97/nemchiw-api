<?php

namespace Modules\Billing\Contracts;

/** Whether a centre's monthly subscription covers today. Centres reads it for `bookable`. */
interface CentreSubscriptions
{
    public function isActive(string $centreId): bool;

    /** The last covered day (Y-m-d, Tunis), or null when never subscribed or cleared. */
    public function untilOf(string $centreId): ?string;

    /** The team's hand: free launch months, corrections. Null clears it. */
    public function setUntil(string $centreId, ?string $until, string $adminId): void;
}
