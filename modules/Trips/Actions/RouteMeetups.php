<?php

namespace Modules\Trips\Actions;

use Modules\Trips\Contracts\RoadRoutes;
use Modules\Trips\Models\Trip;
use Modules\Trips\Support\MeetupLocator;

/**
 * How far the camp is from each meeting point: coordinates from the links (once), then the road
 * distance and drive time. A failed round counts an attempt; the third stores a straight-line
 * estimate (× 1.3 by road, 60 km/h) flagged as such. Same figure for the vehicle and a car.
 */
final class RouteMeetups
{
    public const MAX_ATTEMPTS = 3;

    private const ROAD_FACTOR = 1.3;

    private const ESTIMATE_KMH = 60;

    public function __construct(private readonly MeetupLocator $locator, private readonly RoadRoutes $roads) {}

    public function run(Trip $trip): void
    {
        if ($trip->routed_at !== null || $trip->route_attempts >= self::MAX_ATTEMPTS) {
            return;
        }
        $this->locate($trip, 'meetup_url', 'meetup_lat', 'meetup_lng');
        $this->locate($trip, 'drivers_meetup_url', 'drivers_meetup_lat', 'drivers_meetup_lng');
        $place = ['lat' => (float) ($trip->destination['latitude'] ?? 0), 'lng' => (float) ($trip->destination['longitude'] ?? 0)];
        $points = array_filter([
            'meetup' => $trip->meetup_lat === null ? null : ['lat' => (float) $trip->meetup_lat, 'lng' => (float) $trip->meetup_lng],
            'drivers' => $trip->drivers_meetup_lat === null ? null : ['lat' => (float) $trip->drivers_meetup_lat, 'lng' => (float) $trip->drivers_meetup_lng],
        ]);
        if ($points === [] || ! MeetupLocator::inTunisia($place['lat'], $place['lng'])) {
            $trip->save(); // the coordinates found, if any; nothing to route

            return;
        }

        $routes = array_map(fn (array $p) => $this->roads->drive($p['lat'], $p['lng'], $place['lat'], $place['lng']), $points);
        $failed = in_array(null, $routes, true);
        if ($failed && $trip->route_attempts + 1 < self::MAX_ATTEMPTS) {
            $trip->forceFill(['route_attempts' => $trip->route_attempts + 1])->save();

            return;
        }
        if ($failed) {
            $routes = array_map(fn (array $p) => $this->estimate($p, $place), $points);
        }
        $columns = ['route_estimated' => $failed, 'routed_at' => now(), 'route_attempts' => $trip->route_attempts + ($failed ? 1 : 0)];
        foreach ($routes as $from => $route) {
            $prefix = $from === 'meetup' ? 'meetup_route' : 'drivers_route';
            $columns["{$prefix}_km"] = (int) round($route['km']);
            $columns["{$prefix}_min"] = max(5, (int) (round($route['minutes'] / 5) * 5));
        }
        $trip->forceFill($columns)->save();
    }

    /** The route columns to clear when a link or the place changes, so the next run starts over. */
    public static function reset(): array
    {
        return [
            'meetup_lat' => null, 'meetup_lng' => null, 'drivers_meetup_lat' => null, 'drivers_meetup_lng' => null,
            'meetup_route_km' => null, 'meetup_route_min' => null, 'drivers_route_km' => null, 'drivers_route_min' => null,
            'route_estimated' => false, 'routed_at' => null, 'route_attempts' => 0,
        ];
    }

    private function locate(Trip $trip, string $url, string $lat, string $lng): void
    {
        if ($trip->{$lat} !== null || $trip->{$url} === null || $trip->{$url} === '') {
            return;
        }
        $found = $this->locator->locate((string) $trip->{$url});
        if ($found !== null) {
            $trip->forceFill([$lat => $found['lat'], $lng => $found['lng']]);
        }
    }

    /**
     * @param  array{lat: float, lng: float}  $a
     * @param  array{lat: float, lng: float}  $b
     * @return array{km: float, minutes: float}
     */
    private function estimate(array $a, array $b): array
    {
        $r = 6371.0;
        $dLat = deg2rad($b['lat'] - $a['lat']);
        $dLng = deg2rad($b['lng'] - $a['lng']);
        $h = sin($dLat / 2) ** 2 + cos(deg2rad($a['lat'])) * cos(deg2rad($b['lat'])) * sin($dLng / 2) ** 2;
        $km = 2 * $r * asin(min(1.0, sqrt($h))) * self::ROAD_FACTOR;

        return ['km' => $km, 'minutes' => $km / self::ESTIMATE_KMH * 60];
    }
}
