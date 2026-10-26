<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiTestCommandTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['garden.ai_base_url' => 'https://generativelanguage.googleapis.com/v1beta/openai', 'garden.ai_model' => 'text-model', 'garden.ai_icon_model' => 'icon-model', 'garden.ai_key' => 'AIzaSyEXAMPLEKEYEXAMPLEKEY12345']);
        Http::preventStrayRequests();
    }

    public function test_it_reports_a_working_setup_and_never_prints_the_whole_key(): void
    {
        Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => 'ready']]], 'usage' => ['total_tokens' => 9]])]);
        $this->artisan('ekin:ai-test', ['--image' => true])->assertSuccessful()
            ->expectsOutputToContain('text model (text-model): ok')->expectsOutputToContain('icon model (icon-model): ok')
            ->doesntExpectOutputToContain('EXAMPLEKEYEXAMPLEKEY12345');
        Http::assertSentCount(2);
        Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer AIzaSyEXAMPLEKEYEXAMPLEKEY12345') && $r['model'] === 'text-model' && $r['max_tokens'] === 64);
    }

    public function test_it_explains_the_common_failures(): void
    {
        Http::fake(['*' => Http::response(['error' => ['message' => 'API key not valid. Please pass a valid API key.']], 400)]);
        $this->artisan('ekin:ai-test')->assertFailed()->expectsOutputToContain('The key is not valid');
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response(['error' => ['message' => 'models/old is not found']], 404)]);
        $this->artisan('ekin:ai-test')->assertFailed()->expectsOutputToContain('model name was not found');
    }

    public function test_it_stops_early_without_a_key_or_when_switched_off(): void
    {
        config(['garden.ai_key' => '']);
        $this->artisan('ekin:ai-test')->assertFailed()->expectsOutputToContain('AI_API_KEY is empty');
        config(['garden.ai_key' => 'k', 'garden.ai_enabled' => false]);
        $this->artisan('ekin:ai-test')->assertFailed()->expectsOutputToContain('every AI feature is off');
        Http::assertNothingSent();
    }
}
