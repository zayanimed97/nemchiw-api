<?php

use Illuminate\Support\Facades\Route;
use Modules\Reviews\Http\LeadingController;
use Modules\Reviews\Http\MyReviewController;
use Modules\Reviews\Http\PublicReviewsController;
use Modules\Reviews\Http\ReviewPhotoController;
use Modules\Shared\Http\LimitBodySize;

$ulid = '[0-9A-Za-z]{26}'; // Laravel stores ULIDs lowercase

Route::get('organisers/{id}/reviews', [PublicReviewsController::class, 'organiser'])->where('id', $ulid);
Route::get('series/{id}/reviews', [PublicReviewsController::class, 'series'])->where('id', $ulid);
Route::get('places/{kind}/{id}/reviews', [PublicReviewsController::class, 'place'])->where('id', '[a-z0-9-]{1,64}');
Route::get('places/{kind}/{id}/photos', [PublicReviewsController::class, 'photos'])->where('id', '[a-z0-9-]{1,64}');

Route::middleware('auth:sanctum')->group(function () use ($ulid) {
    Route::post('trips/{id}/review', [MyReviewController::class, 'store'])->where('id', $ulid);
    Route::post('trips/{id}/leading', LeadingController::class)->where('id', $ulid);
    Route::get('trips/{id}/review', [MyReviewController::class, 'show'])->where('id', $ulid);
    Route::post('bookings/{id}/review', [MyReviewController::class, 'storeStay'])->where('id', $ulid);
    Route::get('bookings/{id}/review', [MyReviewController::class, 'showStay'])->where('id', $ulid);
    Route::post('reviews/photos', [ReviewPhotoController::class, 'store'])
        ->withoutMiddleware(LimitBodySize::class)
        ->middleware([LimitBodySize::class.':'.config('media.max_body_bytes'), 'throttle:photo-uploads']);
    Route::get('reviews/photos/{hash}/{size}', [ReviewPhotoController::class, 'show'])
        ->where(['hash' => '[0-9a-f]{32}', 'size' => '480|1280']);
});
