<?php

namespace Modules\Bookings;

use Illuminate\Console\Scheduling\Schedule;
use Modules\Bookings\Actions\Tick;
use Modules\Bookings\Services\EloquentHeldPlaces;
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
    }

    public function boot(): void
    {
        parent::boot();
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->call(fn () => app(Tick::class)())->everyFifteenMinutes()->name('bookings:tick')->withoutOverlapping(10);
        });
    }
}
