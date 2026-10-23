<?php

namespace Modules\Bookings\Contracts;

/** How other modules read stays: the shared camper record, the centre's bookings and record. */
interface Stays
{
    /**
     * Stays joined (scanned), and withdrawals by stage. A withdrawal after the centre changed
     * the booking doesn't count.
     *
     * @return array{staysJoined: int, withdrawals: array{pending: int, accepted: int, joined: int}}
     */
    public function historyOf(string $userId): array;

    /** Finished stays this person scanned into (check-out passed). */
    public function campsOf(string $userId): int;

    /** The centre's open bookings and those ended in the last 14 days, as the manager sees them. @return list<array<string, mixed>> */
    public function hostedFor(string $centreId): array;

    /** @return array{staysHosted: int, campersHosted: int, cancelled: int} */
    public function recordFor(string $centreId): array;
}
