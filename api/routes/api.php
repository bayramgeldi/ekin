<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CareController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\FirebaseLoginController;
use App\Http\Controllers\GardenController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\PlantController;
use App\Http\Controllers\SpaceController;
use App\Http\Controllers\SuggestionController;
use Illuminate\Support\Facades\Route;

// Public: sign-in, account recovery and the anonymous onboarding preview.
Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:6,1,auth');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:6,1,auth');
Route::post('/auth/firebase', [FirebaseLoginController::class, 'login'])->middleware('throttle:6,1,firebase');
Route::post('/password/forgot', [PasswordResetController::class, 'request'])->middleware('throttle:3,1,password-forgot');
Route::post('/password/reset', [PasswordResetController::class, 'reset'])->middleware('throttle:6,1,password-reset');
Route::post('/plant-suggestions/preview', [SuggestionController::class, 'preview'])->middleware('throttle:plant-suggestions-preview');

// Signed in.
Route::middleware(['token', 'throttle:120,1,api'])->group(function () {
    Route::post('/auth/firebase/link', [FirebaseLoginController::class, 'link'])->middleware('throttle:6,1,firebase-link');

    // Account
    Route::post('/logout', [AccountController::class, 'logout']);
    Route::post('/logout-everywhere', [AccountController::class, 'logoutEverywhere']);
    Route::patch('/me', [AccountController::class, 'update']);
    Route::get('/account/export', [AccountController::class, 'export']);
    Route::delete('/account', [AccountController::class, 'destroy'])->middleware('throttle:5,1,account-delete');

    // Garden
    Route::get('/catalogue', [GardenController::class, 'catalogue']);
    Route::get('/garden', [GardenController::class, 'show']);
    Route::post('/spaces', [SpaceController::class, 'store']);
    Route::patch('/spaces/{id}', [SpaceController::class, 'update']);
    Route::delete('/spaces/{id}', [SpaceController::class, 'destroy']);
    Route::post('/plants', [PlantController::class, 'store']);
    Route::patch('/plants/{id}', [PlantController::class, 'update']);
    Route::delete('/plants/{id}', [PlantController::class, 'destroy']);

    // Care, upcoming events and reminders
    Route::get('/plants/{id}/advice', [CareController::class, 'advice']);
    Route::post('/tasks/{id}/complete', [CareController::class, 'complete']);
    Route::get('/events', [EventController::class, 'index']);
    Route::get('/plants/{id}/events', [EventController::class, 'show']);
    Route::post('/plants/{id}/events/advice', [EventController::class, 'advice'])->middleware('throttle:6,1,events-ai');
    Route::post('/plants/{id}/events/{eventId}/done', [EventController::class, 'done']);
    Route::post('/plants/{id}/events/{eventId}/snooze', [EventController::class, 'snooze']);

    // AI-assisted
    Route::post('/plant-suggestions', [SuggestionController::class, 'store'])->middleware('throttle:plant-suggestions');
    Route::post('/helper', [CareController::class, 'helper'])->middleware('throttle:10,1,helper');
});
