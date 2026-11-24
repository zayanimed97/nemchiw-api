<?php

namespace Modules\Weather;

use Modules\Shared\Providers\ModuleServiceProvider;
use Modules\Weather\Contracts\PlaceWeather;
use Modules\Weather\Services\OpenMeteoForecasts;

class WeatherServiceProvider extends ModuleServiceProvider
{
    protected function module(): string
    {
        return 'Weather';
    }

    public function register(): void
    {
        parent::register();
        $this->app->singleton(PlaceWeather::class, OpenMeteoForecasts::class);
    }
}
