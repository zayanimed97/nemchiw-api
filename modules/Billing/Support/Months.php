<?php

namespace Modules\Billing\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/** Billing months are Tunis calendar months, written "YYYY-MM". */
final class Months
{
    public const TZ = 'Africa/Tunis';

    public static function of(CarbonInterface $at): string
    {
        return CarbonImmutable::instance($at)->setTimezone(self::TZ)->format('Y-m');
    }

    /** An invoice issued in `$issueMonth` is due on its 8th at 00:00 Tunis (returned in UTC). */
    public static function dueAt(string $issueMonth): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('Y-m-d H:i:s', "{$issueMonth}-08 00:00:00", self::TZ)->utc();
    }

    public static function previous(string $month): string
    {
        return CarbonImmutable::createFromFormat('Y-m-d', "{$month}-01", self::TZ)->subMonthNoOverflow()->format('Y-m');
    }

    public static function next(string $month): string
    {
        return CarbonImmutable::createFromFormat('Y-m-d', "{$month}-01", self::TZ)->addMonthNoOverflow()->format('Y-m');
    }
}
