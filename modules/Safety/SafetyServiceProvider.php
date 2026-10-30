<?php

namespace Modules\Safety;

use Illuminate\Support\Facades\Event;
use InvalidArgumentException;
use Modules\Safety\Channels\LogSafetyMessenger;
use Modules\Safety\Channels\WhatsAppSafetyMessenger;
use Modules\Safety\Console\InboundCommand;
use Modules\Safety\Contracts\SafetyMessenger;
use Modules\Safety\Listeners\JoinOnScan;
use Modules\Safety\Listeners\LinkOnContactChange;
use Modules\Shared\Events\BookingChanged;
use Modules\Shared\Events\EmergencyContactChanged;
use Modules\Shared\Events\RequestChanged;
use Modules\Shared\Providers\ModuleServiceProvider;
use RuntimeException;

class SafetyServiceProvider extends ModuleServiceProvider
{
    protected function module(): string
    {
        return 'Safety';
    }

    public function register(): void
    {
        parent::register();
        $this->app->bind(SafetyMessenger::class, fn () => match (config('safety.channel')) {
            'whatsapp' => new WhatsAppSafetyMessenger((array) config('otp.whatsapp'), (array) config('safety.templates')),
            // Fail when resolved, like OTP: a misconfigured production send must be visible.
            'log' => $this->app->isProduction()
                ? throw new RuntimeException('SAFETY_CHANNEL=log is not allowed in production')
                : new LogSafetyMessenger,
            default => throw new InvalidArgumentException('Unknown SAFETY_CHANNEL: '.config('safety.channel')),
        });
    }

    public function boot(): void
    {
        parent::boot();
        $this->loadTranslationsFrom($this->modulePath('lang'), 'safety');
        if ($this->app->runningInConsole()) {
            $this->commands([InboundCommand::class]);
        }
        Event::listen([RequestChanged::class, BookingChanged::class], JoinOnScan::class);
        Event::listen(EmergencyContactChanged::class, LinkOnContactChange::class);
    }
}
