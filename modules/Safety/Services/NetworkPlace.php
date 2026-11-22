<?php

namespace Modules\Safety\Services;

use Modules\Bookings\Contracts\Stays;
use Modules\Safety\Models\SafetyNetwork;
use Modules\Safety\Outings\Outing;
use Modules\Trips\Contracts\TripRequests;

/** Where a network's people are expected to be: the trip's destination or the centre. */
final class NetworkPlace
{
    public function __construct(private readonly TripRequests $trips, private readonly Stays $stays) {}

    /** @return array{lat: float, lng: float}|null */
    public function of(SafetyNetwork $network): ?array
    {
        if ($network->kind === 'outing') {
            $o = Outing::query()->find($network->id);

            return $o?->place_lat === null || $o->place_lng === null ? null : ['lat' => $o->place_lat, 'lng' => $o->place_lng];
        }
        $place = $network->kind === 'trip' ? $this->trips->trip($network->subject_id) : $this->stays->safetyContext($network->subject_id);
        if (($place['latitude'] ?? null) === null || ($place['longitude'] ?? null) === null) {
            return null;
        }

        return ['lat' => (float) $place['latitude'], 'lng' => (float) $place['longitude']];
    }
}
