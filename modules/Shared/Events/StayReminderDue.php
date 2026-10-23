<?php

namespace Modules\Shared\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/** Once per accepted stay, the evening before check-in. */
final class StayReminderDue implements ShouldDispatchAfterCommit
{
    public function __construct(public readonly string $bookingId) {}
}
