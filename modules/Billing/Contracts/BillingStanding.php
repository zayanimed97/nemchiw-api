<?php

namespace Modules\Billing\Contracts;

/**
 * Whether an organiser is overdue: an open invoice past its due date that no waiting payment
 * covers. Trips reads it to keep their trips out of browse and refuse new requests.
 */
interface BillingStanding
{
    public function isOverdue(string $organiserId): bool;

    /** @return list<string> */
    public function overdueOrganiserIds(): array;
}
