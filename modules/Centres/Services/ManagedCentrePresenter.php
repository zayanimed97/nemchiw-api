<?php

namespace Modules\Centres\Services;

use Modules\Bookings\Contracts\Stays;
use Modules\Centres\Contracts\CentreListing;
use Modules\Centres\Models\AllocationRule;
use Modules\Centres\Models\Centre;
use Modules\Centres\Models\CentreExtra;
use Modules\Centres\Models\StayOption;
use Modules\Media\Contracts\PlacePhotos;
use Modules\Reviews\Contracts\Ratings;
use Modules\Shared\Places\PlaceKind;
use Modules\Shared\Support\Iso;

/** The listing as the public sees it, plus what only the manager sees (allocations, stock, rules). */
final class ManagedCentrePresenter
{
    public function __construct(
        private readonly PlacePhotos $photos,
        private readonly Ratings $ratings,
        private readonly CentreListing $listing,
        private readonly Stays $stays,
    ) {}

    public function present(Centre $centre): array
    {
        return [
            ...self::listingFields($centre),
            'photos' => $this->photos->hashesFor(PlaceKind::CENTRE, [$centre->id])[$centre->id] ?? [],
            'rating' => $this->ratings->for(PlaceKind::CENTRE, [$centre->id])[$centre->id],
            'updatedAt' => Iso::format($centre->updated_at),
            'options' => StayOption::query()->where('centre_id', $centre->id)->orderBy('position')->orderBy('created_at')->get()
                ->map(fn (StayOption $o) => [...self::option($o), 'defaultAllocation' => $o->default_allocation, 'position' => $o->position])->all(),
            'extras' => CentreExtra::query()->where('centre_id', $centre->id)->orderBy('position')->orderBy('created_at')->get()
                ->map(fn (CentreExtra $e) => [...self::extra($e), 'stock' => $e->stock, 'position' => $e->position])->all(),
            'allocationRules' => AllocationRule::query()->where('centre_id', $centre->id)->orderByDesc('created_at')->orderByDesc('id')->get()
                ->map(fn (AllocationRule $r) => [
                    'id' => $r->id, 'startsOn' => $r->starts_on->format('Y-m-d'), 'endsOn' => $r->ends_on->format('Y-m-d'),
                    'weekdays' => $r->weekdays, 'optionIds' => $r->option_ids, 'places' => $r->places, 'note' => $r->note,
                    'createdAt' => Iso::format($r->created_at),
                ])->all(),
            'bookable' => $this->listing->bookable($centre->id),
            'bookingsOff' => $centre->bookings_off_at !== null,
            'bookings' => $this->stays->hostedFor($centre->id),
            'record' => $this->stays->recordFor($centre->id),
        ];
    }

    /** The fields every reader of a centre gets, before photos and rating. */
    public static function listingFields(Centre $centre): array
    {
        return [
            'id' => $centre->id,
            'name' => $centre->name,
            'description' => $centre->description,
            'latitude' => $centre->latitude,
            'longitude' => $centre->longitude,
            'governorate' => $centre->governorate,
            'amenities' => array_values($centre->amenities),
            'phone' => $centre->phone,
            'link' => $centre->link,
            'openMonths' => array_map('intval', array_values($centre->open_months)),
            'activities' => array_values($centre->activities ?? []),
            'ownActivities' => array_values($centre->own_activities ?? []),
            'houseRules' => $centre->rules,
            'checkinFrom' => $centre->checkin_from,
            'checkoutBy' => $centre->checkout_by,
            'entryFeeTnd' => (int) $centre->entry_fee_tnd,
        ];
    }

    public static function option(StayOption $o): array
    {
        return [
            'id' => $o->id, 'name' => $o->name, 'included' => $o->included === [] ? null : $o->included, 'unit' => $o->unit,
            'capacity' => $o->capacity, 'priceTnd' => $o->price_tnd, 'breakfastIncluded' => $o->breakfast_included,
        ];
    }

    public static function extra(CentreExtra $e): array
    {
        return ['id' => $e->id, 'name' => $e->name, 'priceTnd' => $e->price_tnd, 'per' => $e->per];
    }
}
