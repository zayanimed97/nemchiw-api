<?php

namespace Modules\Shared\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * A centre booking moved. `change`: asked, accepted, declined, withdrawn, cancelled, closed,
 * scanned, lapsed, manager_changed (not an ending: `note` is the new owner's id). `by`: camper,
 * centre, admin, system. `managerId` is the centre's owner at the time (null if none).
 * Dispatched after the transaction commits.
 */
final class BookingChanged implements ShouldDispatchAfterCommit
{
    /** Changes after which the booking is over (and its conversation read-only). */
    public const ENDINGS = ['declined', 'withdrawn', 'cancelled', 'closed', 'lapsed'];

    public function __construct(
        public readonly string $bookingId,
        public readonly string $centreId,
        public readonly string $leaderId,
        public readonly ?string $managerId,
        public readonly string $change,
        public readonly string $by,
        public readonly ?string $note = null,
    ) {}
}
