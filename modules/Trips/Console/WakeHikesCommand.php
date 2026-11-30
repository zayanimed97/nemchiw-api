<?php

namespace Modules\Trips\Console;

use Illuminate\Console\Command;
use Modules\Shared\Events\HikeWindowOpening;
use Modules\Trips\Models\Trip;
use Modules\Trips\Models\TripHike;
use Modules\Trips\Models\TripRequestMember;
use Modules\Trips\Support\RequestStatus;
use Modules\Trips\Support\TripStatus;

/**
 * Every 5 minutes: a hike whose window has opened (it starts within the hour) wakes its phones
 * once, so each hiker's path starts even if nobody opens Nemchiw that morning (day 2 of a camping
 * weekend). Sent earlier, the phone would find no open window and record nothing (review C1).
 */
final class WakeHikesCommand extends Command
{
    public const AHEAD_MINUTES = 60;

    protected $signature = 'hikes:wake';

    protected $description = 'Wake the phones of a hike about to start';

    public function handle(): int
    {
        TripHike::query()->whereNull('woken_at')
            ->where('starts_at', '>', now()->format('Y-m-d H:i:s.v'))
            ->where('starts_at', '<=', now()->addMinutes(self::AHEAD_MINUTES)->format('Y-m-d H:i:s.v'))
            ->whereIn('trip_id', Trip::query()->where('status', TripStatus::PUBLISHED)->select('id'))
            ->get()
            ->each(function (TripHike $hike) {
                $trip = Trip::query()->findOrFail($hike->trip_id);
                $scanned = TripRequestMember::query()->whereNotNull('scanned_at')
                    ->whereIn('request_id', $trip->requests()->where('status', RequestStatus::JOINED)->select('id'))
                    ->pluck('user_id')->map(fn ($id) => (string) $id)->all();
                $hike->forceFill(['woken_at' => now()])->save();
                event(new HikeWindowOpening($trip->id, array_values(array_unique([$trip->organiser_id, ...$scanned]))));
            });

        return self::SUCCESS;
    }
}
