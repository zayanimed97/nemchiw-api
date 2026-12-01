<?php

namespace Modules\Trips\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Trips\Support\RideStatus;

/**
 * Seats a camper offers in their own car, not counting their own party.
 *
 * @property string $id
 * @property string $trip_id
 * @property string $driver_id
 * @property string $request_id
 * @property int $seats
 * @property string|null $leaving_from
 * @property \Carbon\Carbon|null $leaves_at
 * @property \Carbon\Carbon|null $removed_at
 */
final class TripCar extends Model
{
    use HasUlids;

    protected $fillable = ['trip_id', 'driver_id', 'request_id', 'seats', 'leaving_from', 'leaves_at', 'removed_at'];

    protected function casts(): array
    {
        return ['seats' => 'integer', 'leaves_at' => 'datetime', 'removed_at' => 'datetime'];
    }

    /** @return HasMany<TripRide, $this> */
    public function rides(): HasMany
    {
        return $this->hasMany(TripRide::class, 'car_id');
    }

    public function seatsHeld(): int
    {
        return (int) $this->rides()->where('status', RideStatus::ACCEPTED)->sum('seats');
    }

    public function seatsLeft(): int
    {
        return max(0, $this->seats - $this->seatsHeld());
    }
}
