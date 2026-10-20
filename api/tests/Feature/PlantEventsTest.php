<?php

namespace Tests\Feature;

use App\Models\CareTask;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PlantEventsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['garden.ai_base_url' => 'http://lm-studio.test/v1', 'garden.ai_model' => 'm', 'garden.ai_key' => null]);
    }

    private function plant(string $email = 'ev@example.com', array $space = [], string $species = 'basil', int $ageDays = 30): array
    {
        $token = $this->postJson('/api/register', ['name' => 'G', 'email' => $email, 'password' => 'a-long-password'])->assertCreated()->json('token');
        $spaceId = $this->withToken($token)->postJson('/api/spaces', array_merge([
            'name' => 'Pot', 'kind' => 'pot', 'exposure' => 'sun', 'indoors' => true, 'drainage' => true,
            'latitude' => 41, 'longitude' => 29, 'timezone' => 'UTC', 'volume_litres' => 10,
        ], $space))->assertCreated()->json('id');
        $plant = $this->withToken($token)->postJson('/api/plants', ['space_id' => $spaceId, 'name' => 'Basil', 'species' => $species, 'planted_at' => now()->subDays($ageDays)->toDateString()])->assertCreated()->json('id');

        return [$token, $plant];
    }

    public function test_rules_events_combine_open_check_and_maintenance_without_ai(): void
    {
        Http::fake();
        [$token, $plant] = $this->plant();
        $r = $this->withToken($token)->getJson('/api/plants/'.$plant.'/events')->assertOk()->assertJsonPath('mode', 'rules');
        Http::assertNothingSent();
        $ids = array_column($r->json('events'), 'id');
        $this->assertContains('moisture', $ids);
        $this->assertGreaterThan(1, count($ids));
        $this->assertContains('Pinch or trim growing tips', array_column($r->json('events'), 'title'));
        foreach ($r->json('events') as $e) {
            $this->assertSame('rules', $e['source']);
            $this->assertLessThanOrEqual(now()->addDays(14)->toDateString(), $e['date']);
        }
        $dates = array_column($r->json('events'), 'date');
        $sorted = $dates;
        sort($sorted);
        $this->assertSame($sorted, $dates);
    }

    public function test_frost_and_heat_events_follow_the_forecast_for_outdoor_plants(): void
    {
        $day = now()->toDateString();
        Http::fake(['api.open-meteo.com/*' => Http::response(['daily' => [
            'time' => [$day, now()->addDay()->toDateString(), now()->addDays(2)->toDateString()],
            'temperature_2m_max' => [31, 20, 20], 'temperature_2m_min' => [1, 8, 8], 'precipitation_sum' => [0, 12, 0],
        ]])]);
        [$token, $plant] = $this->plant('w@example.com', ['indoors' => false], 'tomato');
        $events = collect($this->withToken($token)->getJson('/api/plants/'.$plant.'/events')->assertOk()->json('events'))->keyBy('id');
        $this->assertSame($day, $events['weather-frost']['date']);
        $this->assertSame($day, $events['weather-heat']['date']);
        $this->assertSame(now()->addDay()->toDateString(), $events['weather-rain']['date']);
        $this->assertSame('weather', $events['weather-frost']['type']);
    }

    public function test_ai_rewrites_advice_only_is_validated_and_cached(): void
    {
        [$token, $plant] = $this->plant();
        $before = $this->withToken($token)->getJson('/api/plants/'.$plant.'/events')->json('events');
        $ids = array_column($before, 'id');
        $good = json_encode(['events' => array_map(fn ($id) => ['id' => $id, 'advice' => "Tailored $id advice."], $ids)]);
        Http::fake(['lm-studio.test/*' => Http::response(['choices' => [['message' => ['content' => $good]]]])]);
        $r = $this->withToken($token)->postJson('/api/plants/'.$plant.'/events/advice')->assertOk()->assertJsonPath('mode', 'ai');
        foreach ($r->json('events') as $i => $e) {
            $this->assertSame('ai', $e['source']);
            $this->assertSame("Tailored {$e['id']} advice.", $e['advice']);
            $this->assertSame($before[$i]['id'], $e['id']);
            $this->assertSame($before[$i]['date'], $e['date']);
        }
        $this->withToken($token)->postJson('/api/plants/'.$plant.'/events/advice')->assertOk()->assertJsonPath('mode', 'ai');
        Http::assertSentCount(1);
        Http::assertSent(function ($request) {
            $context = json_decode($request['messages'][1]['content'], true);

            return ! isset($context['space']['latitude']) && ! isset($context['user']) && isset($context['events']);
        });
    }

    public function test_invalid_ai_output_falls_back_to_rules(): void
    {
        [$token, $plant] = $this->plant();
        $ids = array_column($this->withToken($token)->getJson('/api/plants/'.$plant.'/events')->json('events'), 'id');
        $bad = [
            'not json',
            json_encode(['events' => [['id' => 'unknown', 'advice' => 'x']]]),
            json_encode(['events' => array_map(fn ($id) => ['id' => $ids[0], 'advice' => 'dup'], $ids)]),
            json_encode(['events' => array_map(fn ($id) => ['id' => $id, 'advice' => '<think>hidden</think>'], $ids)]),
            json_encode(['events' => array_map(fn ($id) => ['id' => $id, 'advice' => str_repeat('a', 301)], $ids)]),
        ];
        foreach ($bad as $content) {
            Http::swap(new \Illuminate\Http\Client\Factory()); Http::preventStrayRequests(); Http::fake(['lm-studio.test/*' => Http::response(['choices' => [['message' => ['content' => $content]]]])]);
            $this->withToken($token)->postJson('/api/plants/'.$plant.'/events/advice')->assertOk()->assertJsonPath('mode', 'rules');
        }
        Http::swap(new \Illuminate\Http\Client\Factory()); Http::preventStrayRequests(); Http::fake(['lm-studio.test/*' => Http::response([], 503)]);
        $this->withToken($token)->postJson('/api/plants/'.$plant.'/events/advice')->assertOk()->assertJsonPath('mode', 'rules');
    }

    public function test_overdue_check_is_flagged_and_other_users_are_refused(): void
    {
        [$token, $plant] = $this->plant();
        CareTask::query()->update(['due_at' => now()->subDays(2)]);
        $first = $this->withToken($token)->getJson('/api/plants/'.$plant.'/events')->assertOk()->json('events.0');
        $this->assertTrue($first['overdue']);
        [$other] = $this->plant('other@example.com');
        $this->withToken($other)->getJson('/api/plants/'.$plant.'/events')->assertNotFound();
        $this->withToken($other)->postJson('/api/plants/'.$plant.'/events/advice')->assertNotFound();
        $this->flushHeaders();
        $this->getJson('/api/plants/'.$plant.'/events')->assertUnauthorized();
    }

    public function test_all_events_are_listed_across_plants_for_the_owner_only(): void
    {
        Http::fake();
        [$token, $first] = $this->plant('all@example.com');
        $space = $this->withToken($token)->getJson('/api/garden')->json('spaces.0.id');
        $second = $this->withToken($token)->postJson('/api/plants', ['space_id' => $space, 'name' => 'Lettuce', 'species' => 'lettuce', 'planted_at' => now()->subDays(12)->toDateString()])->assertCreated()->json('id');
        $events = $this->withToken($token)->getJson('/api/events')->assertOk()->json('events');
        $this->assertEqualsCanonicalizing([$first, $second], array_values(array_unique(array_column($events, 'plant_id'))));
        foreach ($events as $e) {
            $this->assertArrayHasKey('plant_name', $e);
            $this->assertArrayHasKey('space_name', $e);
        }
        $this->assertContains('Thin seedlings', array_column($events, 'title'));
        $dates = array_column($events, 'date');
        $sorted = $dates;
        sort($sorted);
        $this->assertSame($sorted, $dates);
        [$other] = $this->plant('all-other@example.com');
        $this->assertNotContains($first, array_column($this->withToken($other)->getJson('/api/events')->json('events'), 'plant_id'));
        $this->flushHeaders();
        $this->getJson('/api/events')->assertUnauthorized();
    }

    public function test_events_can_be_marked_done_or_snoozed(): void
    {
        Http::fake();
        [$token, $plant] = $this->plant();
        $find = fn (string $title) => collect($this->withToken($token)->getJson('/api/plants/'.$plant.'/events')->assertOk()->json('events'))->firstWhere('title', $title);

        $harvest = $find('Harvest leaves');
        $this->assertNotNull($harvest);
        $this->assertSame($harvest['date'], $harvest['key_date']);
        $this->withToken($token)->postJson('/api/plants/'.$plant.'/events/'.$harvest['id'].'/done', ['date' => $harvest['key_date']])->assertNoContent();
        $after = $find('Harvest leaves');
        $this->assertGreaterThan($harvest['date'], $after['date'], 'a repeating event moves to its next date once done');
        $this->assertSame(now()->addDays(7)->toDateString(), $after['date']);

        $pinch = $find('Pinch or trim growing tips');
        $this->withToken($token)->postJson('/api/plants/'.$plant.'/events/'.$pinch['id'].'/snooze', ['date' => $pinch['key_date'], 'days' => 3])->assertNoContent();
        $snoozed = $find('Pinch or trim growing tips');
        $this->assertSame(now()->addDays(3)->toDateString(), $snoozed['date']);
        $this->assertSame($pinch['key_date'], $snoozed['key_date']);
        $this->withToken($token)->postJson('/api/plants/'.$plant.'/events/'.$pinch['id'].'/done', ['date' => $pinch['key_date']])->assertNoContent();
        $this->assertNull($find('Pinch or trim growing tips'), 'done replaces the snooze; the next occurrence is outside the window');

        $this->withToken($token)->postJson('/api/plants/'.$plant.'/events/'.$harvest['id'].'/snooze', ['date' => $after['key_date'], 'days' => 9])->assertUnprocessable();
        $this->withToken($token)->postJson('/api/plants/'.$plant.'/events/moisture/done', ['date' => now()->toDateString()])->assertNotFound();
        $this->withToken($token)->postJson('/api/plants/'.$plant.'/events/BAD_ID/done', ['date' => now()->toDateString()])->assertNotFound();
        [$other] = $this->plant('act-other@example.com');
        $this->withToken($other)->postJson('/api/plants/'.$plant.'/events/'.$harvest['id'].'/done', ['date' => $harvest['key_date']])->assertNotFound();
    }

    public function test_advice_requests_are_rate_limited(): void
    {
        Http::fake(['lm-studio.test/*' => Http::response([], 503)]);
        [$token, $plant] = $this->plant();
        for ($i = 0; $i < 6; $i++) {
            $this->withToken($token)->postJson('/api/plants/'.$plant.'/events/advice')->assertOk();
        }
        $this->withToken($token)->postJson('/api/plants/'.$plant.'/events/advice')->assertTooManyRequests();
        $this->withToken($token)->getJson('/api/plants/'.$plant.'/events')->assertOk();
    }
}
