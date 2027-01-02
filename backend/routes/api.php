<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CourseController;
use App\Http\Controllers\ImageController;
use App\Http\Controllers\VideoController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\StudyGroupController;

// Public
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');

Route::apiResource('courses', CourseController::class)->only(['index', 'show']);
Route::apiResource('videos', VideoController::class)->only(['index', 'show']);
Route::get('/settings', [SettingController::class, 'index']);
Route::get('/images/{image}', [ImageController::class, 'show'])->whereUuid('image');
Route::get('/groups', [StudyGroupController::class, 'index']);
// The prefix keeps this limit separate from the login one.
Route::post('/bookings', [BookingController::class, 'store'])->middleware('throttle:10,1,booking');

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
    Route::apiResource('groups', StudyGroupController::class)->only(['store', 'update', 'destroy']);
    Route::apiResource('bookings', BookingController::class)->only(['index', 'update', 'destroy']);
    Route::post('/settings', [SettingController::class, 'store']);
    Route::post('/images', [ImageController::class, 'store']);
});
