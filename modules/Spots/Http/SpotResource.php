<?php

namespace Modules\Spots\Http;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Shared\Support\Iso;
use Modules\Spots\Models\Spot;

/** @mixin Spot */
final class SpotResource extends JsonResource
{
    /** @param list<string> $photos content hashes, cover first */
    /** @param array{average: ?float, ratings: int, reviews: int, went: ?int}|null $rating */
    public function __construct(Spot $resource, private readonly array $photos = [], private readonly ?array $rating = null)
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
            'type' => $this->type,
            'access' => $this->access,
            'water' => $this->water,
            'coverage' => $this->coverage,
            'permit' => $this->permit,
            'photos' => $this->photos,
            'rating' => $this->rating ?? ['average' => null, 'ratings' => 0, 'reviews' => 0, 'went' => 0],
            'updatedAt' => Iso::format($this->updated_at),
        ];
    }
}
