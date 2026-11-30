<?php

namespace Modules\Trips\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

final class TripRoute extends Model
{
    use HasUlids;

    public const PENDING = 'pending';

    public const LIVE = 'live';

    public const REJECTED = 'rejected';

    public const REPLACED = 'replaced';

    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected $fillable = [
        'series_id', 'series_hike_id', 'organiser_id', 'status', 'points', 'meeting_points', 'length_m', 'climb_m', 'recorded_at',
        'corridor_hash', 'corridor_for', 'reviewed_by', 'reject_reason',
    ];

    protected function casts(): array
    {
        return ['points' => 'array', 'meeting_points' => 'array', 'recorded_at' => 'datetime',
            'length_m' => 'integer', 'climb_m' => 'integer'];
    }

    public static function liveFor(?string $seriesHikeId): ?self
    {
        return $seriesHikeId === null ? null : self::query()->where('series_hike_id', $seriesHikeId)->where('status', self::LIVE)->first();
    }
}
