<?php

namespace Modules\Reviews\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Reviews\Contracts\LeaderFlags;

final class EloquentLeaderFlags implements LeaderFlags
{
    public function flaggedOrganiserIds(): array
    {
        return $this->flagged()->distinct()->orderBy('organiser_id')->pluck('organiser_id')->all();
    }

    public function tripsFlagged(string $organiserId): array
    {
        return $this->flagged()->where('organiser_id', $organiserId)->orderBy('trip_id')->pluck('trip_id')->all();
    }

    private function flagged(): Builder
    {
        return DB::table('organiser_led_answers')->where('led', false)
            ->select('organiser_id', 'trip_id')->groupBy('organiser_id', 'trip_id')
            ->havingRaw('count(distinct user_id) >= ?', [self::NO_ANSWERS]);
    }
}
