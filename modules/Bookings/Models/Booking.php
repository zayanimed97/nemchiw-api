<?php

namespace Modules\Bookings\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Booking extends Model
{
    use HasUlids;

    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected $fillable = [
        'centre_id', 'leader_id', 'party_id', 'check_in', 'nights', 'people', 'note', 'status', 'withdrawn_from',
        'after_changes', 'total_tnd', 'code_secret', 'accepted_at', 'joined_at', 'ended_at', 'ended_by', 'reminded_at',
    ];

    protected $hidden = ['code_secret'];

    protected function casts(): array
    {
        return [
            'check_in' => 'immutable_date',
            'nights' => 'integer',
            'people' => 'integer',
            'after_changes' => 'boolean',
            'total_tnd' => 'integer',
            'code_secret' => 'encrypted',
            'accepted_at' => 'immutable_datetime',
            'joined_at' => 'immutable_datetime',
            'ended_at' => 'immutable_datetime',
            'reminded_at' => 'immutable_datetime',
            'scan_window_started_at' => 'immutable_datetime',
            'scan_locked_until' => 'immutable_datetime',
        ];
    }

    /** @return HasMany<BookingLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(BookingLine::class);
    }

    /** @return HasMany<BookingExtra, $this> */
    public function extras(): HasMany
    {
        return $this->hasMany(BookingExtra::class);
    }

    /** @return HasMany<BookingMember, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(BookingMember::class);
    }
}
