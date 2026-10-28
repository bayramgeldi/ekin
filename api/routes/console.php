<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Housekeeping; runs when a scheduler is running (`php artisan schedule:work`) and is also invoked lazily on login.
Illuminate\Support\Facades\Schedule::command('ekin:prune-tokens')->daily();
// Push notifications for due checks, today's events, the weekly digest and the monthly planting note.
Illuminate\Support\Facades\Schedule::command('ekin:send-reminders')->everyFiveMinutes()->withoutOverlapping();
// Keeps the plant details for every catalogue plant in the cache, so suggestions never wait on Wikipedia or GBIF.
Illuminate\Support\Facades\Schedule::command('plants:warm-lookups')->weekly()->withoutOverlapping();
