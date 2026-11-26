<?php

namespace Modules\Centres\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Centres\Models\Centre;
use Modules\Centres\Models\CentreMember;
use Modules\Identity\Contracts\People;
use Modules\Organisers\Contracts\OrganiserRecords;
use Modules\Shared\Errors\ApiErrorCode;
use Modules\Shared\Errors\ApiException;
use Modules\Shared\Events\CentreManagerChanged;

/**
 * The team gives a person a centre to run. Never an organiser, one centre per person, one
 * owner per centre. The admin logs who did it.
 */
final class LinkManager
{
    public function __construct(private readonly OrganiserRecords $organisers, private readonly People $people) {}

    public function link(string $centreId, string $userId): void
    {
        DB::transaction(function () use ($centreId, $userId) {
            $centre = Centre::query()->whereKey($centreId)->lockForUpdate()->firstOrFail();
            // Managers are always checked, like organisers.
            if (! $this->people->tripReadiness($userId)['verifiedPhoto']) {
                throw new ApiException(ApiErrorCode::VerifiedRequired, 'The manager must pass the photo check first');
            }
            if ($this->organisers->hasOrganiserAccount($userId)) {
                throw new ApiException(ApiErrorCode::OrganiserAccount, 'Organisers cannot run a centre');
            }
            if (CentreMember::query()->where('user_id', $userId)->exists()) {
                throw new ApiException(ApiErrorCode::AlreadyManaging, 'This person already runs a centre');
            }
            if (CentreMember::query()->where('centre_id', $centreId)->where('role', CentreMember::OWNER)->exists()) {
                throw new ApiException(ApiErrorCode::CentreHasManager, 'This centre already has a manager');
            }
            CentreMember::query()->create(['centre_id' => $centreId, 'user_id' => $userId, 'role' => CentreMember::OWNER]);
            $centre->touch();
            event(new CentreManagerChanged($centreId, $userId));
        });
    }

    public function unlink(string $centreId): void
    {
        DB::transaction(function () use ($centreId) {
            $centre = Centre::query()->whereKey($centreId)->lockForUpdate()->firstOrFail();
            CentreMember::query()->where('centre_id', $centreId)->delete();
            $centre->touch();
            event(new CentreManagerChanged($centreId, null));
        });
    }
}
