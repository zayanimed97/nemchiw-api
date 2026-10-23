<?php

namespace Modules\Bookings;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Modules\Bookings\Actions\Tick;
use Modules\Bookings\Listeners\CloseOnBan;
use Modules\Bookings\Listeners\FollowManager;
use Modules\Shared\Events\CentreManagerChanged;
use Modules\Shared\Events\UserBanned;
use Modules\Bookings\Contracts\Stays;
use Modules\Bookings\Services\EloquentHeldPlaces;
use Modules\Bookings\Services\EloquentStays;
use Modules\Bookings\Services\StayCampCounts;
use Modules\Identity\Contracts\CampCounts;
use Modules\Centres\Contracts\HeldPlaces;
use Modules\Shared\Providers\ModuleServiceProvider;

class BookingsServiceProvider extends ModuleServiceProvider
{
    protected function module(): string
    {
        return 'Bookings';
    }

    public function register(): void
    {
        parent::register();
        $this->app->singleton(HeldPlaces::class, EloquentHeldPlaces::class);
        $this->app->singleton(Stays::class, EloquentStays::class);
        // Stays add to the trips' count: one record, one number.
        $this->app->extend(CampCounts::class, fn (CampCounts $trips) => new StayCampCounts($trips, app(Stays::class)));
    }

    public function boot(): void
    {
        parent::boot();
        Event::listen(CentreManagerChanged::class, FollowManager::class);
        Event::listen(UserBanned::class, CloseOnBan::class);
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->call(fn () => app(Tick::class)())->everyFifteenMinutes()->name('bookings:tick')->withoutOverlapping(10);
        });
    }
}
