<?php

namespace Modules\Safety\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $kind trip, stay
 * @property string $subject_id
 * @property ?string $organiser_id
 * @property string $key base64 of 32 bytes
 * @property Carbon $ends_at
 * @property ?Carbon $ended_notified_at
 */
class SafetyNetwork extends Model
{
    use HasUlids;

    protected $guarded = [];

    protected $hidden = ['key'];

    protected function casts(): array
    {
        return ['key' => 'encrypted', 'ends_at' => 'datetime', 'ended_notified_at' => 'datetime'];
    }

    /** @return HasMany<SafetyMember, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(SafetyMember::class, 'network_id')->orderBy('member_index');
    }
}
