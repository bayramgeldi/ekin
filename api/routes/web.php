<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return ['application' => 'Ekin', 'api' => '/api', 'health' => '/up'];
});
