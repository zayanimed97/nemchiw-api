<?php

namespace Modules\Trips\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Trips\Support\RequestStatus;

/** No factory or User relation here: Identity's models are off limits (arch test). Test factories live in tests/Factories. */
final class Trip extends Model
{
    use HasUlids;

    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected $fillable = [
        'organiser_id', 'kind', 'title', 'description', 'destination_kind', 'destination_id', 'destination',
        'meetup_url', 'meetup_at', 'transport', 'drivers_meetup_url', 'drivers_meetup_at', 'starts_at', 'ends_at', 'seats', 'price_tnd', 'women_only', 'verified_only', 'status', 'cancelled_at',
        'contact_name', 'contact_phone', 'contact_locale', 'series_id', 'note',
        'first_accepted_at', 'credits_spent', 'cancel_reason', 'cancelled_by', 'activities',
        'meetup_lat', 'meetup_lng', 'drivers_meetup_lat', 'drivers_meetup_lng', 'meetup_route_km', 'meetup_route_min',
        'drivers_route_km', 'drivers_route_min', 'route_estimated', 'routed_at', 'route_attempts',
    ];

    protected $attributes = ['activities' => '[]'];

    protected function casts(): array
    {
        return [
            'destination' => 'array',
            'activities' => 'array',
            'meetup_at' => 'datetime',
            'drivers_meetup_at' => 'datetime',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'reminded_at' => 'datetime',
            'first_accepted_at' => 'datetime',
            'credits_spent' => 'integer',
            'seats' => 'integer',
            'price_tnd' => 'integer',
            'women_only' => 'boolean',
            'verified_only' => 'boolean',
            'route_estimated' => 'boolean',
            'route_attempts' => 'integer',
            'routed_at' => 'datetime',
        ];
    }

    /** @return HasMany<TripRequest, $this> */
    public function requests(): HasMany
    {
        return $this->hasMany(TripRequest::class);
    }

    /** @return HasMany<TripVehicle, $this> one for now (complaints round 4), a list so several is a small step */
    public function vehicles(): HasMany
    {
        return $this->hasMany(TripVehicle::class)->orderBy('position');
    }

    /** @return HasMany<TripHike, $this> at most one a day, in day order */
    public function hikes(): HasMany
    {
        return $this->hasMany(TripHike::class)->orderBy('day');
    }

    /** Seats for campers across the vehicles; 0 when everyone meets on site. */
    public function vehicleSeats(): int
    {
        return (int) $this->vehicles()->sum('seats');
    }

    /** Vehicle seats held: unlike trip seats, held from accept, since the scan happens at the departure. */
    public function vehicleSeatsHeld(): int
    {
        return (int) $this->requests()->whereIn('status', [RequestStatus::ACCEPTED, RequestStatus::JOINED])->sum('vehicle_seats');
    }

    /** Whether anyone has been accepted (or has joined): from then on the price and women-only are fixed. */
    public function hasAccepted(): bool
    {
        return $this->requests()->whereIn('status', [RequestStatus::ACCEPTED, RequestStatus::JOINED])->exists();
    }

    /** People holding a seat: members of joined requests. */
    public function joinedCount(): int
    {
        return TripRequestMember::query()
            ->whereIn('request_id', $this->requests()->where('status', RequestStatus::JOINED)->select('id'))
            ->count();
    }
}
