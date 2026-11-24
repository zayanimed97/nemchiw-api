<?php

use Illuminate\Support\Facades\Route;
use Modules\Billing\Http\CreditsController;
use Modules\Shared\Http\LimitBodySize;

Route::middleware('auth:sanctum')->prefix('me/credits')->group(function () {
    Route::get('/', [CreditsController::class, 'show']);
    Route::post('purchases', [CreditsController::class, 'buy'])
        ->withoutMiddleware(LimitBodySize::class)
        ->middleware([LimitBodySize::class.':'.config('billing.receipt_max_bytes'), 'throttle:photo-uploads']);
});
