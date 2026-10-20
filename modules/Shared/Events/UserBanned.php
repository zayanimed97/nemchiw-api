<?php

namespace Modules\Shared\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/** An admin banned the person: their tokens are gone and sign-in is refused. */
final class UserBanned implements ShouldDispatchAfterCommit
{
    public function __construct(public readonly string $userId) {}
}
