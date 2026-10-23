<?php

namespace Modules\Shared\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/** The team linked or unlinked a centre's manager. `ownerId` is the new owner, null when none. */
final class CentreManagerChanged implements ShouldDispatchAfterCommit
{
    public function __construct(public readonly string $centreId, public readonly ?string $ownerId) {}
}
