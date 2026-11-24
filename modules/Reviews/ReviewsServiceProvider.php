<?php

namespace Modules\Reviews;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Modules\Reviews\Actions\SendInvites;
use Modules\Reviews\Contracts\LeaderFlags;
use Modules\Reviews\Contracts\Moderation;
use Modules\Reviews\Contracts\Ratings;
use Modules\Reviews\Listeners\CountWent;
use Modules\Reviews\Listeners\HideOnBan;
use Modules\Reviews\Services\EloquentLeaderFlags;
use Modules\Reviews\Services\EloquentModeration;
use Modules\Reviews\Services\EloquentRatings;
use Modules\Shared\Events\TripFinished;
use Modules\Shared\Events\UserBanned;
use Modules\Shared\Events\UserUnbanned;
use Modules\Shared\Providers\ModuleServiceProvider;

class ReviewsServiceProvider extends ModuleServiceProvider
{
    protected function module(): string
    {
        return 'Reviews';
    }

    public function register(): void
    {
        parent::register();
        $this->app->singleton(Ratings::class, EloquentRatings::class);
        $this->app->singleton(Moderation::class, EloquentModeration::class);
        $this->app->singleton(LeaderFlags::class, EloquentLeaderFlags::class);
    }

    public function boot(): void
    {
        parent::boot();
        Event::listen(TripFinished::class, CountWent::class);
        Event::listen([UserBanned::class, UserUnbanned::class], HideOnBan::class);

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->call(fn () => app(SendInvites::class)())->everyFifteenMinutes()->name('reviews:invite')->withoutOverlapping(10);
        });
    }
}
