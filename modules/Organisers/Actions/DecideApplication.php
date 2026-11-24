<?php

namespace Modules\Organisers\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Billing\Contracts\CreditGrants;
use Modules\Organisers\Models\Organiser;
use Modules\Organisers\Models\OrganiserApplication;
use Modules\Organisers\Support\ApplicationStatus;
use Modules\Shared\Events\ApplicationDecided;

/** The admin's decisions (Filament, Task 9). */
final class DecideApplication
{
    public function __construct(private readonly CreditGrants $grants) {}

    /** With the trial: 10 credits that never expire, once per person ever (the team checks for duplicate papers). */
    public function approve(OrganiserApplication $application, bool $withTrial = false, string $adminId = 'admin'): void
    {
        DB::transaction(function () use ($application, $withTrial, $adminId) {
            $application->forceFill(['status' => ApplicationStatus::APPROVED, 'decided_at' => now(), 'rejection_reason' => null])->save();
            $organiser = Organiser::query()->lockForUpdate()->firstOrCreate(['user_id' => $application->user_id]);
            $organiser->forceFill(['certified_at' => now(), 'public_phone' => $application->public_phone])->save();
            $trial = $withTrial && $organiser->trial_granted_at === null;
            if ($trial) {
                $this->grants->trial($application->user_id, $adminId);
                $organiser->forceFill(['trial_granted_at' => now()])->save();
            }
            event(new ApplicationDecided($application->user_id, 'approved', $trial));
        });
    }

    public function trialGiven(string $userId): bool
    {
        return Organiser::query()->whereKey($userId)->whereNotNull('trial_granted_at')->exists();
    }

    public function reject(OrganiserApplication $application, string $reason): void
    {
        $application->forceFill(['status' => ApplicationStatus::REJECTED, 'decided_at' => now(), 'rejection_reason' => $reason])->save();
        event(new ApplicationDecided($application->user_id, 'rejected'));
    }

    public function revoke(OrganiserApplication $application, string $reason): void
    {
        DB::transaction(function () use ($application, $reason) {
            $application->forceFill(['status' => ApplicationStatus::REVOKED, 'decided_at' => now(), 'rejection_reason' => $reason])->save();
            Organiser::query()->whereKey($application->user_id)->update(['certified_at' => null]);
            event(new ApplicationDecided($application->user_id, 'revoked'));
        });
    }
}
