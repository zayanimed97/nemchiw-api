<?php

use Illuminate\Support\Facades\Route;
use Modules\Reports\Http\NoticesController;
use Modules\Reports\Http\ReportsController;

$ulid = '[0-9A-Za-z]{26}'; // Laravel stores ULIDs lowercase

Route::middleware('auth:sanctum')->group(function () use ($ulid) {
    Route::post('reports', [ReportsController::class, 'store'])->middleware('throttle:30,60');
    Route::get('me/reports', [ReportsController::class, 'mine']);
    Route::get('me/notices', [NoticesController::class, 'index']);
    Route::post('me/notices/{id}/ack', [NoticesController::class, 'acknowledge'])->where('id', $ulid);
});
