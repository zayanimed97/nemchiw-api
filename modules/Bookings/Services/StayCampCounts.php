<?php

namespace Modules\Bookings\Services;

use Modules\Bookings\Contracts\Stays;
use Modules\Identity\Contracts\CampCounts;

/** Finished trips (the existing count) plus finished stays: one record, one number. */
final class StayCampCounts implements CampCounts
{
    public function __construct(private readonly CampCounts $trips, private readonly Stays $stays) {}

    public function for(string $userId): int
    {
        return $this->trips->for($userId) + $this->stays->campsOf($userId);
    }
}
