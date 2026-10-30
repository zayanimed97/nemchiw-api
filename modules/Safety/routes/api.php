<?php

use Illuminate\Support\Facades\Route;
use Modules\Safety\Http\NetworksController;

Route::middleware('auth:sanctum')->group(function () {
    Route::get('safety/networks', [NetworksController::class, 'index']);
});
