<?php

namespace Modules\Parties\Contracts;

/** What Trips asks Parties when a party asks to join a trip. */
interface PartyRoster
{
    /**
     * Who goes with the leader (the leader plus the `in` members) and who stops the party from asking.
     * Trips refuses with `party_not_ready` when `blockers` is not empty.
     *
     * @return array{memberIds: list<string>, blockers: list<array{memberId: ?string, userId: ?string, name: ?string, reason: string, missing: list<string>}>}
     */
    public function forAsk(string $partyId, string $leaderId, string $tripId): array;

    /**
     * The party asked: it becomes `asking` with this request. Call in the transaction that
     * created the request, while `forAsk`'s party lock is still held.
     */
    public function markAsking(string $partyId, string $requestId): void;

    /**
     * The members a leader books a centre stay for. Refuses someone who isn't the leader and a
     * party that is already asking for or on a trip. No readiness check: only the booker must be ready.
     *
     * @return array{memberIds: list<string>}
     */
    public function forStay(string $partyId, string $leaderId): array;

    /** The `in` members of the party this person leads (not over), for an outing push. Empty when none. */
    public function inMembersLedBy(string $leaderId): array;
}
