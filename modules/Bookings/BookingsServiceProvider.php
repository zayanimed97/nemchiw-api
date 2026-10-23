<?php

namespace Modules\Bookings;

use Modules\Shared\Providers\ModuleServiceProvider;

class BookingsServiceProvider extends ModuleServiceProvider
{
    protected function module(): string
    {
        return 'Bookings';
    }
}
