<?php

namespace Modules\Shared\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/** Bought credits run out in 14 days (sent once per lot). `expiresAt` is ISO UTC. */
final class CreditsExpiring implements ShouldDispatchAfterCommit
{
    public function __construct(
        public readonly string $organiserId,
        public readonly int $credits,
        public readonly string $expiresAt,
    ) {}
}
