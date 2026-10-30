<?php

namespace Modules\Safety;

use Illuminate\Support\Facades\Event;
use Modules\Safety\Listeners\JoinOnScan;
use Modules\Safety\Listeners\LinkOnContactChange;
use Modules\Shared\Events\BookingChanged;
use Modules\Shared\Events\EmergencyContactChanged;
use Modules\Shared\Events\RequestChanged;
use Modules\Shared\Providers\ModuleServiceProvider;

class SafetyServiceProvider extends ModuleServiceProvider
{
    protected function module(): string
    {
        return 'Safety';
    }

    public function boot(): void
    {
        parent::boot();
        Event::listen([RequestChanged::class, BookingChanged::class], JoinOnScan::class);
        Event::listen(EmergencyContactChanged::class, LinkOnContactChange::class);
    }
}
