<?php

namespace Modules\Billing;

use Illuminate\Console\Scheduling\Schedule;
use Modules\Billing\Actions\Tick;
use Modules\Billing\Contracts\CentreSubscriptions;
use Modules\Billing\Contracts\CreditGrants;
use Modules\Billing\Contracts\TripCredits;
use Modules\Billing\Services\CreditLedger;
use Modules\Billing\Services\EloquentCentreSubscriptions;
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
        $this->app->singleton(CreditLedger::class);
        $this->app->alias(CreditLedger::class, TripCredits::class);
        $this->app->alias(CreditLedger::class, CreditGrants::class);
        $this->app->singleton(EloquentCentreSubscriptions::class);
        $this->app->alias(EloquentCentreSubscriptions::class, CentreSubscriptions::class);
    }

    public function boot(): void
    {
        parent::boot();

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->call(fn () => app(Tick::class)())->hourly()->name('billing:tick')->withoutOverlapping(10);
        });
    }
}
