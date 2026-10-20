<?php

namespace Modules\Shared\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/** An admin lifted a ban. */
final class UserUnbanned implements ShouldDispatchAfterCommit
{
    public function __construct(public readonly string $userId) {}
}
