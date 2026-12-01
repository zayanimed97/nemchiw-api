<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use Modules\Weather\Contracts\PlaceWeather;
use Modules\Weather\Contracts\WeatherUnavailable;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['parties.contact_key' => 'test-key']);
        // Nothing leaves the suite: a test that needs an outside service fakes it (meeting-point links, routes).
        Http::preventStrayRequests();
        // No forecast unless a test asks for one: nothing reaches Open-Meteo from the suite.
        $this->app->instance(PlaceWeather::class, new class implements PlaceWeather
        {
            public function days(string $placeKind, float $latitude, float $longitude, array $dates): array
            {
                throw new WeatherUnavailable('No forecast in tests');
            }
        });
    }

    /**
     * A request with a bearer token authenticates afresh, as a real one does. Without
     * this the sanctum guard keeps a test's first user for every later request.
     * actingAs() requests (no token) keep their user.
     */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        if (isset($this->defaultHeaders['Authorization'])) {
            $this->app['auth']->forgetGuards();
        }

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }
}
