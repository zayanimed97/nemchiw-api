<?php

namespace Modules\Trips\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Modules\Trips\Support\TripKind;

/** A hike on one date of a trip: a copy of its series hike with real times. */
final class TripHike extends Model
{
    use HasUlids;

    public const TZ = 'Africa/Tunis';

    /** What a trip can offer besides its hikes: the centres' list without hiking (a hike says it). */
    public const ACTIVITIES = ['swimming', 'kayak', 'horseRiding', 'mountainBiking', 'archery', 'stargazing', 'fishing', 'gamesArea'];

    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected $fillable = [
        'trip_id', 'series_hike_id', 'day', 'starts_at', 'ends_at', 'times_edited', 'difficulty', 'distance_m', 'climb_m', 'woken_at',
    ];

    protected function casts(): array
    {
        return [
            'day' => 'integer', 'starts_at' => 'datetime', 'ends_at' => 'datetime', 'woken_at' => 'datetime',
            'times_edited' => 'boolean', 'distance_m' => 'integer', 'climb_m' => 'integer',
        ];
    }

    /**
     * Every hike series from before hikes were a list gets one hike (day 1, the times of its first
     * date, no difficulty) and each of its dates a copy at the trip's own times; their routes follow.
     * Safe to run again: a series that has hikes is skipped.
     */
    public static function backfill(): void
    {
        TripSeries::query()->whereIn('kind', [TripKind::HIKE_PRO, TripKind::HIKE_COMMUNITY])
            ->whereNotIn('id', SeriesHike::query()->select('series_id'))
            ->lazyById(200)
            ->each(function (TripSeries $series) {
                $dates = Trip::query()->where('series_id', $series->id)->orderBy('starts_at')->get();
                $first = $dates->first();
                if ($first === null) {
                    return;
                }
                $local = fn ($at) => CarbonImmutable::instance($at)->setTimezone(self::TZ)->format('H:i');
                $hike = SeriesHike::query()->create([
                    'series_id' => $series->id, 'day' => 1,
                    'starts_time' => $local($first->starts_at), 'ends_time' => $local($first->ends_at),
                ]);
                foreach ($dates as $trip) {
                    self::query()->create([
                        'trip_id' => $trip->id, 'series_hike_id' => $hike->id, 'day' => 1,
                        'starts_at' => $trip->starts_at, 'ends_at' => $trip->ends_at,
                    ]);
                }
                TripRoute::query()->where('series_id', $series->id)->update(['series_hike_id' => $hike->id]);
            });
    }
}
