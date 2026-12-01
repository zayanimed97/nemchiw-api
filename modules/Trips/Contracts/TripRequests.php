<?php

namespace Modules\Trips\Contracts;

use Carbon\CarbonImmutable;

/** What other modules (Chat, Push) read about requests and trips. Times are ISO strings. */
interface TripRequests
{
    /**
     * Unknown ids are left out.
     *
     * @param  list<string>  $requestIds
     * @return array<string, array{requestId: string, tripId: string, tripTitle: string, tripKind: string, startsAt: string, endsAt: string, meetupAt: string, tripStatus: string, requestStatus: string, leaderId: string, organiserId: string, memberIds: list<string>, partyId: ?string}>
     */
    public function context(array $requestIds): array;

    /**
     * A car on a trip. `riderRequestIds`: requests with an accepted ride now; `endedByRemoval`: requests whose
     * ride ended when the car was taken down (empty while it stands).
     *
     * @return array{carId: string, tripId: string, driverId: string, requestId: string, seats: int, removed: bool, riderRequestIds: list<string>, endedByRemoval: list<string>}|null
     */
    public function car(string $carId): ?array;

    /** @return array{rideId: string, carId: string, requestId: string, seats: int, status: string}|null */
    public function ride(string $rideId): ?array;

    /** `joined` is the people holding a seat now; free seats = seats - joined.
     *
     * @return array{tripId: string, title: string, kind: string, organiserId: string, startsAt: string, endsAt: string, meetupAt: string, status: string, seats: int, joined: int, womenOnly: bool, verifiedOnly: bool, place: string, placeKind: string, placeId: string, latitude: ?float, longitude: ?float, placeNames: array<string, string>, contact: ?array{name: string, phone: string, locale: string}, cancelReason: ?string, cancelledBy: ?string}|null
     */
    public function trip(string $tripId): ?array;

    /**
     * What a credits line says about its trip, keyed by id (missing ids are left out).
     *
     * @param  list<string>  $tripIds
     * @return array<string, array{id: string, title: string, kind: string, startsAt: string, endsAt: string}>
     */
    public function summaries(array $tripIds): array;

    /**
     * @param  list<string>  $statuses
     * @return list<array{requestId: string, leaderId: string, status: string}>
     */
    public function requestsOfTrip(string $tripId, array $statuses): array;

    /**
     * A request for the trip this person is on that stops them asking again (anything but
     * declined, withdrawn or lapsed: the same rule the ask applies).
     */
    public function blockingRequestFor(string $tripId, string $userId): ?string;

    /**
     * A party member leaves the request, or is removed by `$by` (a user id; the same id means they left).
     * Deletes the member row. Nobody left: the request is withdrawn. Raises `member_left`
     * or `member_removed` with the person's id as the note. Does nothing to a finished request.
     */
    public function removePartyMember(string $requestId, string $userId, string $by): void;

    /** The party's lead moved to another member. Raises `leader_changed`. */
    public function changeLeader(string $requestId, string $leaderId): void;

    /** The party a request was made for, if any. */
    public function partyIdOf(string $requestId): ?string;

    /** The party ended: an open request is withdrawn. Does nothing to a finished one. */
    public function withdrawForParty(string $requestId): void;

    /**
     * Trips both people were scanned on (same request or two requests of one trip), newest start first.
     * `others` = scanned people on the trip besides the two; `otherName` = first name of the lowest-id one.
     *
     * @return list<array{tripId: string, title: string, place: string, startsAt: string, cover: ?string, others: int, otherName: ?string}>
     */
    public function sharedTrips(string $a, string $b): array;

    /**
     * How many trips each of `$otherIds` shared with `$userId` (scanned both), in one query. Every id is a key.
     *
     * @param  list<string>  $otherIds
     * @return array<string, int>
     */
    public function sharedTripCounts(string $userId, array $otherIds): array;

    /**
     * The trip a person may review: it is finished, they were scanned on a joined request of it,
     * and they are not its organiser. Null otherwise.
     *
     * @return array{tripId: string, organiserId: string, placeKind: string, placeId: string, placeName: array<string, string>, endsAt: string}|null
     */
    public function reviewable(string $tripId, string $userId): ?array;

    /**
     * Finished trips whose end is in [from, to), with their scanned members.
     *
     * @return list<array{tripId: string, organiserId: string, organiserName: ?string, placeName: array<string, string>, memberIds: list<string>}>
     */
    public function finishedEndingBetween(CarbonImmutable $from, CarbonImmutable $to): array;

    /** Scanned members of finished trips to this place. */
    public function wentTo(string $kind, string $placeId): int;

    /** The series a trip is a date of (S.3), or null. */
    public function seriesOf(string $tripId): ?string;

    /** Every date of a series. @return list<string> */
    public function tripIdsOfSeries(string $seriesId): array;

    /**
     * A request's scanned members (leader included) with the trip's price, for billing. Null when unknown.
     *
     * @return array{tripId: string, organiserId: string, priceTnd: ?int, members: list<array{userId: string, scannedAt: string}>}|null
     */
    public function scannedMembers(string $requestId): ?array;

    /**
     * What an organiser or a centre sees of a camper: trips and stays joined, withdrawals by stage.
     *
     * @return array{tripsJoined: int, staysJoined: int, withdrawals: array{pending: int, accepted: int, joined: int}}
     */
    public function camperHistory(string $userId): array;
}
