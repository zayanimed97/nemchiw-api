<?php

namespace Modules\Centres\Services;

use Carbon\CarbonImmutable;
use Modules\Centres\Contracts\HeldPlaces;

/** Until bookings exist, nothing is held. */
final class NoHeldPlaces implements HeldPlaces
{
    public function held(string $centreId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return [];
    }
}
