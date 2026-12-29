<?php

use App\Modules\Blacklist\BlacklistApiController;
use Illuminate\Support\Facades\Route;

// API Lintas Web (RentSpace <-> Rentalin) untuk Feed & Blacklist
Route::middleware('blacklist.api')->group(function () {
    foreach (['/feed', '/blacklist'] as $prefix) {
        Route::match(['get', 'options'], $prefix, [BlacklistApiController::class, 'index']);
        Route::post($prefix, [BlacklistApiController::class, 'store']);
        Route::get("{$prefix}/{post}", [BlacklistApiController::class, 'show']);
        Route::delete("{$prefix}/{post}", [BlacklistApiController::class, 'destroy']);
        Route::match(['post', 'options'], "{$prefix}/{post}/comments", [BlacklistApiController::class, 'storeComment']);
    }
});
