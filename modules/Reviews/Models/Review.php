<?php

namespace Modules\Reviews\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $trip_id
 * @property string $user_id
 * @property string $organiser_id
 * @property string $place_kind
 * @property string $place_id
 * @property ?string $live_version_id
 * @property ?string $latest_version_id
 * @property ?Carbon $removed_at
 * @property ?Carbon $hidden_at
 */
class Review extends Model
{
    use HasUlids;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['removed_at' => 'datetime', 'hidden_at' => 'datetime'];
    }

    /** @return BelongsTo<ReviewVersion, $this> */
    public function live(): BelongsTo
    {
        return $this->belongsTo(ReviewVersion::class, 'live_version_id');
    }

    /** @return BelongsTo<ReviewVersion, $this> */
    public function latest(): BelongsTo
    {
        return $this->belongsTo(ReviewVersion::class, 'latest_version_id');
    }
}
