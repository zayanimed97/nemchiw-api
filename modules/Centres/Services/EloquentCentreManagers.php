<?php

namespace Modules\Centres\Services;

use Modules\Centres\Contracts\CentreManagers;
use Modules\Centres\Models\CentreMember;

final class EloquentCentreManagers implements CentreManagers
{
    public function ownerOf(string $centreId): ?string
    {
        return CentreMember::query()->where('centre_id', $centreId)->where('role', CentreMember::OWNER)->value('user_id');
    }

    public function centreOf(string $userId): ?string
    {
        return CentreMember::query()->where('user_id', $userId)->value('centre_id');
    }

    public function isManager(string $userId): bool
    {
        return CentreMember::query()->where('user_id', $userId)->exists();
    }
}
