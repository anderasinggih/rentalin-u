<?php

use App\Modules\Blacklist\BlacklistApiController;
use Illuminate\Support\Facades\Route;

// API Lintas Web (RentSpace <-> Rentalin) untuk Blacklist
Route::middleware('blacklist.api')->group(function () {
    Route::match(['get', 'options'], '/blacklist', [BlacklistApiController::class, 'index']);
    Route::post('/blacklist', [BlacklistApiController::class, 'store']);
    Route::get('/blacklist/{post}', [BlacklistApiController::class, 'show']);
    Route::delete('/blacklist/{post}', [BlacklistApiController::class, 'destroy']);
    Route::match(['post', 'options'], '/blacklist/{post}/comments', [BlacklistApiController::class, 'storeComment']);
});
