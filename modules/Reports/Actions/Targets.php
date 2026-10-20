<?php

namespace Modules\Reports\Actions;

use Modules\Identity\Contracts\People;
use Modules\Reviews\Contracts\Moderation;
use Modules\Shared\Places\PlaceDirectory;
use Modules\Trips\Contracts\TripRequests;

/** What a report points at: does it exist, and who answers for it (warned or banned). */
final class Targets
{
    public function __construct(
        private readonly People $people,
        private readonly TripRequests $trips,
        private readonly Moderation $reviews,
        private readonly PlaceDirectory $places,
    ) {}

    public function exists(string $type, string $id): bool
    {
        return match ($type) {
            'place' => str_contains($id, ':') && $this->places->find(...explode(':', $id, 2)) !== null,
            'photo' => str_contains($id, ':') && $this->reviews->hasPhoto(...explode(':', $id, 2)),
            default => $this->personOf($type, $id) !== null,
        };
    }

    /** The person behind the target, or null (a place has none). */
    public function personOf(string $type, string $id): ?string
    {
        return match ($type) {
            'user' => array_key_exists($id, $this->people->publicProfiles([$id])) ? $id : null,
            'trip' => $this->trips->trip($id)['organiserId'] ?? null,
            'review' => $this->reviews->authorOf($id),
            'photo' => str_contains($id, ':') ? $this->reviews->authorOf(explode(':', $id, 2)[0]) : null,
            default => null,
        };
    }
}
