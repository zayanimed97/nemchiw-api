<?php

use Illuminate\Support\Facades\Route;
use Modules\Care\Http\FacilitiesController;

Route::get('facilities', FacilitiesController::class)->middleware('cache.headers:public;max_age=300;etag');
