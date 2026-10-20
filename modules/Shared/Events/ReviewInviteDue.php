<?php

namespace Modules\Shared\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/** The morning after a trip: ask a scanned camper how it went. `placeName` is localized. */
final class ReviewInviteDue implements ShouldDispatchAfterCommit
{
    /** @param array<string, string> $placeName */
    public function __construct(
        public readonly string $userId,
        public readonly string $tripId,
        public readonly array $placeName,
    ) {}
}
