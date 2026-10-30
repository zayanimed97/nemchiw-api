<?php

namespace Modules\Safety\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $network_id
 * @property string $user_id
 * @property int $member_index 0 = the organiser (or the centre's manager)
 * @property ?Carbon $scanned_at
 * @property ?Carbon $last_nudged_at
 */
class SafetyMember extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['member_index' => 'integer', 'scanned_at' => 'datetime', 'last_nudged_at' => 'datetime'];
    }
}
