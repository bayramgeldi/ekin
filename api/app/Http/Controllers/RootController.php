<?php

namespace App\Http\Controllers;

/** The address of the API itself, shown at the server's root. An invokable controller (not a closure) so routes can be cached. */
class RootController extends Controller
{
    public function __invoke()
    {
        return ['application' => 'Ekin', 'api' => '/api', 'health' => '/up'];
    }
}
