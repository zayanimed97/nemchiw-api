<?php

use Illuminate\Support\Facades\Route;
use Modules\Reviews\Http\MyReviewController;
use Modules\Reviews\Http\ReviewPhotoController;
use Modules\Shared\Http\LimitBodySize;

$ulid = '[0-9A-Za-z]{26}'; // Laravel stores ULIDs lowercase

Route::middleware('auth:sanctum')->group(function () use ($ulid) {
    Route::post('trips/{id}/review', [MyReviewController::class, 'store'])->where('id', $ulid);
    Route::get('trips/{id}/review', [MyReviewController::class, 'show'])->where('id', $ulid);
    Route::post('reviews/photos', [ReviewPhotoController::class, 'store'])
        ->withoutMiddleware(LimitBodySize::class)
        ->middleware([LimitBodySize::class.':'.config('media.max_body_bytes'), 'throttle:photo-uploads']);
    Route::get('reviews/photos/{hash}/{size}', [ReviewPhotoController::class, 'show'])
        ->where(['hash' => '[0-9a-f]{32}', 'size' => '480|1280']);
});
