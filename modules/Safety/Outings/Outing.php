<?php

namespace Modules\Safety\Outings;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id the safety network's id too
 * @property string $kind camp, hike
 * @property string $name
 * @property Carbon $starts_at
 * @property ?float $place_lat
 * @property ?float $place_lng
 * @property string $created_by
 * @property ?int $end_changed_at
 */
class Outing extends Model
{
    use HasUlids;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'place_lat' => 'float', 'place_lng' => 'float', 'end_changed_at' => 'integer'];
    }
}
