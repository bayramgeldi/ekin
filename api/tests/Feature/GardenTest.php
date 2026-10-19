<?php

namespace Tests\Feature;

use App\Models\CareTask;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GardenTest extends TestCase
{
    use RefreshDatabase;

    public function test_regular_garden_requests_do_not_consume_the_helper_limit(): void
    {
        config(['garden.ai_base_url' => null]);
        $token = $this->account('limits@example.com');
        $id = $this->space($token);
        $plant = $this->withToken($token)->postJson('/api/plants', ['space_id' => $id, 'name' => 'Basil', 'species' => 'basil', 'planted_at' => now()->toDateString()])->assertCreated()->json('id');
        for ($i = 0; $i < 12; $i++) {
            $this->withToken($token)->getJson('/api/garden')->assertOk();
        }
        for ($i = 0; $i < 10; $i++) {
            $this->withToken($token)->postJson('/api/helper', ['plant_id' => $plant, 'question' => 'What should I check?'])->assertOk();
        }
        $this->withToken($token)->postJson('/api/helper', ['plant_id' => $plant, 'question' => 'One more question'])->assertTooManyRequests();
        $this->withToken($token)->getJson('/api/garden')->assertOk();
    }

    public function test_heat_cold_and_rain_are_explained_and_indoor_plants_skip_weather(): void
    {
        Http::fake(['api.open-meteo.com/*' => Http::response(['daily' => [
            'temperature_2m_max' => [31, 32, 29], 'temperature_2m_min' => [1, 5, 6], 'precipitation_sum' => [8, 0, 0],
        ]])]);
        $token = $this->account('weather@example.com');
        $id = $this->space($token, ['indoors' => false, 'volume_litres' => 10]);
        $plant = $this->withToken($token)->postJson('/api/plants', ['space_id' => $id, 'name' => 'Basil', 'species' => 'basil', 'planted_at' => now()->toDateString()])->assertCreated()->json('id');
        $advice = $this->withToken($token)->getJson('/api/plants/'.$plant.'/advice')->assertOk()->assertJsonPath('interval_days', 1)->assertJsonPath('weather.status', 'live')->json('instruction');
        $this->assertStringContainsString('Heat is forecast', $advice);
        $this->assertStringContainsString('Cold conditions are forecast', $advice);
        $this->assertStringContainsString('Rain is forecast', $advice);
        Http::assertSentCount(1);
        $indoor = $this->space($token);
        $this->withToken($token)->postJson('/api/plants', ['space_id' => $indoor, 'name' => 'Indoor basil', 'species' => 'basil', 'planted_at' => now()->toDateString()])->assertCreated();
        Http::assertSentCount(1);
    }

    public function test_malformed_weather_does_not_break_plant_creation(): void
    {
        Http::fake(['api.open-meteo.com/*' => Http::response(['daily' => ['temperature_2m_max' => []]])]);
        $token = $this->account('malformed@example.com');
        $id = $this->space($token, ['indoors' => false]);
        $plant = $this->withToken($token)->postJson('/api/plants', ['space_id' => $id, 'name' => 'Basil', 'species' => 'basil', 'planted_at' => now()->toDateString()])->assertCreated()->json('id');
        $this->withToken($token)->getJson('/api/plants/'.$plant.'/advice')->assertOk()->assertJsonPath('weather.status', 'unavailable');
    }


    public function test_local_helper_accepts_keyless_and_authenticated_inference(): void
    {
        config(['garden.ai_base_url' => 'http://lm-studio.test/v1/', 'garden.ai_model' => 'qwen3.5-9b', 'garden.ai_key' => null]);
        Http::preventStrayRequests();
        Http::fake(['lm-studio.test/*' => Http::response(['choices' => [['message' => ['content' => 'Check the soil before watering.']]]])]);
        $token = $this->account('local@example.com');
        $space = $this->space($token);
        $plant = $this->withToken($token)->postJson('/api/plants', ['space_id' => $space, 'name' => 'Basil', 'species' => 'basil', 'planted_at' => now()->toDateString(), 'notes' => 'Yellow leaves'])->assertCreated()->json('id');
        $this->withToken($token)->postJson('/api/helper', ['plant_id' => $plant, 'question' => 'What should I check?'])->assertOk()->assertJsonPath('mode', 'ai')->assertJsonPath('answer', 'Check the soil before watering.');
        Http::assertSent(function ($request) {
            $context = json_decode($request['messages'][1]['content'], true);
            return $request->url() === 'http://lm-studio.test/v1/chat/completions'
                && ! $request->hasHeader('Authorization') && $request['model'] === 'qwen3.5-9b'
                && $request['max_tokens'] === 4096 && $context['plant']['notes'] === 'Yellow leaves'
                && ! isset($context['space']['latitude']) && ! isset($context['user']);
        });
        config(['garden.ai_key' => 'local-secret']);
        $this->withToken($token)->postJson('/api/helper', ['plant_id' => $plant, 'question' => 'Help'])->assertOk()->assertJsonPath('mode', 'ai');
        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer local-secret'));
        $other = $this->account('local-other@example.com');
        $this->withToken($other)->postJson('/api/helper', ['plant_id' => $plant, 'question' => 'Help'])->assertNotFound();
        Http::assertSentCount(2);
    }

    public function test_local_helper_failures_return_labelled_care_rules(): void
    {
        config(['garden.ai_base_url' => 'http://lm-studio.test/v1', 'garden.ai_model' => 'qwen3.5-9b', 'garden.ai_key' => null]);
        Http::preventStrayRequests();
        $token = $this->account('failures@example.com');
        $space = $this->space($token);
        $plant = $this->withToken($token)->postJson('/api/plants', ['space_id' => $space, 'name' => 'Basil', 'species' => 'basil', 'planted_at' => now()->toDateString()])->assertCreated()->json('id');
        $responses = [
            Http::response([], 503), Http::response('invalid-json'), Http::response(['choices' => []]),
            Http::response(['choices' => [['message' => ['content' => '  ']]]]),
            Http::response(['choices' => [['message' => ['content' => ['invalid']]]]]),
        ];
        foreach ($responses as $response) {
            Http::fake(['lm-studio.test/*' => $response]);
            $this->withToken($token)->postJson('/api/helper', ['plant_id' => $plant, 'question' => 'Help'])->assertOk()->assertJsonPath('mode', 'care_rules')->assertJsonStructure(['answer', 'care']);
        }
        foreach (['Connection refused', 'cURL error 28: Operation timed out'] as $message) {
            Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException($message));
            $this->withToken($token)->postJson('/api/helper', ['plant_id' => $plant, 'question' => 'Help'])->assertOk()->assertJsonPath('mode', 'care_rules');
        }
    }

    public function test_next_check_follows_the_due_date_but_never_lands_in_the_past(): void
    {
        $token = $this->account('rhythm@example.com');
        $space = $this->space($token, ['volume_litres' => 10]);
        $plant = $this->withToken($token)->postJson('/api/plants', ['space_id' => $space, 'name' => 'Basil', 'species' => 'basil', 'planted_at' => now()->toDateString()])->assertCreated()->json();
        $first = $plant['tasks'][0]['id'];
        $due = now()->addDay()->startOfSecond();
        CareTask::whereKey($first)->update(['due_at' => $due]);
        $this->withToken($token)->postJson('/api/tasks/'.$first.'/complete')->assertOk();
        $next = CareTask::whereNull('completed_at')->firstOrFail();
        $this->assertTrue($next->due_at->equalTo($due->copy()->addDays(2)), 'completing early keeps the rhythm');

        CareTask::whereKey($next->id)->update(['due_at' => now()->subDays(10)]);
        $this->withToken($token)->postJson('/api/tasks/'.$next->id.'/complete')->assertOk();
        $late = CareTask::whereNull('completed_at')->firstOrFail();
        $this->assertTrue($late->due_at->isFuture());
        $this->assertEqualsWithDelta(now()->addDays(2)->timestamp, $late->due_at->timestamp, 5, 'a long-overdue check restarts from now');
    }

    private function account(string $email): string
    {
        return $this->postJson('/api/register', ['name' => 'Grower', 'email' => $email, 'password' => 'a-long-password'])->assertCreated()->json('token');
    }

    private function space(string $token, array $extra = []): int
    {
        return $this->withToken($token)->postJson('/api/spaces', array_merge([
            'name' => 'Kitchen pot', 'kind' => 'pot', 'exposure' => 'sun', 'indoors' => true, 'drainage' => true,
            'latitude' => 40.7, 'longitude' => -74, 'timezone' => 'America/New_York', 'volume_litres' => 4,
        ], $extra))->assertCreated()->json('id');
    }

    public function test_authentication_is_required_and_tokens_are_hashed(): void
    {
        $this->getJson('/api/garden')->assertUnauthorized();
        $token = $this->account('one@example.com');
        $this->assertDatabaseHas('api_tokens', ['hash' => hash('sha256', $token)]);
        $this->withToken($token)->postJson('/api/logout')->assertNoContent();
        $this->withToken($token)->getJson('/api/garden')->assertUnauthorized();
    }

    public function test_another_user_cannot_attach_plants_to_a_space(): void
    {
        $a = $this->account('a@example.com');
        $id = $this->space($a);
        $b = $this->account('b@example.com');
        $this->withToken($b)->postJson('/api/plants', ['space_id' => $id, 'name' => 'Basil', 'species' => 'basil', 'planted_at' => now()->toDateString()])->assertNotFound();
        $this->withToken($b)->getJson('/api/garden')->assertJsonCount(0, 'spaces');
        $this->withToken($b)->deleteJson('/api/spaces/'.$id)->assertNotFound();
    }

    public function test_completion_is_idempotent_and_creates_a_future_check(): void
    {
        $token = $this->account('a@example.com');
        $id = $this->space($token);
        $plant = $this->withToken($token)->postJson('/api/plants', ['space_id' => $id, 'name' => 'Basil', 'species' => 'basil', 'planted_at' => now()->toDateString()])->assertCreated()->json();
        $task = $plant['tasks'][0]['id'];
        $this->withToken($token)->postJson('/api/tasks/'.$task.'/complete')->assertOk();
        $this->withToken($token)->postJson('/api/tasks/'.$task.'/complete')->assertOk();
        $this->assertSame(1, CareTask::whereNull('completed_at')->count());
        $this->assertTrue(CareTask::whereNull('completed_at')->first()->due_at->isFuture());
        $other = $this->account('b@example.com');
        $this->withToken($other)->postJson('/api/tasks/'.$task.'/complete')->assertNotFound();
        $this->withToken($other)->getJson('/api/plants/'.$plant['id'].'/advice')->assertNotFound();
        $this->withToken($other)->postJson('/api/helper', ['plant_id' => $plant['id'], 'question' => 'Help'])->assertNotFound();
    }

    public function test_plot_requires_a_valid_outline_and_species_is_validated(): void
    {
        $token = $this->account('a@example.com');
        $this->withToken($token)->postJson('/api/spaces', ['name' => 'Plot', 'kind' => 'plot'])->assertUnprocessable()->assertJsonValidationErrors('polygon');
        $id = $this->space($token, ['kind' => 'plot', 'polygon' => [[40, -74], [40.001, -74], [40.001, -74.001]]]);
        $this->withToken($token)->postJson('/api/plants', ['space_id' => $id, 'name' => 'Unknown', 'species' => 'unknown', 'planted_at' => now()->toDateString()])->assertUnprocessable()->assertJsonValidationErrors('species');
    }

    public function test_weather_failure_and_ai_absence_produce_explicit_fallbacks(): void
    {
        Http::fake(['api.open-meteo.com/*' => Http::response([], 503)]);
        config(['garden.ai_base_url' => null]);
        $token = $this->account('a@example.com');
        $id = $this->space($token, ['indoors' => false]);
        $plant = $this->withToken($token)->postJson('/api/plants', ['space_id' => $id, 'name' => 'Basil', 'species' => 'basil', 'planted_at' => now()->toDateString()])->assertCreated()->json('id');
        $this->withToken($token)->postJson('/api/helper', ['plant_id' => $plant, 'question' => 'What should I check?'])->assertOk()->assertJsonPath('mode', 'care_rules')->assertJsonPath('care.weather.status', 'unavailable');
    }
}
