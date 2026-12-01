<?php

namespace Modules\Trips\Services;

use Illuminate\Support\Facades\Http;
use Modules\Trips\Contracts\RoadRoutes;
use Throwable;

/** OpenRouteService's free plan (driving-car). The key is `ORS_API_KEY`; without one, nothing is asked. */
final class OpenRouteServiceRoutes implements RoadRoutes
{
    public function drive(float $fromLat, float $fromLng, float $toLat, float $toLng): ?array
    {
        $key = (string) config('trips.ors_key');
        if ($key === '') {
            return null;
        }
        try {
            $response = Http::withHeaders(['Authorization' => $key])->timeout(10)
                ->post('https://api.openrouteservice.org/v2/directions/driving-car/geojson', [
                    'coordinates' => [[$fromLng, $fromLat], [$toLng, $toLat]],
                ]);
        } catch (Throwable) {
            return null;
        }
        $summary = $response->successful() ? $response->json('features.0.properties.summary') : null;
        if (! is_array($summary) || ! isset($summary['distance'], $summary['duration'])) {
            return null;
        }

        return ['km' => $summary['distance'] / 1000, 'minutes' => $summary['duration'] / 60];
    }
}
