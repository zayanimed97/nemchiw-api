<?php

namespace Modules\Trips\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * A hike of a series: its day within the trip (1-based), its usual times in Tunis, how hard it is,
 * the organiser's estimates. Its recorded route is shared by every date (trip_routes.series_hike_id).
 */
final class SeriesHike extends Model
{
    use HasUlids;

    public const DIFFICULTIES = ['easy', 'moderate', 'hard', 'expert'];

    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected $fillable = ['series_id', 'day', 'starts_time', 'ends_time', 'difficulty', 'distance_m', 'climb_m'];

    protected function casts(): array
    {
        return ['day' => 'integer', 'distance_m' => 'integer', 'climb_m' => 'integer'];
    }
}
