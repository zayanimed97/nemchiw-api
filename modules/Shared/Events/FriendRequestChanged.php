<?php

namespace Modules\Shared\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * A friend request moved. `change`: requested (sent to a real person, never for a placeholder) or accepted.
 * Declines and cancels are silent. Dispatched after the transaction commits.
 */
final class FriendRequestChanged implements ShouldDispatchAfterCommit
{
    public function __construct(
        public readonly string $requestId,
        public readonly string $fromId,
        public readonly ?string $toId,
        public readonly string $change,
    ) {}
}
