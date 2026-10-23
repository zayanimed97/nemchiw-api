<?php

use Illuminate\Support\Facades\Route;
use Modules\Centres\Http\AvailabilityController;
use Modules\Centres\Http\CentresController;
use Modules\Centres\Http\MyCentreController;
use Modules\Shared\Http\LimitBodySize;

Route::get('centres', CentresController::class)->middleware('cache.headers:public;max_age=300;etag');
Route::get('centres/{id}/availability', AvailabilityController::class)->where('id', '[a-z0-9-]{1,64}')->middleware('throttle:60,1');

// POST only for writes: the host's firewall bans IPs that send PATCH or DELETE.
Route::middleware('auth:sanctum')->prefix('me/centre')->controller(MyCentreController::class)->group(function () {
    $ulid = '[0-9A-Za-z]{26}';
    Route::get('/', 'show');
    Route::get('nights', 'nights');
    Route::post('listing', 'listing');
    Route::post('options/{id?}', 'option')->where('id', $ulid);
    Route::post('extras/{id?}', 'extra')->where('id', $ulid);
    Route::post('rules/{id?}', 'rule')->where('id', $ulid);
    Route::post('{what}/{id}/remove', 'remove')->where(['what' => 'options|extras|rules', 'id' => $ulid]);
    Route::post('photos', 'photo')
        ->withoutMiddleware(LimitBodySize::class)
        ->middleware([LimitBodySize::class.':'.config('media.max_body_bytes'), 'throttle:photo-uploads']);
});
