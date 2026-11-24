<?php

namespace Modules\Centres\Contracts;

/** A centre's listing as Bookings needs it. */
interface CentreListing
{
    /** A manager, not taken off, at least one option, a subscription that covers today, and a manager who isn't banned. */
    public function bookable(string $centreId): bool;

    /**
     * @return array{centreId: string, name: array<string, string>, ownerId: ?string, phone: string, latitude: float, longitude: float, checkinFrom: ?string, checkoutBy: ?string, entryFeeTnd: int, openMonths: list<int>,
     *     options: array<string, array{id: string, name: array<string, string>, unit: string, capacity: ?int, priceTnd: int}>,
     *     extras: array<string, array{id: string, name: array<string, string>, priceTnd: ?int, per: string, limited: bool}>}|null
     */
    public function listing(string $centreId): ?array;

    /** @return array{options: array<string, int>, extras: array<string, int|null>} */
    public function left(string $centreId, string $checkIn, int $nights): array;
}
