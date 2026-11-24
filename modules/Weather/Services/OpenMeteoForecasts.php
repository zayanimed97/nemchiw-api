<?php

namespace Modules\Weather\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Modules\Weather\Contracts\PlaceWeather;
use Modules\Weather\Contracts\WeatherUnavailable;
use Modules\Weather\Support\Verdict;
use Throwable;

/** Open-Meteo, the same fields and night rule as the app (src/features/weather/openMeteo.ts). */
final class OpenMeteoForecasts implements PlaceWeather
{
    public function days(string $placeKind, float $latitude, float $longitude, array $dates): array
    {
        $forecast = $this->forecast($latitude, $longitude);
        $profile = Verdict::profileFor($placeKind);

        return array_map(function (string $date) use ($forecast, $profile) {
            $day = $forecast[$date] ?? null;
            if ($day === null) {
                return ['date' => $date, 'verdict' => null, 'reasons' => []];
            }
            $verdict = Verdict::compute($day, $profile);

            return ['date' => $date, 'verdict' => $verdict['level'], 'reasons' => $verdict['reasons']];
        }, $dates);
    }

    /** @return array<string, array{weatherCode: float, tempMax: float, nightMin: float, precipSum: float, precipProbability: float, gustMax: float}> */
    private function forecast(float $latitude, float $longitude): array
    {
        $key = sprintf('weather:%.4f,%.4f', $latitude, $longitude);
        $kept = Cache::get($key);
        if (is_array($kept)) {
            return $kept;
        }
        try {
            $response = Http::timeout(10)->get((string) config('weather.endpoint'), [
                'latitude' => sprintf('%.4f', $latitude),
                'longitude' => sprintf('%.4f', $longitude),
                'daily' => 'weather_code,temperature_2m_max,temperature_2m_min,precipitation_sum,precipitation_probability_max,wind_speed_10m_max,wind_gusts_10m_max,sunrise,sunset',
                'hourly' => 'temperature_2m',
                'timezone' => 'Africa/Tunis',
                'forecast_days' => (int) config('weather.forecast_days'),
                'wind_speed_unit' => 'kmh',
            ]);
            $body = $response->successful() ? $response->json() : null;
        } catch (Throwable) {
            $body = null;
        }
        if (! is_array($body) || ! isset($body['daily']['time'], $body['hourly']['time'])) {
            throw new WeatherUnavailable('No forecast right now');
        }
        $days = $this->parse($body);
        Cache::put($key, $days, CarbonImmutable::now()->addHours((int) config('weather.cache_hours')));

        return $days;
    }

    /** @param array<string, mixed> $loc @return array<string, array<string, float>> */
    private function parse(array $loc): array
    {
        $d = $loc['daily'];
        $days = [];
        foreach ($d['time'] as $i => $date) {
            $nextDayMin = $d['temperature_2m_min'][$i + 1] ?? $d['temperature_2m_min'][$i] ?? 0;
            $days[$date] = [
                'weatherCode' => (float) ($d['weather_code'][$i] ?? 0),
                'tempMax' => (float) ($d['temperature_2m_max'][$i] ?? 0),
                'nightMin' => $this->nightMinimum($date, $loc['hourly'], (float) $nextDayMin),
                'precipSum' => (float) ($d['precipitation_sum'][$i] ?? 0),
                'precipProbability' => (float) ($d['precipitation_probability_max'][$i] ?? 0),
                'gustMax' => (float) ($d['wind_gusts_10m_max'][$i] ?? 0),
            ];
        }

        return $days;
    }

    /** 18:00 on the day to 08:00 the next morning; fewer than 8 hours: the series was cut off. */
    private function nightMinimum(string $date, array $hourly, float $fallback): float
    {
        $start = $date.'T18:00';
        $end = CarbonImmutable::parse($date)->addDay()->toDateString().'T08:00';
        $min = INF;
        $hours = 0;
        foreach ($hourly['time'] as $i => $t) {
            $temp = $hourly['temperature_2m'][$i] ?? null;
            if ($t >= $start && $t <= $end && $temp !== null) {
                $min = min($min, (float) $temp);
                $hours++;
            }
        }

        return $hours >= 8 ? $min : $fallback;
    }
}
