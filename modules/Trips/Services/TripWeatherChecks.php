<?php

namespace Modules\Trips\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Trips\Models\Trip;
use Modules\Weather\Contracts\PlaceWeather;
use Modules\Weather\Contracts\WeatherUnavailable;

/** The forecast for a trip's days at its place, as the weather refund rule reads it. */
final class TripWeatherChecks
{
    public function __construct(private readonly PlaceWeather $weather) {}

    /** @return list<string> the Tunis dates a trip covers */
    public static function dates(CarbonImmutable $startsAt, CarbonImmutable $endsAt): array
    {
        $dates = [];
        $last = $endsAt->setTimezone('Africa/Tunis')->startOfDay();
        for ($d = $startsAt->setTimezone('Africa/Tunis')->startOfDay(); $d->lessThanOrEqualTo($last); $d = $d->addDay()) {
            $dates[] = $d->toDateString();
        }

        return $dates;
    }

    /**
     * The forecast now, without saving. Null when it can't be fetched.
     *
     * @return list<array{date: string, verdict: ?string, reasons: list<array<string, mixed>>}>|null
     */
    public function now(string $placeKind, ?float $latitude, ?float $longitude, CarbonImmutable $startsAt, CarbonImmutable $endsAt): ?array
    {
        if ($latitude === null || $longitude === null) {
            return null;
        }
        try {
            return $this->weather->days($placeKind, $latitude, $longitude, self::dates($startsAt, $endsAt));
        } catch (WeatherUnavailable) {
            return null;
        }
    }

    /** @return list<array{date: string, verdict: ?string, reasons: list<array<string, mixed>>}>|null for a saved trip */
    public function forTrip(Trip $trip): ?array
    {
        return $this->now($trip->destination_kind,
            isset($trip->destination['latitude']) ? (float) $trip->destination['latitude'] : null,
            isset($trip->destination['longitude']) ? (float) $trip->destination['longitude'] : null,
            CarbonImmutable::instance($trip->starts_at), CarbonImmutable::instance($trip->ends_at));
    }

    /** @return list<array{date: string, verdict: ?string, reasons: list<array<string, mixed>>}>|null saved, or null when unavailable */
    public function snapshot(Trip $trip, string $reason, ?array $days = null): ?array
    {
        $days ??= $this->forTrip($trip);
        if ($days !== null) {
            DB::table('trip_weather_checks')->insert([
                'id' => strtolower((string) Str::ulid()), 'trip_id' => $trip->id, 'reason' => $reason,
                'days' => json_encode($days), 'created_at' => now()->format('Y-m-d H:i:s.v'),
            ]);
        }

        return $days;
    }

    /** @return list<array{date: string, verdict: ?string, reasons: list<array<string, mixed>>}>|null the last check saved when publishing or moving the dates */
    public function lastBeforeCancel(string $tripId): ?array
    {
        $json = DB::table('trip_weather_checks')->where('trip_id', $tripId)->where('reason', '!=', 'cancel')
            ->orderByDesc('created_at')->orderByDesc('id')->value('days');

        return $json === null ? null : json_decode((string) $json, true);
    }
}
