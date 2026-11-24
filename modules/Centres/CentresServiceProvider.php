<?php

namespace Modules\Centres;

use Illuminate\Support\Facades\Event;
use Modules\Centres\Contracts\CentreListing;
use Modules\Centres\Contracts\CentreManagers;
use Modules\Centres\Contracts\HeldPlaces;
use Modules\Centres\Models\Centre;
use Modules\Centres\Services\EloquentCentreListing;
use Modules\Centres\Services\EloquentCentreManagers;
use Modules\Centres\Services\NoHeldPlaces;
use Modules\Media\Events\PlacePhotosChanged;
use Modules\Shared\Events\CentreSubscriptionChanged;
use Modules\Shared\Places\PlaceKind;
use Modules\Shared\Providers\ModuleServiceProvider;

class CentresServiceProvider extends ModuleServiceProvider
{
    protected function module(): string
    {
        return 'Centres';
    }

    public function register(): void
    {
        parent::register();
        $this->app->singleton(CentreManagers::class, EloquentCentreManagers::class);
        $this->app->singleton(CentreListing::class, EloquentCentreListing::class);
        // Bookings rebinds this once it exists.
        $this->app->bindIf(HeldPlaces::class, NoHeldPlaces::class);
    }

    public function boot(): void
    {
        parent::boot();

        Event::listen(function (PlacePhotosChanged $event) {
            if ($event->kind === PlaceKind::CENTRE) {
                Centre::withTrashed()->find($event->placeId)?->touch();
            }
        });
        // Bookable follows the subscription: the feed resends a touched centre.
        Event::listen(fn (CentreSubscriptionChanged $event) => Centre::withTrashed()->find($event->centreId)?->touch());
    }
}
