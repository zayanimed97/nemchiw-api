<?php

namespace Modules\Billing;

use Illuminate\Support\Facades\Event;
use Modules\Billing\Listeners\WriteLines;
use Modules\Shared\Events\RequestChanged;
use Modules\Shared\Providers\ModuleServiceProvider;

class BillingServiceProvider extends ModuleServiceProvider
{
    protected function module(): string
    {
        return 'Billing';
    }

    public function boot(): void
    {
        parent::boot();
        Event::listen(RequestChanged::class, WriteLines::class);
    }
}
