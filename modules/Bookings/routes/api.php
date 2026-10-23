<?php

use Illuminate\Support\Facades\Route;
use Modules\Bookings\Http\BookingsController;
use Modules\Bookings\Http\MyStaysController;

$ulid = '[0-9A-Za-z]{26}'; // Laravel stores ULIDs lowercase
Route::middleware('auth:sanctum')->group(function () use ($ulid) {
    Route::get('me/stays', MyStaysController::class);
    Route::post('centres/{id}/bookings', [BookingsController::class, 'store'])->where('id', '[a-z0-9-]{1,64}');
    Route::post('bookings/{id}/accept', [BookingsController::class, 'accept'])->where('id', $ulid);
    Route::post('bookings/{id}/scan', [BookingsController::class, 'scan'])->where('id', $ulid);
    Route::post('bookings/{id}/reports', [BookingsController::class, 'report'])->where('id', $ulid);
    Route::post('bookings/{id}/{action}', [BookingsController::class, 'transition'])
        ->where(['id' => $ulid, 'action' => 'decline|withdraw|cancel']);
});
