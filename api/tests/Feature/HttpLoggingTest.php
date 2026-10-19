<?php

namespace Tests\Feature;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class HttpLoggingTest extends TestCase
{
    public function test_outside_calls_are_logged_with_host_and_path_but_never_the_query_or_body(): void
    {
        Log::spy();
        Http::fake(['api.open-meteo.com/*' => Http::response(['secret' => 'body'], 200)]);
        Http::post('https://api.open-meteo.com/v1/forecast?latitude=41.123&longitude=29.456', ['note' => 'private']);
        Log::shouldHaveReceived('info')->withArgs(function ($message, $context) {
            return $message === 'http.client' && $context['host'] === 'api.open-meteo.com' && $context['path'] === '/v1/forecast'
                && $context['status'] === 200 && $context['method'] === 'POST'
                && ! str_contains(json_encode($context), '41.123') && ! str_contains(json_encode($context), 'private') && ! str_contains(json_encode($context), 'secret');
        })->once();
    }

    public function test_failed_connections_are_logged_as_warnings(): void
    {
        Log::spy();
        Http::fake(['lm-studio.test/*' => Http::failedConnection()]);
        try {
            Http::get('https://lm-studio.test/v1/chat/completions?x=1');
        } catch (ConnectionException) {
        }
        Log::shouldHaveReceived('warning')->withArgs(fn ($message, $context) => $message === 'http.client.failed' && $context['host'] === 'lm-studio.test' && ! str_contains(json_encode($context), 'x=1'))->once();
    }
}
