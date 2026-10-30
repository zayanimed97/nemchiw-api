<?php

use Illuminate\Support\Facades\Route;
use Modules\Safety\Http\NetworksController;
use Modules\Safety\Http\SettingsController;

Route::middleware('auth:sanctum')->group(function () {
    Route::get('safety/networks', [NetworksController::class, 'index']);
    Route::get('safety/settings', [SettingsController::class, 'show']);
    Route::patch('safety/settings', [SettingsController::class, 'update']);
});
