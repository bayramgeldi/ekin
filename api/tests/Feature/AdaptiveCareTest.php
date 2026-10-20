<?php

namespace Tests\Feature;

use App\Models\CareTask;
use App\Models\Plant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AdaptiveCareTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
    }

    private function plant(array $space = []): array
    {
        $token = $this->postJson('/api/register', ['name' => 'G', 'email' => 'adapt@example.com', 'password' => 'a-long-password'])->assertCreated()->json('token');
        $spaceId = $this->withToken($token)->postJson('/api/spaces', array_merge(['name' => 'Pot', 'kind' => 'pot', 'exposure' => 'sun', 'indoors' => true, 'drainage' => true, 'timezone' => 'UTC', 'volume_litres' => 10], $space))->assertCreated()->json('id');
        $plant = $this->withToken($token)->postJson('/api/plants', ['space_id' => $spaceId, 'name' => 'Basil', 'species' => 'basil', 'planted_at' => now()->toDateString()])->assertCreated()->json();

        return [$token, $plant['id']];
    }

    private function openTask(int $plant): CareTask
    {
        return CareTask::where('plant_id', $plant)->whereNull('completed_at')->firstOrFail();
    }

    private function complete(string $token, int $plant, ?string $soil): void
    {
        $this->withToken($token)->postJson('/api/tasks/'.$this->openTask($plant)->id.'/complete', $soil ? ['soil' => $soil] : [])->assertOk();
    }

    private function interval(string $token, int $plant): int
    {
        return $this->withToken($token)->getJson('/api/plants/'.$plant.'/advice')->assertOk()->json('interval_days');
    }

    public function test_wet_soil_lengthens_the_interval_and_is_explained(): void
    {
        [$token, $plant] = $this->plant();
        $this->assertSame(2, $this->interval($token, $plant));
        $this->complete($token, $plant, 'wet');
        $this->assertSame(1, Plant::findOrFail($plant)->interval_adjust);
        $advice = $this->withToken($token)->getJson('/api/plants/'.$plant.'/advice')->assertOk();
        $this->assertSame(3, $advice->json('interval_days'));
        $factors = $advice->json('factors');
        $this->assertSame('Basil baseline', $factors[0]['label']);
        $this->assertSame(2, $factors[0]['days']);
        $last = end($factors);
        $this->assertSame('Your soil observations', $last['label']);
        $this->assertSame(1, $last['change']);
        $this->assertSame(3, $last['days']);
        $this->assertStringContainsString('still damp', $advice->json('instruction'));
        $completed = CareTask::where('plant_id', $plant)->whereNotNull('completed_at')->firstOrFail();
        $this->assertSame('wet', $completed->observation);
        $this->assertSame(User::firstOrFail()->id, $completed->completed_by);
    }

    public function test_dry_soil_shortens_the_interval_only_after_two_in_a_row(): void
    {
        [$token, $plant] = $this->plant();
        $this->complete($token, $plant, 'dry');
        $this->assertSame(0, Plant::findOrFail($plant)->interval_adjust, 'one dry check is the expected result');
        $this->complete($token, $plant, 'dry');
        $this->assertSame(-1, Plant::findOrFail($plant)->interval_adjust, 'two dry checks in a row mean it dries faster than the rules assume');
        $this->assertSame(1, $this->interval($token, $plant), 'never below one day');
        $this->complete($token, $plant, 'damp');
        $this->assertSame(-1, Plant::findOrFail($plant)->interval_adjust, 'damp changes nothing');
        $this->complete($token, $plant, 'dry');
        $this->assertSame(-1, Plant::findOrFail($plant)->interval_adjust, 'a damp check breaks the dry streak');
    }

    public function test_adjustments_are_bounded_and_answers_are_validated(): void
    {
        [$token, $plant] = $this->plant();
        for ($i = 0; $i < 10; $i++) {
            $this->complete($token, $plant, 'wet');
        }
        $this->assertSame(7, Plant::findOrFail($plant)->interval_adjust);
        $this->assertSame(9, $this->interval($token, $plant));
        $this->withToken($token)->postJson('/api/tasks/'.$this->openTask($plant)->id.'/complete', ['soil' => 'soggy'])->assertUnprocessable();
        $this->complete($token, $plant, null);
        $this->assertSame(7, Plant::findOrFail($plant)->interval_adjust, 'skipping the question leaves the schedule alone');
    }

    public function test_factors_list_each_reason_for_the_interval(): void
    {
        [$token, $plant] = $this->plant(['volume_litres' => 2]);
        $advice = $this->withToken($token)->getJson('/api/plants/'.$plant.'/advice')->assertOk();
        $this->assertSame(1, $advice->json('interval_days'));
        $this->assertSame(['Basil baseline', 'Small pot (under 5 L) dries faster'], array_column($advice->json('factors'), 'label'));
        $this->assertSame([null, -1], array_column($advice->json('factors'), 'change'));
    }

    public function test_changing_the_species_keeps_the_learned_adjustment_but_it_is_applied_to_the_new_baseline(): void
    {
        [$token, $plant] = $this->plant();
        $this->complete($token, $plant, 'wet');
        $this->withToken($token)->patchJson('/api/plants/'.$plant, ['species' => 'aloe'])->assertOk();
        $this->assertSame(15, $this->interval($token, $plant), 'aloe baseline 14 days plus the learned day');
    }
}
