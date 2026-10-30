<?php

use Illuminate\Support\Facades\Route;
use Modules\Safety\Http\NetworksController;
use Modules\Safety\Http\SettingsController;
use Modules\Safety\Http\StatusesController;

$ulid = '[0-9A-Za-z]{26}'; // Laravel stores ULIDs lowercase

Route::middleware('auth:sanctum')->group(function () use ($ulid) {
    Route::get('safety/networks', [NetworksController::class, 'index']);
    Route::get('safety/settings', [SettingsController::class, 'show']);
    Route::patch('safety/settings', [SettingsController::class, 'update']);
    Route::post('safety/{id}/statuses', [StatusesController::class, 'store'])->where('id', $ulid)->middleware('throttle:30,1');
    Route::get('safety/{id}/statuses', [StatusesController::class, 'index'])->where('id', $ulid);
});
