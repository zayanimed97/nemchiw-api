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

    /** Whether a party has an open booking: it can't ask for a trip or another stay meanwhile. */
    public function partyBusy(string $partyId): bool;

    /**
     * What a booking's conversation needs when it opens.
     *
     * @return array{centreName: string, startsAt: string, leaderId: string, memberIds: list<string>, checkOut: string}|null
     */
    public function conversationContext(string $bookingId): ?array;

    /**
     * A scanned stay as billing needs it: who owns the centre now, the accepted total, when.
     *
     * @return array{centreId: string, ownerId: ?string, leaderId: string, totalTnd: int, scannedAt: string}|null
     */
    public function scanned(string $bookingId): ?array;

    /** How an invoice names a stay: the booker, the group, the dates. @return array{title: string, startsAt: string, endsAt: string}|null */
    public function billingLabel(string $bookingId): ?array;
}
