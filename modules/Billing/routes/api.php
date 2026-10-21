<?php

use Illuminate\Support\Facades\Route;
use Modules\Billing\Http\PaymentsController;
use Modules\Shared\Http\LimitBodySize;

Route::middleware('auth:sanctum')->prefix('me/billing')->group(function () {
    Route::post('payments', [PaymentsController::class, 'store'])
        ->withoutMiddleware(LimitBodySize::class)
        ->middleware([LimitBodySize::class.':'.config('billing.receipt_max_bytes'), 'throttle:photo-uploads']);
});
