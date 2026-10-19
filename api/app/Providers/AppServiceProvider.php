<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(\Kreait\Firebase\Contract\Auth::class, function () {
            $factory = (new \Kreait\Firebase\Factory)->withProjectId(config("firebase.project_id"));
            if ($credentials = config("firebase.credentials")) { $factory = $factory->withServiceAccount($credentials); }
            return $factory->createAuth();
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        \Illuminate\Support\Facades\RateLimiter::for('plant-suggestions', function (\Illuminate\Http\Request $request) {
            return \Illuminate\Cache\RateLimiting\Limit::perMinute(5)->by('suggestions:'.hash('sha256', $request->bearerToken() ?? $request->ip()));
        });
        \Illuminate\Support\Facades\RateLimiter::for('plant-suggestions-preview', fn (\Illuminate\Http\Request $request) => \Illuminate\Cache\RateLimiting\Limit::perMinute(8)->by('suggestions-preview:'.$request->ip()));
    }
}
