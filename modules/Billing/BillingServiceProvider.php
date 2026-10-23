<?php

namespace Modules\Billing;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Modules\Billing\Actions\Tick;
use Modules\Billing\Contracts\BillingStanding;
use Modules\Billing\Listeners\WriteLines;
use Modules\Billing\Listeners\WriteStayLine;
use Modules\Billing\Services\EloquentStanding;
use Modules\Shared\Events\BookingChanged;
use Modules\Shared\Events\RequestChanged;
use Modules\Shared\Providers\ModuleServiceProvider;

class BillingServiceProvider extends ModuleServiceProvider
{
    protected function module(): string
    {
        return 'Billing';
    }

    public function register(): void
    {
        parent::register();
        $this->app->singleton(BillingStanding::class, EloquentStanding::class);
    }

    public function boot(): void
    {
        parent::boot();
        Event::listen(RequestChanged::class, WriteLines::class);
        Event::listen(BookingChanged::class, WriteStayLine::class);

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->call(fn () => app(Tick::class)())->hourly()->name('billing:tick')->withoutOverlapping(10);
        });
    }
}
