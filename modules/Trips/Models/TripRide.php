<?php

namespace Modules\Trips\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A request's seats in someone's car.
 *
 * @property string $id
 * @property string $car_id
 * @property string $request_id
 * @property int $seats
 * @property string $status
 * @property \Carbon\Carbon|null $decided_at
 */
final class TripRide extends Model
{
    use HasUlids;

    protected $fillable = ['car_id', 'request_id', 'seats', 'status', 'decided_at'];

    protected function casts(): array
    {
        return ['seats' => 'integer', 'decided_at' => 'datetime'];
    }

    /** @return BelongsTo<TripCar, $this> */
    public function car(): BelongsTo
    {
        return $this->belongsTo(TripCar::class, 'car_id');
    }
}
