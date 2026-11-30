<?php

namespace Modules\Shared\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/** A hike of a published trip moved (weather): a line in every open conversation of that date. */
final class HikeMoved implements ShouldDispatchAfterCommit
{
    public function __construct(
        public readonly string $tripId,
        public readonly string $organiserId,
        public readonly int $day,
        public readonly string $startsAt,
    ) {}
}
