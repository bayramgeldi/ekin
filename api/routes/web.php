<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return ['application' => 'Growmate', 'api' => '/api', 'health' => '/up'];
});
