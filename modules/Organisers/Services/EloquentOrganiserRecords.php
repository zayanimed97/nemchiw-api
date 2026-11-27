<?php

namespace Modules\Organisers\Services;

use Illuminate\Support\Facades\DB;
use Modules\Organisers\Contracts\OrganiserRecords;
use Modules\Organisers\Models\Organiser;
use Modules\Organisers\Models\OrganiserApplication;
use Modules\Organisers\Support\ApplicationStatus;
use Modules\Reviews\Contracts\Ratings;

final class EloquentOrganiserRecords implements OrganiserRecords
{
    public function __construct(private readonly Ratings $ratings) {}

    public function isCertified(string $userId): bool
    {
        return Organiser::query()->whereKey($userId)->whereNotNull('certified_at')->exists();
    }

    public function referrerOf(string $userId): ?string
    {
        return OrganiserApplication::query()->where('user_id', $userId)->value('referred_by');
    }

    public function claimReferral(string $userId): ?string
    {
        return DB::transaction(function () use ($userId) {
            $application = OrganiserApplication::query()->where('user_id', $userId)->lockForUpdate()->first();
            if ($application === null || $application->referred_by === null || $application->referral_paid_at !== null) {
                return null;
            }
            $application->forceFill(['referral_paid_at' => now()])->save();

            return $application->referred_by;
        });
    }

    public function hasOrganiserAccount(string $userId): bool
    {
        return $this->isCertified($userId) || OrganiserApplication::query()->where('user_id', $userId)
            ->whereIn('status', [ApplicationStatus::DRAFT, ApplicationStatus::SUBMITTED, ApplicationStatus::APPROVED])->exists();
    }

    public function cards(array $userIds): array
    {
        $rows = Organiser::query()->whereIn('user_id', $userIds)->get()->keyBy('user_id');
        $ratings = $this->ratings->for('organiser', array_values($userIds));
        $cards = [];
        foreach ($userIds as $id) {
            $row = $rows->get($id);
            $cards[$id] = [
                'certified' => $row?->certified_at !== null,
                'record' => [
                    'tripsRun' => (int) ($row->trips_run ?? 0),
                    'campersJoined' => (int) ($row->campers_joined ?? 0),
                    'cancelledTrips' => (int) ($row->cancelled_trips ?? 0),
                    'cancelledCampers' => (int) ($row->cancelled_campers ?? 0),
                    'rating' => array_diff_key($ratings[$id], ['went' => true]),
                ],
            ];
        }

        return $cards;
    }

    public function publicPhone(string $userId): ?string
    {
        return Organiser::query()->whereKey($userId)->value('public_phone');
    }

    public function bump(string $userId, string $counter, int $by = 1): void
    {
        if (! in_array($counter, self::COUNTERS, true)) {
            throw new \InvalidArgumentException("Unknown counter {$counter}");
        }
        Organiser::query()->firstOrCreate(['user_id' => $userId]);
        Organiser::query()->whereKey($userId)->increment($counter, $by);
    }
}
