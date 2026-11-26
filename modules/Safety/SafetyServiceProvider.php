<?php

namespace Modules\Safety;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use InvalidArgumentException;
use Modules\Identity\Events\AccountDeleting;
use Modules\Safety\Actions\CloseEndedNetworks;
use Modules\Safety\Actions\SendMilestones;
use Modules\Safety\Actions\SendNudges;
use Modules\Safety\Channels\LogSafetyMessenger;
use Modules\Safety\Channels\WhatsAppSafetyMessenger;
use Modules\Safety\Console\InboundCommand;
use Modules\Safety\Console\MilestonesCommand;
use Modules\Safety\Console\OutingKeysCommand;
use Modules\Safety\Contracts\SafetyMessenger;
use Modules\Safety\Listeners\JoinOnScan;
use Modules\Safety\Listeners\LinkOnContactChange;
use Modules\Shared\Events\BookingChanged;
use Modules\Shared\Events\EmergencyContactChanged;
use Modules\Shared\Events\RequestChanged;
use Modules\Shared\Events\TripContactChanged;
use Modules\Shared\Events\UserBanned;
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
            $this->commands([InboundCommand::class, MilestonesCommand::class, OutingKeysCommand::class]);
        }
        Event::listen([RequestChanged::class, BookingChanged::class], JoinOnScan::class);
        Event::listen(EmergencyContactChanged::class, LinkOnContactChange::class);
        Event::listen(TripContactChanged::class, [JoinOnScan::class, 'tripContact']);
        Event::listen([UserBanned::class, AccountDeleting::class], [JoinOnScan::class, 'leave']);

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->call(fn () => app(SendMilestones::class)(now()->toImmutable()))->everyFiveMinutes()->name('safety:milestones')->withoutOverlapping(10);
            $schedule->call(fn () => app(CloseEndedNetworks::class)())->everyFifteenMinutes()->name('safety:close')->withoutOverlapping(10);
            $schedule->call(fn () => app(SendNudges::class)())->everyFifteenMinutes()->name('safety:nudge')->withoutOverlapping(10);
        });
    }
}
