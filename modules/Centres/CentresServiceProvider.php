<?php

namespace Modules\Centres;

use Illuminate\Support\Facades\Event;
use Modules\Centres\Contracts\CentreManagers;
use Modules\Centres\Models\Centre;
use Modules\Centres\Services\EloquentCentreManagers;
use Modules\Media\Events\PlacePhotosChanged;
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
    }

    public function boot(): void
    {
        parent::boot();

        Event::listen(function (PlacePhotosChanged $event) {
            if ($event->kind === PlaceKind::CENTRE) {
                Centre::withTrashed()->find($event->placeId)?->touch();
            }
        });
    }
}
