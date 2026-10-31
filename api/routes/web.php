<?php

use App\Http\Controllers\LegalController;
use App\Http\Controllers\RootController;
use Illuminate\Support\Facades\Route;

// No session or cookies here: the root address is hit by monitors and bots, and with database sessions each hit would add a row.
Route::get('/', RootController::class)->withoutMiddleware([
    \Illuminate\Cookie\Middleware\EncryptCookies::class,
    \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
    \Illuminate\Session\Middleware\StartSession::class,
    \Illuminate\View\Middleware\ShareErrorsFromSession::class,
    \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
]);

// Public pages the app stores link to (privacy policy and support). Also no session or cookies.
Route::middleware([])->withoutMiddleware([
    \Illuminate\Cookie\Middleware\EncryptCookies::class,
    \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
    \Illuminate\Session\Middleware\StartSession::class,
    \Illuminate\View\Middleware\ShareErrorsFromSession::class,
    \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
])->group(function () {
    Route::get('/privacy', [LegalController::class, 'privacy']);
    Route::get('/support', [LegalController::class, 'support']);
});
