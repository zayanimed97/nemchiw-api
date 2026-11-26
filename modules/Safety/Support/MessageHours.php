<?php

namespace Modules\Safety\Support;

use Carbon\CarbonImmutable;

/** When scheduled WhatsApp messages may go out, in Tunis time. */
final class MessageHours
{
    private const TZ = 'Africa/Tunis';

    /** 07:00 to 23:00, both included: nothing goes out unasked overnight. */
    public static function daytime(CarbonImmutable $now): bool
    {
        $t = $now->setTimezone(self::TZ);

        return $t->hour >= 7 && ($t->hour < 23 || ($t->hour === 23 && $t->minute === 0));
    }

    /** From 21:00 until 22:59: the evening message, never later. */
    public static function evening(CarbonImmutable $now): bool
    {
        $hour = $now->setTimezone(self::TZ)->hour;

        return $hour >= 21 && $hour < 23;
    }

    /** Midnight Tunis on the day of `$now`, for "already sent tonight". */
    public static function startOfDay(CarbonImmutable $now): CarbonImmutable
    {
        return $now->setTimezone(self::TZ)->startOfDay();
    }
}
