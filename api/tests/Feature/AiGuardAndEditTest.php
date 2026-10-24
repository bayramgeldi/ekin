<?php

namespace Tests\Feature;

use App\Models\PlantIcon;
use App\Models\PlantProfile;
use App\Services\AiClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiGuardAndEditTest extends TestCase
{
    use RefreshDatabase;

    private const GOOD = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><circle cx="32" cy="32" r="20" fill="#d9473b"/></svg>';

    private const OTHER = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect x="4" y="4" width="40" height="40" fill="#4f8a4b"/></svg>';

    protected function setUp(): void
    {
        parent::setUp();
        config(['garden.ai_base_url' => 'https://gemini.test/v1', 'garden.ai_model' => 'm', 'garden.ai_icon_model' => 'icon-model', 'garden.ai_key' => 'k']);
        Http::preventStrayRequests();
    }

    private function fake(string ...$contents): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::preventStrayRequests();
        Http::fake(['gemini.test/*' => Http::sequence(array_map(fn ($c) => Http::response(['choices' => [['message' => ['content' => $c]]]]), $contents))]);
    }

    private function person(string $email = 'edit@example.com'): array
    {
        $token = $this->postJson('/api/register', ['name' => 'G', 'email' => $email, 'password' => 'a-long-password'])->assertCreated()->json('token');
        $space = $this->withToken($token)->postJson('/api/spaces', ['name' => 'Pot', 'kind' => 'pot', 'exposure' => 'sun', 'indoors' => true, 'drainage' => true, 'timezone' => 'UTC', 'volume_litres' => 12])->json('id');

        return [$token, $space];
    }

    private function lily(string $token, int $space)
    {
        return $this->withToken($token)->postJson('/api/plants', ['space_id' => $space, 'name' => 'Lily', 'species' => 'monstera', 'planted_at' => now()->toDateString(),
            'profile' => ['label' => 'Peace lily', 'watering_days' => 6, 'light' => 'partial', 'tip' => 'Keep moist.', 'confidence' => 'medium']])->assertCreated();
    }

    // ---- cost guard

    public function test_the_kill_switch_stops_every_ai_call_and_is_reported(): void
    {
        [$token, $space] = $this->person();
        $plant = $this->withToken($token)->postJson('/api/plants', ['space_id' => $space, 'name' => 'B', 'species' => 'basil', 'planted_at' => now()->toDateString()])->json('id');
        $this->fake('Fine.');
        config(['garden.ai_enabled' => false]);
        $this->withToken($token)->postJson('/api/helper', ['plant_id' => $plant, 'question' => 'Hi'])->assertOk()->assertJsonPath('mode', 'care_rules');
        Http::assertNothingSent();
        $this->withToken($token)->getJson('/api/ai/usage')->assertJsonPath('service_off', true);
        config(['garden.ai_enabled' => true]);
        $this->withToken($token)->postJson('/api/helper', ['plant_id' => $plant, 'question' => 'Hi'])->assertJsonPath('mode', 'ai');
        $this->withToken($token)->getJson('/api/ai/usage')->assertJsonPath('service_off', false);
    }

    public function test_the_daily_cap_counts_every_provider_call_then_stops_ai_until_tomorrow(): void
    {
        [$token, $space] = $this->person();
        $plant = $this->withToken($token)->postJson('/api/plants', ['space_id' => $space, 'name' => 'B', 'species' => 'basil', 'planted_at' => now()->toDateString()])->json('id');
        config(['garden.ai_daily_call_cap' => 3]);
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::preventStrayRequests();
        Http::fake(['gemini.test/*' => Http::response(['choices' => [['message' => ['content' => json_encode(['svg' => self::GOOD])]]]])]);
        // Two people-facing calls and one icon drawing all count, even though icon drawing is not charged to anyone's allowance.
        $this->withToken($token)->postJson('/api/helper', ['plant_id' => $plant, 'question' => 'a'])->assertJsonPath('mode', 'ai');
        $this->withToken($token)->postJson('/api/helper', ['plant_id' => $plant, 'question' => 'b'])->assertJsonPath('mode', 'ai');
        $this->postJson('/api/plant-icons', ['key' => 'tomato'])->assertOk();
        $this->assertSame(3, AiClient::callsToday());
        $this->withToken($token)->postJson('/api/helper', ['plant_id' => $plant, 'question' => 'c'])->assertOk()->assertJsonPath('mode', 'care_rules');
        $this->postJson('/api/plant-icons', ['key' => 'basil'])->assertStatus(503);
        Http::assertSentCount(3);
        $this->withToken($token)->getJson('/api/ai/usage')->assertJsonPath('service_off', true);
        // A new day starts a fresh count.
        $this->travel(1)->days();
        $this->assertSame(0, AiClient::callsToday());
        $this->assertFalse(AiClient::switchedOff());
        // 0 means no cap.
        config(['garden.ai_daily_call_cap' => 0]);
        Cache::put('ai-calls:'.now()->toDateString(), 99999);
        $this->assertFalse(AiClient::switchedOff());
    }

    // ---- correcting an estimate

    public function test_a_person_can_correct_an_ai_estimate_and_the_schedule_follows(): void
    {
        [$token, $space] = $this->person();
        $id = $this->lily($token, $space)->json('id');
        $before = $this->withToken($token)->getJson("/api/plants/$id/advice")->json('interval_days');
        $this->assertSame(6, $before);
        $r = $this->withToken($token)->patchJson("/api/plants/$id/profile", ['watering_days' => 3, 'label' => 'Peace lily (office)', 'light' => 'shade', 'tip' => 'Mist the leaves.'])->assertOk();
        $this->assertSame(['Peace lily (office)', 3, 'shade', 'Mist the leaves.', null], [$r->json('profile.label'), $r->json('profile.watering_days'), $r->json('profile.light'), $r->json('profile.tip'), $r->json('profile.confidence')]);
        $this->assertSame('custom:peace-lily-office', $r->json('profile.icon_key'));
        $this->assertSame(3, $this->withToken($token)->getJson("/api/plants/$id/advice")->json('interval_days'));
        $open = $this->withToken($token)->getJson('/api/garden')->json('spaces.0.plants.0.tasks');
        $this->assertCount(1, array_filter($open, fn ($t) => $t['completed_at'] === null));
        // Partial updates keep the rest.
        $this->withToken($token)->patchJson("/api/plants/$id/profile", ['tip' => 'Only the tip.'])->assertOk()->assertJsonPath('profile.watering_days', 3)->assertJsonPath('profile.tip', 'Only the tip.');
    }

    public function test_profile_edits_are_validated_and_limited_to_the_owner_and_estimated_plants(): void
    {
        [$token, $space] = $this->person();
        $id = $this->lily($token, $space)->json('id');
        foreach ([['watering_days' => 0], ['watering_days' => 31], ['light' => 'moon'], ['label' => ''], ['label' => str_repeat('a', 81)], ['tip' => str_repeat('a', 241)]] as $bad) {
            $this->withToken($token)->patchJson("/api/plants/$id/profile", $bad)->assertUnprocessable();
        }
        $catalogue = $this->withToken($token)->postJson('/api/plants', ['space_id' => $space, 'name' => 'B', 'species' => 'basil', 'planted_at' => now()->toDateString()])->json('id');
        $this->withToken($token)->patchJson("/api/plants/$catalogue/profile", ['tip' => 'x'])->assertUnprocessable();
        $this->flushHeaders();
        $other = $this->postJson('/api/register', ['name' => 'O', 'email' => 'other-edit@example.com', 'password' => 'a-long-password'])->json('token');
        $this->withToken($other)->patchJson("/api/plants/$id/profile", ['tip' => 'x'])->assertNotFound();
        $this->assertSame('Keep moist.', PlantProfile::first()->tip);
    }

    // ---- redrawing an icon

    public function test_a_person_can_redraw_their_own_estimated_icon_and_a_failure_keeps_the_old_drawing(): void
    {
        [$token, $space] = $this->person();
        $this->lily($token, $space);
        PlantIcon::create(['key' => 'custom:peace-lily', 'label' => 'Peace lily', 'svg' => self::GOOD]);
        $this->fake(json_encode(['svg' => self::OTHER]));
        $r = $this->withToken($token)->postJson('/api/plant-icons/custom/redraw', ['key' => 'custom:peace-lily'])->assertOk();
        $this->assertStringContainsString('<rect', $r->json('svg'));
        $this->assertStringContainsString('<rect', PlantIcon::where('key', 'custom:peace-lily')->value('svg'));
        $this->fake('nope', 'still nope');
        $this->withToken($token)->postJson('/api/plant-icons/custom/redraw', ['key' => 'custom:peace-lily'])->assertStatus(503);
        $this->assertStringContainsString('<rect', PlantIcon::where('key', 'custom:peace-lily')->value('svg'));
    }

    public function test_redraw_is_limited_to_own_estimated_names_and_a_few_a_day(): void
    {
        [$token, $space] = $this->person();
        $this->lily($token, $space);
        $this->fake(...array_fill(0, 6, json_encode(['svg' => self::OTHER])));
        $this->withToken($token)->postJson('/api/plant-icons/custom/redraw', ['key' => 'tomato'])->assertNotFound();
        $this->withToken($token)->postJson('/api/plant-icons/custom/redraw', ['key' => 'custom:someone-elses'])->assertNotFound();
        $this->flushHeaders();
        $this->postJson('/api/plant-icons/custom/redraw', ['key' => 'custom:peace-lily'])->assertUnauthorized();
        // At most five a day for the whole account (refused requests count too): a few work, then the limit answers.
        $statuses = [];
        foreach (range(1, 6) as $i) {
            $statuses[] = $this->withToken($token)->postJson('/api/plant-icons/custom/redraw', ['key' => 'custom:peace-lily'])->status();
        }
        $this->assertSame(200, $statuses[0]);
        $this->assertContains(429, $statuses);
        $this->assertLessThanOrEqual(5, count(array_filter($statuses, fn ($s) => $s === 200)));
    }

    public function test_the_operator_command_redraws_a_catalogue_icon(): void
    {
        PlantIcon::create(['key' => 'tomato', 'label' => 'Tomato', 'svg' => self::GOOD]);
        $this->fake(json_encode(['svg' => self::OTHER]));
        $this->artisan('plants:redraw', ['key' => 'tomato'])->assertSuccessful();
        $this->assertStringContainsString('<rect', PlantIcon::where('key', 'tomato')->value('svg'));
        $this->artisan('plants:redraw', ['key' => 'dragon'])->assertFailed();
        $this->artisan('plants:redraw', ['key' => 'custom:x'])->assertFailed();
    }
}
