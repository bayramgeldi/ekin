<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AiController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\CareController;
use App\Http\Controllers\DigestController;
use App\Http\Controllers\EmailVerificationController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\FirebaseLoginController;
use App\Http\Controllers\GardenController;
use App\Http\Controllers\HistoryController;
use App\Http\Controllers\JournalController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\PlantController;
use App\Http\Controllers\PlantLookupController;
use App\Http\Controllers\PushTokenController;
use App\Http\Controllers\SharingController;
use App\Http\Controllers\SpaceController;
use App\Http\Controllers\SymptomController;
use App\Http\Controllers\SuggestionController;
use Illuminate\Support\Facades\Route;

// Public: sign-in, account recovery and the anonymous onboarding preview.
Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:6,1,auth');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:6,1,auth');
Route::post('/auth/firebase', [FirebaseLoginController::class, 'login'])->middleware('throttle:6,1,firebase');
Route::post('/password/forgot', [PasswordResetController::class, 'request'])->middleware('throttle:3,1,password-forgot');
Route::post('/password/reset', [PasswordResetController::class, 'reset'])->middleware('throttle:6,1,password-reset');
Route::get('/plant-lookup/species/{key}', [PlantLookupController::class, 'species'])->where('key', '[a-z_]{2,30}')->middleware('throttle:60,1,plant-lookup-species');
Route::get('/plant-icons', [GardenController::class, 'icons'])->middleware('throttle:60,1,plant-icons');
// RevenueCat calls this when a subscription starts, renews, is cancelled or ends. Authenticated by a shared secret, not a person's token.
Route::post('/webhooks/revenuecat', [BillingController::class, 'webhook'])->middleware('throttle:300,1,revenuecat-webhook');
Route::post('/plant-icons', [GardenController::class, 'drawIcon'])->middleware('throttle:30,1,plant-icon-draw');
Route::post('/plant-suggestions/preview', [SuggestionController::class, 'preview'])->middleware('throttle:plant-suggestions-preview');

// Signed in.
Route::middleware(['token', 'ai.block', 'throttle:120,1,api'])->group(function () {
    Route::post('/auth/firebase/link', [FirebaseLoginController::class, 'link'])->middleware('throttle:6,1,firebase-link');

    // Account
    Route::post('/logout', [AccountController::class, 'logout']);
    Route::post('/logout-everywhere', [AccountController::class, 'logoutEverywhere']);
    Route::patch('/me', [AccountController::class, 'update']);
    Route::get('/account/export', [AccountController::class, 'export']);
    Route::delete('/account', [AccountController::class, 'destroy'])->middleware('throttle:5,1,account-delete');
    Route::post('/email/verification', [EmailVerificationController::class, 'send'])->middleware('throttle:3,1,email-verify-send');
    Route::post('/email/verify', [EmailVerificationController::class, 'confirm'])->middleware('throttle:6,1,email-verify');

    // Garden
    Route::get('/catalogue', [GardenController::class, 'catalogue']);
    Route::post('/plant-icons/custom', [GardenController::class, 'drawCustomIcon'])->middleware('throttle:20,1,plant-icon-custom');
    Route::post('/plant-icons/custom/redraw', [GardenController::class, 'redrawCustomIcon'])->middleware('throttle:5,1440,plant-icon-redraw');
    Route::get('/garden', [GardenController::class, 'show']);
    Route::post('/spaces', [SpaceController::class, 'store']);
    Route::patch('/spaces/{id}', [SpaceController::class, 'update']);
    Route::delete('/spaces/{id}', [SpaceController::class, 'destroy']);
    Route::post('/spaces/{id}/restore', [SpaceController::class, 'restore']);
    Route::get('/spaces/{id}/calendar', [SuggestionController::class, 'calendar'])->middleware('throttle:20,1,calendar');
    Route::get('/plant-lookup', [PlantLookupController::class, 'show'])->middleware('throttle:60,1,plant-lookup');
    Route::post('/plants/identify', [AiController::class, 'identify'])->middleware('throttle:5,1,identify');
    Route::post('/plants', [PlantController::class, 'store']);
    Route::patch('/plants/{id}', [PlantController::class, 'update']);
    Route::patch('/plants/{id}/profile', [PlantController::class, 'updateProfile']);
    Route::delete('/plants/{id}', [PlantController::class, 'destroy']);
    Route::post('/plants/{id}/restore', [PlantController::class, 'restore']);
    Route::post('/plants/{id}/archive', [PlantController::class, 'archive']);
    Route::post('/plants/{id}/unarchive', [PlantController::class, 'unarchive']);

    // Care, upcoming events and reminders
    Route::get('/plants/{id}/advice', [CareController::class, 'advice']);
    Route::post('/tasks/{id}/complete', [CareController::class, 'complete']);
    Route::get('/events', [EventController::class, 'index']);
    Route::get('/plants/{id}/events', [EventController::class, 'show']);
    Route::post('/plants/{id}/events/advice', [EventController::class, 'advice'])->middleware('throttle:6,1,events-ai');
    Route::post('/plants/{id}/events/{eventId}/done', [EventController::class, 'done']);
    Route::post('/plants/{id}/events/{eventId}/snooze', [EventController::class, 'snooze']);

    // Sharing a space with another person
    Route::get('/spaces/{id}/members', [SharingController::class, 'members']);
    Route::post('/spaces/{id}/invites', [SharingController::class, 'invite'])->middleware('throttle:10,1,invite');
    Route::delete('/spaces/{id}/invites/{code}', [SharingController::class, 'revoke']);
    Route::delete('/spaces/{id}/members/{userId}', [SharingController::class, 'removeMember']);
    Route::post('/invites/redeem', [SharingController::class, 'redeem'])->middleware('throttle:10,1,redeem');

    // Growth stage, the archive and what past plants teach
    Route::get('/plants/{id}/lifecycle', [HistoryController::class, 'lifecycle']);
    Route::get('/archive', [HistoryController::class, 'archive']);
    Route::get('/history/insights', [HistoryController::class, 'insights']);
    Route::get('/plants/{id}/history', [HistoryController::class, 'show']);
    Route::post('/plants/{id}/history/lessons', [HistoryController::class, 'lessons'])->middleware('throttle:6,1,history-ai');

    // Journal and harvest log
    Route::get('/plants/{id}/journal', [JournalController::class, 'index']);
    Route::post('/plants/{id}/journal', [JournalController::class, 'store']);
    Route::delete('/journal/{id}', [JournalController::class, 'destroy']);

    // Push notifications
    Route::post('/push-tokens', [PushTokenController::class, 'store'])->middleware('throttle:10,1,push-token');
    Route::delete('/push-tokens', [PushTokenController::class, 'destroy']);

    // Weekly digest and notification preferences
    Route::get('/digest', [DigestController::class, 'show']);
    Route::post('/digest/summary', [DigestController::class, 'summary'])->middleware('throttle:4,1,digest-ai');
    Route::patch('/me/preferences', [DigestController::class, 'preferences']);

    // Guided symptom helper
    Route::get('/symptoms/options', [SymptomController::class, 'options']);
    Route::post('/plants/{id}/symptoms', [SymptomController::class, 'check']);
    Route::post('/plants/{id}/symptoms/explain', [SymptomController::class, 'explain'])->middleware('throttle:6,1,symptoms-ai');
    Route::post('/plants/{id}/symptoms/explain/stream', [SymptomController::class, 'explainStream'])->middleware('throttle:6,1,symptoms-ai');

    // AI-assisted
    Route::post('/plant-suggestions', [SuggestionController::class, 'store'])->middleware('throttle:plant-suggestions');
    Route::post('/helper', [CareController::class, 'helper'])->middleware('throttle:10,1,helper');
    Route::post('/helper/stream', [CareController::class, 'helperStream'])->middleware('throttle:10,1,helper');
    Route::post('/plants/{id}/photo-check', [AiController::class, 'photoCheck'])->middleware('throttle:5,1,photo-check');
    Route::get('/ai/usage', [AiController::class, 'usage']);
    Route::post('/dev/plan', [AiController::class, 'devPlan']);
    // After a purchase or a restore: ask RevenueCat what this person has bought and save it.
    Route::post('/billing/sync', [BillingController::class, 'sync'])->middleware('throttle:10,1,billing-sync');
});
