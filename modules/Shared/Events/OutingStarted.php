<?php

namespace Modules\Shared\Events;

/** A leader started an outing and has a party: its members hear to scan the code when they meet. */
final class OutingStarted
{
    /** @param  list<string>  $recipientIds */
    public function __construct(
        public readonly string $outingId,
        public readonly string $leaderName,
        public readonly string $startsAt,
        public readonly array $recipientIds,
    ) {}
}
