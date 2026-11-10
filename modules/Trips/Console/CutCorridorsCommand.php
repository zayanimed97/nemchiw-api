<?php

namespace Modules\Trips\Console;

use Illuminate\Console\Command;
use Modules\Trips\Actions\CutCorridor;
use Modules\Trips\Models\TripRoute;

final class CutCorridorsCommand extends Command
{
    protected $signature = 'routes:corridors';

    protected $description = 'Cut the offline map around live routes that do not have one yet';

    public function handle(CutCorridor $cut): int
    {
        TripRoute::query()->where('status', TripRoute::LIVE)
            ->where(fn ($q) => $q->whereNull('corridor_for')->orWhereColumn('corridor_for', '!=', 'id'))
            ->lazyById(50)
            ->each(fn (TripRoute $route) => $cut($route));

        return self::SUCCESS;
    }
}
