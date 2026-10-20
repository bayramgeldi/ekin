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
        // One client per request, so the signed-in person (set by the token middleware) is remembered for allowance counting.
        $this->app->singleton(\App\Services\AiClient::class);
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
        // Timing and status of calls to outside services (weather, local AI, Firebase). Host and path only: never the
        // query string, which can contain coordinates, and never request or response bodies.
        $target = fn ($request) => ['host' => $request->toPsrRequest()->getUri()->getHost(), 'path' => $request->toPsrRequest()->getUri()->getPath(), 'method' => $request->method()];
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Http\Client\Events\ResponseReceived::class, fn ($event) => \Illuminate\Support\Facades\Log::info('http.client', $target($event->request) + [
            'status' => $event->response->status(), 'ms' => round(($event->response->transferStats?->getTransferTime() ?? 0) * 1000),
        ]));
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Http\Client\Events\ConnectionFailed::class, fn ($event) => \Illuminate\Support\Facades\Log::warning('http.client.failed', $target($event->request)));
        \Illuminate\Support\Facades\RateLimiter::for('plant-suggestions-preview', fn (\Illuminate\Http\Request $request) => \Illuminate\Cache\RateLimiting\Limit::perMinute(8)->by('suggestions-preview:'.$request->ip()));
    }
}
