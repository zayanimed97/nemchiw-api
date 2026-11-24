<?php

namespace Modules\Billing\Contracts;

/** Organisers grants the trial through this when the team approves an application with it. */
interface CreditGrants
{
    public function trial(string $organiserId, string $adminId): void;
}
