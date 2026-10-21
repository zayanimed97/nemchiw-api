<?php

use Illuminate\Support\Facades\Route;
use Modules\Billing\Http\BillingController;
use Modules\Billing\Http\PaymentsController;
use Modules\Shared\Http\LimitBodySize;

Route::middleware('auth:sanctum')->prefix('me/billing')->group(function () {
    Route::get('/', [BillingController::class, 'show']);
    Route::get('invoices/{id}', [BillingController::class, 'invoice'])->where('id', '[0-9A-Za-z]{26}');
    Route::post('payments', [PaymentsController::class, 'store'])
        ->withoutMiddleware(LimitBodySize::class)
        ->middleware([LimitBodySize::class.':'.config('billing.receipt_max_bytes'), 'throttle:photo-uploads']);
});
