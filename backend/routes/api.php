<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CourseController;
use App\Http\Controllers\VideoController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\SettingController;

// Public
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');

Route::apiResource('courses', CourseController::class)->only(['index', 'show']);
Route::apiResource('videos', VideoController::class)->only(['index', 'show']);
Route::get('/settings', [SettingController::class, 'index']);

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/user', function (Request $request) {
        return $request->user();
    });
    Route::post('/logout', [AuthController::class, 'logout']);
});

// Admin only
Route::middleware(['auth:sanctum', 'admin'])->group(function () {
    Route::apiResource('courses', CourseController::class)->except(['index', 'show']);
    Route::apiResource('videos', VideoController::class)->except(['index', 'show']);
    Route::apiResource('bookings', BookingController::class);
    Route::post('/settings', [SettingController::class, 'store']);
});
