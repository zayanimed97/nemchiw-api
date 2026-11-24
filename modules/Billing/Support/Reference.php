<?php

namespace Modules\Billing\Support;

/**
 * What a payer writes on every bank transfer: NMW- and the end of their account id. Known before
 * the receipt is sent (the pay screen shows it), and the same for credits and renewals.
 */
final class Reference
{
    public static function forUser(string $userId): string
    {
        return 'NMW-'.strtoupper(substr($userId, -6));
    }
}
