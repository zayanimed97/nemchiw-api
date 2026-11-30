<?php

namespace Modules\Trips\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A trip prepared once: what every date shares. Each date is a Trip with this series_id. */
final class TripSeries extends Model
{
    use HasUlids;

    protected $table = 'trip_series';

    protected $fillable = [
        'organiser_id', 'kind', 'destination_kind', 'destination_id', 'destination', 'title', 'description',
        'contact_name', 'contact_phone', 'contact_locale', 'activities',
    ];

    protected $attributes = ['activities' => '[]'];

    /** The columns a series shares with its dates, the same names on both tables. */
    public const SHARED = ['kind', 'destination_kind', 'destination_id', 'destination', 'title', 'description',
        'contact_name', 'contact_phone', 'contact_locale', 'activities'];

    protected function casts(): array
    {
        return ['destination' => 'array', 'activities' => 'array'];
    }

    /** @return HasMany<Trip, $this> */
    public function dates(): HasMany
    {
        return $this->hasMany(Trip::class, 'series_id');
    }

    /** @return HasMany<SeriesHike, $this> */
    public function hikes(): HasMany
    {
        return $this->hasMany(SeriesHike::class, 'series_id')->orderBy('day');
    }

    /** A series from what a trip holds today. */
    public static function fromTrip(Trip $trip): self
    {
        return self::query()->create(['organiser_id' => $trip->organiser_id]
            + collect(self::SHARED)->mapWithKeys(fn (string $c) => [$c => $trip->{$c}])->all());
    }

    /** Every trip without a series gets one of its own (the migration, and trips made by older code paths). */
    public static function backfill(): void
    {
        // By id, not by offset: the rows leave the filter as they are updated.
        Trip::query()->whereNull('series_id')->lazyById(500)->each(function (Trip $trip) {
            $trip->forceFill(['series_id' => self::fromTrip($trip)->id])->save();
        });
    }
}
