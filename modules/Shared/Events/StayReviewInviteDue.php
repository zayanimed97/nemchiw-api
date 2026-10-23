<?php

namespace Modules\Shared\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/** The morning after check-out: ask a scanned camper how the stay went. `placeName` is localized. */
final class StayReviewInviteDue implements ShouldDispatchAfterCommit
{
    /** @param array<string, string> $placeName */
    public function __construct(
        public readonly string $userId,
        public readonly string $bookingId,
        public readonly array $placeName,
    ) {}
}
