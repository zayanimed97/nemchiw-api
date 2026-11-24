<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Modules\Weather\Contracts\WeatherUnavailable;
use Modules\Weather\Services\OpenMeteoForecasts;

/** One Open-Meteo answer for 2026-12-05 and 06 (Tunis), hourly through the 7th. */
function openMeteoAnswer(): array
{
    $times = [];
    $temps = [];
    foreach (['2026-12-05', '2026-12-06', '2026-12-07'] as $date) {
        for ($h = 0; $h < 24; $h++) {
            $times[] = sprintf('%sT%02d:00', $date, $h);
            $temps[] = $date === '2026-12-05' && $h >= 18 ? 1.0 : 9.0; // a freezing first night
        }
    }

    return [
        'daily' => [
            'time' => ['2026-12-05', '2026-12-06'],
            'weather_code' => [95, 1],
            'temperature_2m_max' => [18, 17],
            'temperature_2m_min' => [1, 8],
            'precipitation_sum' => [6, 0],
            'precipitation_probability_max' => [80, 10],
            'wind_speed_10m_max' => [30, 10],
            'wind_gusts_10m_max' => [62, 20],
            'sunrise' => ['2026-12-05T07:20', '2026-12-06T07:21'],
            'sunset' => ['2026-12-05T17:10', '2026-12-06T17:10'],
        ],
        'hourly' => ['time' => $times, 'temperature_2m' => $temps],
    ];
}

beforeEach(fn () => $this->travelTo(CarbonImmutable::parse('2026-12-04T10:00:00Z')));

it('gives each date its verdict, and null past the forecast', function () {
    Http::fake(['api.open-meteo.com/*' => Http::response(openMeteoAnswer())]);

    $days = app(OpenMeteoForecasts::class)->days('spot', 36.78, 8.69, ['2026-12-05', '2026-12-06', '2026-12-20']);

    expect(array_column($days, 'verdict'))->toBe(['avoid', 'good', null])
        ->and(array_column($days, 'date'))->toBe(['2026-12-05', '2026-12-06', '2026-12-20'])
        ->and(array_column($days[0]['reasons'], 'kind'))->toBe(['storm', 'rain', 'gusts', 'nightCold']);
});

it('uses the hiking profile for a trail', function () {
    Http::fake(['api.open-meteo.com/*' => Http::response(openMeteoAnswer())]);

    $days = app(OpenMeteoForecasts::class)->days('trail', 36.40, 10.14, ['2026-12-05']);

    expect(array_column($days[0]['reasons'], 'kind'))->toBe(['storm', 'rain', 'gusts']);
});

it('keeps a forecast for 3 hours per place', function () {
    Http::fake(['api.open-meteo.com/*' => Http::response(openMeteoAnswer())]);

    app(OpenMeteoForecasts::class)->days('spot', 36.78, 8.69, ['2026-12-05']);
    app(OpenMeteoForecasts::class)->days('spot', 36.78, 8.69, ['2026-12-06']);
    Http::assertSentCount(1);

    $this->travel(181)->minutes();
    app(OpenMeteoForecasts::class)->days('spot', 36.78, 8.69, ['2026-12-06']);
    Http::assertSentCount(2);
});

it('says unavailable when the fetch fails and nothing is kept', function () {
    Http::fake(['api.open-meteo.com/*' => Http::response('down', 500)]);

    app(OpenMeteoForecasts::class)->days('spot', 36.78, 8.69, ['2026-12-05']);
})->throws(WeatherUnavailable::class);
