<?php

namespace Modules\Weather\Contracts;

/** The verdict for a place on given days, computed on the server the same way the app does. */
interface PlaceWeather
{
    /**
     * Profile: hiking for a trail, camping otherwise. A date past the forecast has a null verdict.
     *
     * @param  list<string>  $dates  Y-m-d, Tunis
     * @return list<array{date: string, verdict: 'good'|'risky'|'avoid'|null, reasons: list<array<string, mixed>>}>
     *
     * @throws WeatherUnavailable when the forecast can't be fetched and none is kept
     */
    public function days(string $placeKind, float $latitude, float $longitude, array $dates): array;
}
