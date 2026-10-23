<?php

namespace Modules\Centres\Contracts;

use Carbon\CarbonImmutable;

/** What accepted and joined bookings hold, per night (Y-m-d) and per option or limited extra id. Bound by Bookings. */
interface HeldPlaces
{
    /** @return array<string, array<string, int>> */
    public function held(string $centreId, CarbonImmutable $from, CarbonImmutable $to): array;
}
