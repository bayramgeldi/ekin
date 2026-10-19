<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Housekeeping; runs when a scheduler is running (`php artisan schedule:work`) and is also invoked lazily on login.
Illuminate\Support\Facades\Schedule::command('ekin:prune-tokens')->daily();
