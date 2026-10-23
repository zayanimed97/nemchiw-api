<?php

namespace Modules\Shared\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/** An admin approved or rejected the latest version of a review. `status`: approved | rejected. */
final class ReviewDecided implements ShouldDispatchAfterCommit
{
    public function __construct(
        public readonly string $reviewId,
        public readonly string $userId,
        public readonly ?string $tripId,
        public readonly string $status,
        /** @var array<string, string> localized */
        public readonly array $placeName = [],
        /** Set instead of tripId for a centre stay's review. */
        public readonly ?string $bookingId = null,
    ) {}
}
