<?php

namespace Modules\Trips\Models;

use Illuminate\Database\Eloquent\Model;

final class TripVehicle extends Model
{
    protected $fillable = ['trip_id', 'position', 'type', 'seats'];

    protected function casts(): array
    {
        return ['position' => 'integer', 'seats' => 'integer'];
    }
}
