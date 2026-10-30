<?php

namespace Modules\Safety\Support;

final class Distance
{
    /** Great-circle distance in metres, rounded. */
    public static function metres(float $lat1, float $lng1, float $lat2, float $lng2): int
    {
        $rad = M_PI / 180;
        $a = sin(($lat2 - $lat1) * $rad / 2) ** 2 + cos($lat1 * $rad) * cos($lat2 * $rad) * sin(($lng2 - $lng1) * $rad / 2) ** 2;

        return (int) round(6371000 * 2 * atan2(sqrt($a), sqrt(1 - $a)));
    }
}
