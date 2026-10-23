<?php

namespace Modules\Bookings\Models;

use Illuminate\Database\Eloquent\Model;

final class BookingExtra extends Model
{
    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected $fillable = ['extra_id', 'name', 'per', 'price_tnd', 'quantity', 'asked_quantity', 'limited'];

    protected function casts(): array
    {
        return ['name' => 'array', 'price_tnd' => 'integer', 'quantity' => 'integer', 'asked_quantity' => 'integer', 'limited' => 'boolean'];
    }
}
