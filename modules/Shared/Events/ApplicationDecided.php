<?php

namespace Modules\Shared\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/** The admin decided an organiser application. `outcome`: approved, rejected, revoked. */
final class ApplicationDecided implements ShouldDispatchAfterCommit
{
    /** `trial`: approved with the 10 free credits. */
    public function __construct(public readonly string $userId, public readonly string $outcome, public readonly bool $trial = false) {}
}
