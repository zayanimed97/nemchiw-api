<?php

namespace Modules\Bookings\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class BookingReport extends Model
{
    use HasUlids;

    public const REASONS = ['unpaid', 'no_show_risk', 'behaviour', 'other'];

    public const OUTCOMES = ['closed_no_penalty', 'closed_centre', 'dismissed'];

    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected $fillable = ['booking_id', 'reporter_id', 'reason', 'note', 'status', 'resolved_at', 'resolved_by'];

    protected function casts(): array
    {
        return ['resolved_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
