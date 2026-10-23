<?php

namespace Modules\Bookings\Models;

use Illuminate\Database\Eloquent\Model;

final class BookingLine extends Model
{
    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected $fillable = ['option_id', 'name', 'unit', 'capacity', 'price_tnd', 'quantity', 'asked_quantity'];

    protected function casts(): array
    {
        return ['name' => 'array', 'capacity' => 'integer', 'price_tnd' => 'integer', 'quantity' => 'integer', 'asked_quantity' => 'integer'];
    }
}
