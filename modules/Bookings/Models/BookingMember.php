<?php

namespace Modules\Bookings\Models;

use Illuminate\Database\Eloquent\Model;

final class BookingMember extends Model
{
    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected $fillable = ['booking_id', 'user_id', 'scanned_at'];

    protected function casts(): array
    {
        return ['scanned_at' => 'immutable_datetime'];
    }
}
