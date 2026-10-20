<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LifecycleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
    }

    private function account(string $email = 'life@example.com'): string
    {
        return $this->postJson('/api/register', ['name' => 'G', 'email' => $email, 'password' => 'a-long-password'])->assertCreated()->json('token');
    }

    private function plant(string $token, string $species, int $ageDays): int
    {
        $space = $this->withToken($token)->postJson('/api/spaces', ['name' => 'Pot', 'kind' => 'pot', 'exposure' => 'sun', 'indoors' => true, 'drainage' => true, 'timezone' => 'UTC', 'volume_litres' => 30])->assertCreated()->json('id');

        return $this->withToken($token)->postJson('/api/plants', ['space_id' => $space, 'name' => ucfirst($species), 'species' => $species, 'planted_at' => now()->subDays($ageDays)->toDateString()])->assertCreated()->json('id');
    }

    private function life(string $token, int $plant): \Illuminate\Testing\TestResponse
    {
        return $this->withToken($token)->getJson('/api/plants/'.$plant.'/lifecycle')->assertOk();
    }

    public function test_a_fruiting_crop_moves_through_its_stages_by_age(): void
    {
        // Tomato: first harvest at day 60, harvest window to day 100.
        $expected = [0 => 'establishment', 11 => 'establishment', 12 => 'vegetative', 29 => 'vegetative', 30 => 'flowering', 47 => 'flowering', 48 => 'fruiting', 59 => 'fruiting', 60 => 'harvest', 99 => 'harvest', 100 => 'end_of_season', 150 => 'end_of_season'];
        $token = $this->account('tomatoes@example.com');
        foreach ($expected as $age => $stage) {
            $plant = $this->plant($token, 'tomato', $age);
            $this->assertSame($stage, $this->life($token, $plant)->json('current.key'), "tomato at day $age");
        }
    }

    public function test_progress_next_stage_and_the_harvest_window_are_reported(): void
    {
        $token = $this->account();
        $plant = $this->plant($token, 'tomato', 36);
        $r = $this->life($token, $plant);
        $this->assertSame('flowering', $r->json('current.key'));
        $this->assertSame(36, $r->json('age_days'));
        $this->assertSame(60, $r->json('progress_percent'));
        $this->assertSame('first harvest', $r->json('progress_toward'));
        $this->assertSame('fruiting', $r->json('next.key'));
        $this->assertSame(12, $r->json('next.in_days'));
        $this->assertSame(now()->addDays(12)->toDateString(), $r->json('next.date'));
        $this->assertSame(24, $r->json('harvest.days_to_first'));
        $this->assertSame(now()->addDays(24)->toDateString(), $r->json('harvest.from'));
        $this->assertSame(now()->addDays(64)->toDateString(), $r->json('harvest.to'));
        $this->assertFalse($r->json('harvest.started'));
        $states = array_column($r->json('stages'), 'state', 'key');
        $this->assertSame(['establishment' => 'done', 'vegetative' => 'done', 'flowering' => 'current', 'fruiting' => 'upcoming', 'harvest' => 'upcoming', 'end_of_season' => 'upcoming'], $states);
        $stages = collect($r->json('stages'))->keyBy('key');
        $this->assertNull($stages['flowering']['starts_on']);
        $this->assertSame(now()->addDays(12)->toDateString(), $stages['fruiting']['starts_on']);
        $this->assertSame(['vegetative', 'flowering', 'fruiting', 'harvest', 'end_of_season'], array_column($r->json('stage_options'), 'key'), 'the first stage cannot be reported');
        $this->assertSame('Keep watering steady, avoid heavy nitrogen feeding, and help pollination if the plant is indoors.', $r->json('current.focus'));
    }

    public function test_leafy_roots_herbs_and_houseplants_have_their_own_lifecycles(): void
    {
        $token = $this->account();
        $this->assertSame('past_prime', $this->life($token, $this->plant($token, 'lettuce', 80))->json('current.key'));
        $radish = $this->life($token, $this->plant($token, 'radish', 12));
        $this->assertSame('root_growth', $radish->json('current.key'));
        $basil = $this->life($token, $this->plant($token, 'basil', 15));
        $this->assertSame('growth', $basil->json('current.key'));
        $this->assertSame(['establishment', 'growth', 'harvest'], array_column($basil->json('stages'), 'key'), 'herbs have no end of season');
        $this->assertSame('harvest', $this->life($token, $this->plant($token, 'basil', 40))->json('current.key'));
        $this->assertTrue($this->life($token, $this->plant($token, 'basil', 40))->json('harvest.started'));

        $house = $this->life($token, $this->plant($token, 'monstera', 10));
        $this->assertSame('establishment', $house->json('current.key'));
        $this->assertNull($house->json('harvest'));
        $this->assertSame('being established', $house->json('progress_toward'));
        $this->assertSame(33, $house->json('progress_percent'));
        $established = $this->life($token, $this->plant($token, 'monstera', 90));
        $this->assertSame('growing', $established->json('current.key'));
        $this->assertSame(100, $established->json('progress_percent'));
        $this->assertNull($established->json('next'));
    }

    public function test_a_logged_stage_re_anchors_the_timeline(): void
    {
        $token = $this->account();
        $plant = $this->plant($token, 'tomato', 20);
        $this->assertSame('vegetative', $this->life($token, $plant)->json('current.key'));

        $this->withToken($token)->postJson('/api/plants/'.$plant.'/journal', ['kind' => 'milestone', 'milestone' => 'flowering', 'entry_date' => now()->subDays(3)->toDateString()])
            ->assertCreated()->assertJsonPath('type', 'milestone')->assertJsonPath('body', 'Reached: Flowering')->assertJsonPath('milestone', 'flowering');
        $r = $this->life($token, $plant);
        $this->assertSame('flowering', $r->json('current.key'));
        $this->assertSame('observation', $r->json('basis'));
        $this->assertSame(['stage' => 'flowering', 'date' => now()->subDays(3)->toDateString()], $r->json('observed'));
        $this->assertSame(15, $r->json('next.in_days'), 'flowering began at day 30, plus 3 days since, so fruiting (day 48) is 15 days away');
        $this->assertSame(27, $r->json('harvest.days_to_first'));
        $this->assertSame(20, $r->json('age_days'), 'the real age is unchanged');

        // A later observation replaces the earlier one.
        $this->withToken($token)->postJson('/api/plants/'.$plant.'/journal', ['kind' => 'milestone', 'milestone' => 'fruiting', 'body' => 'First green tomatoes'])->assertCreated()->assertJsonPath('body', 'Reached: Fruit developing — First green tomatoes');
        $this->assertSame('fruiting', $this->life($token, $plant)->json('current.key'));
        $garden = $this->withToken($token)->getJson('/api/garden')->json('spaces.0.plants.0.stage');
        $this->assertSame('fruiting', $garden['key']);
    }

    public function test_milestones_are_validated(): void
    {
        $token = $this->account();
        $plant = $this->plant($token, 'tomato', 20);
        $this->withToken($token)->postJson('/api/plants/'.$plant.'/journal', ['kind' => 'milestone'])->assertUnprocessable()->assertJsonValidationErrors('milestone');
        $this->withToken($token)->postJson('/api/plants/'.$plant.'/journal', ['kind' => 'milestone', 'milestone' => 'establishment'])->assertUnprocessable();
        $this->withToken($token)->postJson('/api/plants/'.$plant.'/journal', ['kind' => 'milestone', 'milestone' => 'past_prime'])->assertUnprocessable()->assertJsonValidationErrors('milestone');
        $this->withToken($token)->postJson('/api/plants/'.$plant.'/journal', ['kind' => 'milestone', 'milestone' => 'flowering', 'entry_date' => now()->addDays(2)->toDateString()])->assertUnprocessable()->assertJsonValidationErrors('entry_date');
        $this->assertSame('vegetative', $this->life($token, $plant)->json('current.key'), 'nothing changed');
    }

    public function test_measurements_feed_the_timeline_and_are_validated(): void
    {
        $token = $this->account();
        $plant = $this->plant($token, 'tomato', 20);
        $this->withToken($token)->postJson('/api/plants/'.$plant.'/journal', ['kind' => 'measurement', 'value' => 25])->assertCreated()->assertJsonPath('body', 'Height 25 cm')->assertJsonPath('value', 25);
        $this->withToken($token)->postJson('/api/plants/'.$plant.'/journal', ['kind' => 'measurement', 'value' => 31.5, 'body' => 'After pruning'])->assertCreated()->assertJsonPath('body', 'After pruning');
        $this->withToken($token)->postJson('/api/plants/'.$plant.'/journal', ['kind' => 'measurement'])->assertUnprocessable()->assertJsonValidationErrors('value');
        $this->withToken($token)->postJson('/api/plants/'.$plant.'/journal', ['kind' => 'measurement', 'value' => 0])->assertUnprocessable();
        $this->withToken($token)->postJson('/api/plants/'.$plant.'/journal', ['kind' => 'measurement', 'value' => 5000])->assertUnprocessable();
        $this->withToken($token)->postJson('/api/plants/'.$plant.'/journal', ['kind' => 'note', 'body' => ''])->assertUnprocessable()->assertJsonValidationErrors('body');
        $items = collect($this->withToken($token)->getJson('/api/plants/'.$plant.'/journal')->json('items'));
        $this->assertEquals([25.0, 31.5], $items->where('type', 'measurement')->pluck('value')->sort()->values()->all());
    }

    public function test_lifecycle_is_private_and_needs_a_session(): void
    {
        $token = $this->account();
        $plant = $this->plant($token, 'basil', 10);
        $other = $this->account('other@example.com');
        $this->withToken($other)->getJson('/api/plants/'.$plant.'/lifecycle')->assertNotFound();
        $this->flushHeaders();
        $this->getJson('/api/plants/'.$plant.'/lifecycle')->assertUnauthorized();
    }
}
