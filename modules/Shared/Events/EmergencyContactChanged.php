<?php

namespace Modules\Shared\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/** A person set, changed or removed their emergency contact. */
final class EmergencyContactChanged implements ShouldDispatchAfterCommit
{
    public function __construct(public readonly string $userId) {}
}
