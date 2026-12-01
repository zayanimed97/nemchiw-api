<?php

namespace Modules\Trips\Contracts;

/** Road distance and drive time between two points. */
interface RoadRoutes
{
    /** @return array{km: float, minutes: float}|null null on any failure (no key, quota, timeout, no road) */
    public function drive(float $fromLat, float $fromLng, float $toLat, float $toLng): ?array;
}
