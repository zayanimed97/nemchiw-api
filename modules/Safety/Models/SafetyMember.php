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
 * @property ?string $secret base64 of 32 bytes: signs this member's alarm events
 */
class SafetyMember extends Model
{
    /** This member's secret, made on first need (members who joined before secrets existed). */
    public function secretOrNew(): string
    {
        if ($this->secret === null) {
            $this->forceFill(['secret' => base64_encode(random_bytes(32))])->save();
        }

        return (string) $this->secret;
    }

    public $timestamps = false;

    protected $guarded = [];

    protected $hidden = ['secret'];

    protected function casts(): array
    {
        return ['member_index' => 'integer', 'scanned_at' => 'datetime', 'last_nudged_at' => 'datetime', 'secret' => 'encrypted'];
    }
}
