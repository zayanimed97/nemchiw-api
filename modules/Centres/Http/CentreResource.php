<?php

namespace Modules\Centres\Http;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Centres\Models\Centre;
use Modules\Shared\Support\Iso;

/** @mixin Centre */
final class CentreResource extends JsonResource
{
    /** @param list<string> $photos */
    /** @param array{average: ?float, ratings: int, reviews: int, went: ?int}|null $rating */
    /** @param array{options: list<array>, extras: list<array>, bookable: bool}|null $listing */
    public function __construct(Centre $resource, private readonly array $photos = [], private readonly ?array $rating = null, private readonly ?array $listing = null)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'governorate' => $this->governorate,
            'amenities' => array_values($this->amenities),
            'priceFromTnd' => $this->priceFrom(),
            'phone' => $this->phone,
            'link' => $this->link,
            'openMonths' => array_map('intval', array_values($this->open_months)),
            'photos' => $this->photos,
            'rating' => $this->rating ?? ['average' => null, 'ratings' => 0, 'reviews' => 0, 'went' => 0],
            'activities' => array_values($this->activities ?? []),
            'ownActivities' => array_values($this->own_activities ?? []),
            'houseRules' => $this->rules,
            'checkinFrom' => $this->checkin_from,
            'checkoutBy' => $this->checkout_by,
            'entryFeeTnd' => (int) $this->entry_fee_tnd,
            'bookable' => $this->listing['bookable'] ?? false,
            'options' => $this->listing['options'] ?? [],
            'extras' => $this->listing['extras'] ?? [],
            'updatedAt' => Iso::format($this->updated_at),
        ];
    }

    /** Entry plus the lowest option price once the centre has options; before that the admin's figure. */
    private function priceFrom(): ?float
    {
        $prices = array_column($this->listing['options'] ?? [], 'priceTnd');

        return $prices === [] ? $this->price_from_tnd : (float) ((int) $this->entry_fee_tnd + min($prices));
    }
}
