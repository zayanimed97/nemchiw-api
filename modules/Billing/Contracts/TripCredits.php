<?php

namespace Modules\Billing\Contracts;

use Carbon\CarbonImmutable;

/** What Trips needs from credits: the cost of a trip, and spending and giving back for it. */
interface TripCredits
{
    /** @return array{credits: int, days: list<array{date: string, weekend: bool, holiday: ?string, credits: int}>} */
    public function quote(CarbonImmutable $startsAt, CarbonImmutable $endsAt): array;

    public function balance(string $organiserId): int;

    /** Throws ApiException(NotEnoughCredits) with details needed and balance, writing nothing. */
    public function spend(string $organiserId, string $tripId, int $credits, string $note): void;

    /** Brings what the trip has spent to `$newCredits`; returns new minus old (positive = spent more). */
    public function settle(string $organiserId, string $tripId, int $newCredits, string $note): int;

    /** Gives back everything the trip still holds; returns the credits given back. */
    public function refund(string $organiserId, string $tripId, string $reason): int;

    public function spentOn(string $tripId): int;
}
