<?php

namespace Modules\Bookings;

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
}
