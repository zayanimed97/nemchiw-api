<?php

namespace Modules\Organisers\Contracts;

/** Certification and the reputation counters other modules (Trips) read and move. */
interface OrganiserRecords
{
    public const COUNTERS = ['trips_run', 'campers_joined', 'cancelled_trips', 'cancelled_campers'];

    public function isCertified(string $userId): bool;

    /** The organiser who sent this one (their application's referral code), if any. */
    public function referrerOf(string $userId): ?string;

    /** The referrer, once: marks the referral paid under a lock (null when none, or already claimed). */
    public function claimReferral(string $userId): ?string;

    /** Certified, or an application drafted, submitted or approved: such a person can't run a centre. */
    public function hasOrganiserAccount(string $userId): bool;

    /**
     * @param  list<string>  $userIds
     * @return array<string, array{certified: bool, record: array{tripsRun: int, campersJoined: int, cancelledTrips: int, cancelledCampers: int}>>
     */
    public function cards(array $userIds): array;

    public function publicPhone(string $userId): ?string;

    public function bump(string $userId, string $counter, int $by = 1): void;
}
