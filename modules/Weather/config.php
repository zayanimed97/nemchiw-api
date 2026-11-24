<?php

return [
    // Open-Meteo's free tier (not commercial use yet, Mohamed 2026-11-24). Behind PlaceWeather to swap it.
    'endpoint' => env('WEATHER_ENDPOINT', 'https://api.open-meteo.com/v1/forecast'),
    // One fetch per place at most this often, like the app.
    'cache_hours' => 3,
    'forecast_days' => 16,
];
