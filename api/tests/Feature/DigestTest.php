<?php

namespace Tests\Feature;

use App\Models\CareTask;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DigestTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['garden.ai_base_url' => 'http://lm-studio.test/v1', 'garden.ai_model' => 'm', 'garden.ai_key' => null]);
        Http::preventStrayRequests();
    }

    private function account(string $email = 'digest@example.com'): string
    {
        return $this->postJson('/api/register', ['name' => 'G', 'email' => $email, 'password' => 'a-long-password'])->assertCreated()->json('token');
    }

    private function plant(string $token): int
    {
        $space = $this->withToken($token)->postJson('/api/spaces', ['name' => 'Pot', 'kind' => 'pot', 'exposure' => 'sun', 'indoors' => true, 'drainage' => true, 'timezone' => 'UTC', 'volume_litres' => 10])->assertCreated()->json('id');

        return $this->withToken($token)->postJson('/api/plants', ['space_id' => $space, 'name' => 'Basil', 'species' => 'basil', 'planted_at' => now()->subDays(30)->toDateString()])->assertCreated()->json('id');
    }

    public function test_an_empty_garden_gets_a_gentle_prompt(): void
    {
        $token = $this->account();
        $r = $this->withToken($token)->getJson('/api/digest')->assertOk();
        $this->assertSame(0, $r->json('plants'));
        $this->assertSame('Add a plant to start your weekly summary.', $r->json('summary'));
        $this->withToken($token)->postJson('/api/digest/summary')->assertOk()->assertJsonPath('mode', 'rules');
    }

    public function test_digest_counts_the_week_and_lists_what_is_coming(): void
    {
        $token = $this->account();
        $plant = $this->plant($token);
        $task = CareTask::where('plant_id', $plant)->firstOrFail();
        $this->withToken($token)->postJson('/api/tasks/'.$task->id.'/complete', ['soil' => 'damp'])->assertOk();
        $this->withToken($token)->postJson('/api/plants/'.$plant.'/journal', ['kind' => 'harvest', 'body' => 'A handful of leaves'])->assertCreated();
        $this->withToken($token)->postJson('/api/plants/'.$plant.'/journal', ['kind' => 'note', 'body' => 'Not counted as a harvest'])->assertCreated();
        CareTask::where('plant_id', $plant)->whereNull('completed_at')->update(['due_at' => now()->subHour()]);

        $r = $this->withToken($token)->getJson('/api/digest')->assertOk();
        $this->assertSame(1, $r->json('plants'));
        $this->assertSame(1, $r->json('stats.checks_done'));
        $this->assertSame(1, $r->json('stats.harvests'));
        $this->assertSame(1, $r->json('stats.overdue'));
        $this->assertGreaterThanOrEqual(1, $r->json('stats.upkeep_coming'), 'a 30 day old basil has upkeep within the week');
        $this->assertNotEmpty($r->json('upcoming'));
        $this->assertLessThanOrEqual(6, count($r->json('upcoming')));
        $summary = $r->json('summary');
        $this->assertStringContainsString('completed 1 soil check and logged 1 harvest', $summary);
        $this->assertStringContainsString('1 check is overdue', $summary);
        $this->assertSame('rules', $r->json('mode'));
    }

    public function test_digest_only_covers_the_signed_in_users_plants(): void
    {
        $token = $this->account();
        $this->plant($token);
        $other = $this->account('other@example.com');
        $r = $this->withToken($other)->getJson('/api/digest')->assertOk();
        $this->assertSame(0, $r->json('plants'));
        $this->assertSame(0, $r->json('stats.checks_done'));
        $this->flushHeaders();
        $this->getJson('/api/digest')->assertUnauthorized();
    }

    public function test_ai_summary_is_validated_and_falls_back_to_the_rule_text(): void
    {
        $token = $this->account();
        $this->plant($token);
        Http::fake(['lm-studio.test/*' => Http::response(['choices' => [['message' => ['content' => json_encode(['summary' => 'A calm week for your basil.'])]]]])]);
        $this->withToken($token)->postJson('/api/digest/summary')->assertOk()->assertJsonPath('mode', 'ai')->assertJsonPath('summary', 'A calm week for your basil.');
        Http::assertSent(function ($request) {
            $context = json_decode($request['messages'][1]['content'], true);

            return isset($context['stats']['checks_done']) && ! isset($context['user']) && ! isset($context['email']);
        });
        Http::swap(new \Illuminate\Http\Client\Factory()); Http::preventStrayRequests(); Http::fake(['lm-studio.test/*' => Http::response(['choices' => [['message' => ['content' => 'not json']]]])]);
        $this->withToken($token)->postJson('/api/digest/summary')->assertOk()->assertJsonPath('mode', 'rules');
    }

    public function test_notification_preferences_can_be_changed(): void
    {
        $token = $this->account();
        $user = $this->withToken($token)->getJson('/api/garden')->json('user');
        $this->assertTrue($user['weekly_digest']);
        $this->assertFalse($user['planting_reminders']);
        $this->withToken($token)->patchJson('/api/me/preferences', ['weekly_digest' => false, 'planting_reminders' => true])->assertOk()->assertJsonPath('weekly_digest', false)->assertJsonPath('planting_reminders', true);
        $this->withToken($token)->patchJson('/api/me/preferences', ['weekly_digest' => 'maybe'])->assertUnprocessable();
    }
}
