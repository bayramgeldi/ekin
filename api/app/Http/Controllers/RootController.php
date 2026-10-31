<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

/**
 * The root address. On the website's own hosts (SITE_HOSTS, for example myekin.com) it is the landing page; anywhere else, including the
 * API's own address, it is a small JSON note that monitors and bots can read. An invokable controller (not a closure) so routes can be cached.
 */
class RootController extends Controller
{
    public function __invoke(Request $request, LegalController $legal)
    {
        if (in_array(strtolower($request->getHost()), config('garden.site_hosts'), true)) {
            return $legal->home();
        }

        return ['application' => 'Ekin', 'api' => '/api', 'health' => '/up'];
    }
}
