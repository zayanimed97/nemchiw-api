<?php

namespace Modules\Centres\Contracts;

/** Who runs which centre. */
interface CentreManagers
{
    public function ownerOf(string $centreId): ?string;

    public function centreOf(string $userId): ?string;

    public function isManager(string $userId): bool;
}
