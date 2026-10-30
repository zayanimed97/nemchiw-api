<?php

namespace Modules\Safety\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The newest status the server holds for one member of a network.
 *
 * @property string $network_id
 * @property int $member_index
 * @property Carbon $status_at
 * @property ?int $battery
 * @property bool $charging
 * @property bool $has_data
 * @property bool $sharing_off
 * @property ?float $lat
 * @property ?float $lng
 * @property ?int $accuracy_m
 * @property ?Carbon $position_at
 * @property string $via_user_id
 * @property Carbon $received_at
 */
class SafetyStatus extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'member_index' => 'integer', 'status_at' => 'datetime', 'battery' => 'integer', 'charging' => 'boolean',
            'has_data' => 'boolean', 'sharing_off' => 'boolean', 'lat' => 'float', 'lng' => 'float',
            'accuracy_m' => 'integer', 'position_at' => 'datetime', 'received_at' => 'datetime',
        ];
    }
}
