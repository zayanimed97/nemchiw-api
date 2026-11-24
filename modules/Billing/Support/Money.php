<?php

namespace Modules\Billing\Support;

/** Amounts are integer millimes (1 TND = 1000). */
final class Money
{
    /** TND with up to 3 decimals, trailing zeros dropped: 24500 -> "24.5". */
    public static function format(int $millimes): string
    {
        return rtrim(rtrim(number_format($millimes / 1000, 3, '.', ''), '0'), '.');
    }
}
