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
        'meetup_url', 'meetup_at', 'starts_at', 'ends_at', 'seats', 'price_tnd', 'women_only', 'verified_only', 'status', 'cancelled_at',
        'contact_name', 'contact_phone', 'contact_locale', 'series_id', 'note',
        'first_accepted_at', 'credits_spent', 'cancel_reason', 'cancelled_by',
    ];

    protected function casts(): array
    {
        return [
            'destination' => 'array',
            'meetup_at' => 'datetime',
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
        ];
    }

    /** @return HasMany<TripRequest, $this> */
    public function requests(): HasMany
    {
        return $this->hasMany(TripRequest::class);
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
