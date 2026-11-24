<?php

namespace Modules\Centres\Services;

use Carbon\CarbonImmutable;
use Modules\Billing\Contracts\CentreSubscriptions;
use Modules\Centres\Contracts\CentreListing;
use Modules\Centres\Contracts\CentreManagers;
use Modules\Centres\Models\Centre;
use Modules\Centres\Models\CentreExtra;
use Modules\Centres\Models\StayOption;
use Modules\Identity\Contracts\Accounts;
use Modules\Shared\Places\PlaceStatus;

final class EloquentCentreListing implements CentreListing
{
    public function __construct(
        private readonly CentreManagers $managers,
        private readonly CentreSubscriptions $subscriptions,
        private readonly Availability $availability,
        private readonly Accounts $accounts,
    ) {}

    public function bookable(string $centreId): bool
    {
        $centre = Centre::query()->where('status', PlaceStatus::LIVE)->find($centreId);
        $owner = $this->managers->ownerOf($centreId);

        return $centre !== null && $owner !== null && $centre->bookings_off_at === null
            && StayOption::query()->where('centre_id', $centreId)->exists()
            && $this->subscriptions->isActive($centreId)
            && ! $this->accounts->isBanned($owner); // a banned manager can't answer requests
    }

    public function listing(string $centreId): ?array
    {
        $centre = Centre::query()->find($centreId);
        if ($centre === null) {
            return null;
        }
        $options = [];
        foreach (StayOption::query()->where('centre_id', $centreId)->orderBy('position')->get() as $o) {
            $options[$o->id] = ['id' => $o->id, 'name' => $o->name, 'unit' => $o->unit, 'capacity' => $o->capacity, 'priceTnd' => $o->price_tnd];
        }
        $extras = [];
        foreach (CentreExtra::query()->where('centre_id', $centreId)->orderBy('position')->get() as $e) {
            $extras[$e->id] = ['id' => $e->id, 'name' => $e->name, 'priceTnd' => $e->price_tnd, 'per' => $e->per, 'limited' => $e->stock !== null];
        }

        return [
            'centreId' => $centre->id, 'name' => $centre->name, 'ownerId' => $this->managers->ownerOf($centreId),
            'phone' => $centre->phone, 'latitude' => $centre->latitude, 'longitude' => $centre->longitude,
            'checkinFrom' => $centre->checkin_from, 'checkoutBy' => $centre->checkout_by, 'entryFeeTnd' => (int) $centre->entry_fee_tnd,
            'openMonths' => array_map('intval', array_values($centre->open_months ?? [])),
            'options' => $options, 'extras' => $extras,
        ];
    }

    public function left(string $centreId, string $checkIn, int $nights): array
    {
        return $this->availability->left($centreId, CarbonImmutable::parse($checkIn), $nights);
    }
}
