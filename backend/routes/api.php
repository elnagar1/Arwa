<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AttemptController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ChallengeController;
use App\Http\Controllers\ClassroomController;
use App\Http\Controllers\CourseController;
use App\Http\Controllers\ExamController;
use App\Http\Controllers\ImageController;
use App\Http\Controllers\QuestionController;
use App\Http\Controllers\StudentAuthController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\VideoController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\StudyGroupController;

// Public
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');

Route::apiResource('courses', CourseController::class)->only(['index', 'show']);
Route::apiResource('videos', VideoController::class)->only(['index', 'show']);
Route::get('/exams', [ExamController::class, 'index']);
Route::get('/settings', [SettingController::class, 'index']);
Route::get('/images/{image}', [ImageController::class, 'show'])->whereUuid('image');
Route::get('/groups', [StudyGroupController::class, 'index']);
// The prefix keeps this limit separate from the login one.
Route::post('/bookings', [BookingController::class, 'store'])->middleware('throttle:10,1,booking');

// Students. Everything under /student carries the student's token, never the admin's.
Route::prefix('student')->group(function () {
    Route::post('/register', [StudentAuthController::class, 'register'])->middleware('throttle:20,1,register');
    Route::post('/login', [StudentAuthController::class, 'login'])->middleware('throttle:student-login');

    // Signing in is optional
    Route::middleware('valid-token')->group(function () {
        // A whole class can share one address.
        Route::get('/exams', [ExamController::class, 'index']);
        Route::post('/attempts', [AttemptController::class, 'store'])->middleware('throttle:120,1,attempt');
        Route::get('/attempts/{attempt}', [AttemptController::class, 'show'])->whereUuid('attempt');
        Route::put('/attempts/{attempt}', [AttemptController::class, 'update'])->whereUuid('attempt');
        Route::post('/attempts/{attempt}/submit', [AttemptController::class, 'submit'])->whereUuid('attempt');
        Route::post('/progress', [AttemptController::class, 'progress']);
        Route::get('/daily', [ChallengeController::class, 'daily']);
        Route::post('/bookings', [BookingController::class, 'store'])->middleware('throttle:10,1,booking');
    });

    Route::middleware(['auth:sanctum', 'student'])->group(function () {
        Route::put('/me', [StudentAuthController::class, 'update']);
        Route::put('/password', [StudentAuthController::class, 'changePassword'])->middleware('throttle:10,1,password');
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::post('/claim', [StudentAuthController::class, 'claim']);
        Route::put('/lessons/{video}', [StudentAuthController::class, 'completeLesson'])->whereNumber('video');
        Route::delete('/lessons/{video}', [StudentAuthController::class, 'undoLesson'])->whereNumber('video');
        Route::post('/daily', [ChallengeController::class, 'answer']);
        Route::get('/leaderboard', [ChallengeController::class, 'leaderboard']);
    });
});

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/user', function (Request $request) {
        return $request->user();
    });
    Route::post('/logout', [AuthController::class, 'logout']);
});

// Admin only
Route::middleware(['auth:sanctum', 'admin'])->group(function () {
    // Before the resource, which would read "order" as a course id.
    Route::put('/courses/order', [CourseController::class, 'reorder']);
    Route::put('/courses/{course}/videos/order', [CourseController::class, 'reorderVideos']);
    Route::apiResource('courses', CourseController::class)->except(['index', 'show']);
    Route::apiResource('videos', VideoController::class)->except(['index', 'show']);
    Route::apiResource('groups', StudyGroupController::class)->only(['store', 'update', 'destroy']);
    Route::apiResource('bookings', BookingController::class)->only(['index', 'update', 'destroy']);
    Route::post('/questions/import', [QuestionController::class, 'import']);
    Route::apiResource('questions', QuestionController::class)->except('show');
    Route::apiResource('exams', ExamController::class)->only(['store', 'update', 'destroy']);
    Route::get('/students', [StudentController::class, 'index']);
    Route::get('/students/{student}', [StudentController::class, 'show'])->whereNumber('student');
    Route::post('/students/{student}/password', [StudentController::class, 'resetPassword'])->whereNumber('student');
    Route::delete('/students/{student}', [StudentController::class, 'destroy'])->whereNumber('student');
    Route::get('/groups/{group}/attendance', [ClassroomController::class, 'attendance']);
    Route::put('/groups/{group}/attendance', [ClassroomController::class, 'saveAttendance']);
    Route::get('/groups/{group}/homework', [ClassroomController::class, 'homework']);
    Route::post('/groups/{group}/homework', [ClassroomController::class, 'storeHomework']);
    Route::delete('/homework/{homework}', [ClassroomController::class, 'destroyHomework']);
    Route::post('/settings', [SettingController::class, 'store']);
    Route::post('/images', [ImageController::class, 'store']);
});
