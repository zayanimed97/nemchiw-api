<?php

namespace Modules\Billing\Services;

use Carbon\CarbonImmutable;
use Modules\Billing\Models\PublicHoliday;

/** What publishing a trip costs: every Tunis day it covers, 1 credit, or 2 on a Saturday, Sunday or holiday. */
final class TripCost
{
    public const WEEKDAY = 1;

    public const WEEKEND = 2;

    /** @return array{credits: int, days: list<array{date: string, weekend: bool, holiday: ?string, credits: int}>} */
    public function quote(CarbonImmutable $startsAt, CarbonImmutable $endsAt): array
    {
        $first = $startsAt->setTimezone('Africa/Tunis')->startOfDay();
        $last = $endsAt->setTimezone('Africa/Tunis')->startOfDay();
        if ($last->lessThan($first)) {
            $last = $first;
        }
        $holidays = PublicHoliday::query()
            ->whereBetween('date', [$first->toDateString(), $last->toDateString()])
            ->pluck('name', 'date')
            ->all();

        $days = [];
        for ($day = $first; $day->lessThanOrEqualTo($last); $day = $day->addDay()) {
            $date = $day->toDateString();
            $weekend = $day->isWeekend();
            $holiday = $holidays[$date] ?? null;
            $days[] = ['date' => $date, 'weekend' => $weekend, 'holiday' => $holiday, 'credits' => ($weekend || $holiday !== null) ? self::WEEKEND : self::WEEKDAY];
        }

        return ['credits' => array_sum(array_column($days, 'credits')), 'days' => $days];
    }
}
