<?php

namespace Modules\Trips;

use Modules\Trips\Contracts\RoadRoutes;
use Modules\Trips\Services\OpenRouteServiceRoutes;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Modules\Identity\Contracts\CampCounts;
use Modules\Shared\Events\UserBanned;
use Modules\Shared\Places\PlaceModerated;
use Modules\Shared\Providers\ModuleServiceProvider;
use Modules\Trips\Actions\Tick;
use Modules\Trips\Console\CutCorridorsCommand;
use Modules\Trips\Console\WakeHikesCommand;
use Modules\Trips\Contracts\TripRequests;
use Modules\Trips\Listeners\EndTripsOnBan;
use Modules\Trips\Listeners\SettleDraftTrips;
use Modules\Trips\Services\EloquentTripRequests;
use Modules\Trips\Services\TripCampCounts;

class TripsServiceProvider extends ModuleServiceProvider
{
    protected function module(): string
    {
        return 'Trips';
    }

    public function register(): void
    {
        parent::register();
        $this->app->singleton(CampCounts::class, TripCampCounts::class);
        $this->app->singleton(TripRequests::class, EloquentTripRequests::class);
        $this->app->singleton(RoadRoutes::class, OpenRouteServiceRoutes::class);
    }

    public function boot(): void
    {
        parent::boot();
        RateLimiter::for('place-submissions', fn (Request $request) => Limit::perDay(10)->by('user:'.$request->user()?->getAuthIdentifier()));
        Event::listen(PlaceModerated::class, SettleDraftTrips::class);
        Event::listen(UserBanned::class, EndTripsOnBan::class);
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->call(fn () => app(Tick::class)())->hourly()->name('trips:tick')->withoutOverlapping(10);
            $schedule->command('routes:corridors')->everyFiveMinutes()->withoutOverlapping(30);
            $schedule->command('hikes:wake')->everyFiveMinutes()->withoutOverlapping(10);
        });
        if ($this->app->runningInConsole()) {
            $this->commands([CutCorridorsCommand::class, WakeHikesCommand::class]);
        }
    }
}
