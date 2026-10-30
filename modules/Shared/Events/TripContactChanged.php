<?php

namespace Modules\Shared\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/** The organiser named, changed or removed a trip's base contact. */
final class TripContactChanged implements ShouldDispatchAfterCommit
{
    public function __construct(public readonly string $tripId) {}
}
