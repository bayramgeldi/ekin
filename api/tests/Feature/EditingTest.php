<?php

namespace Tests\Feature;

use App\Models\CareTask;
use App\Models\EventAction;
use App\Models\Plant;
use App\Models\Space;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class EditingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
    }

    private function account(string $email = 'edit@example.com'): string
    {
        return $this->postJson('/api/register', ['name' => 'G', 'email' => $email, 'password' => 'a-long-password'])->assertCreated()->json('token');
    }

    private function space(string $token, array $extra = []): int
    {
        return $this->withToken($token)->postJson('/api/spaces', array_merge([
            'name' => 'Pot', 'kind' => 'pot', 'exposure' => 'sun', 'indoors' => true, 'drainage' => true,
            'timezone' => 'UTC', 'volume_litres' => 10,
        ], $extra))->assertCreated()->json('id');
    }

    private function plant(string $token, int $space, string $species = 'basil'): array
    {
        return $this->withToken($token)->postJson('/api/plants', ['space_id' => $space, 'name' => 'Basil', 'species' => $species, 'planted_at' => now()->subDays(5)->toDateString()])->assertCreated()->json();
    }

    public function test_plant_details_can_be_edited_and_care_is_replanned_only_when_it_matters(): void
    {
        $token = $this->account();
        $space = $this->space($token);
        $plant = $this->plant($token, $space);
        $taskId = $plant['tasks'][0]['id'];
        $this->withToken($token)->postJson('/api/tasks/'.$taskId.'/complete')->assertOk();
        $open = CareTask::whereNull('completed_at')->where('plant_id', $plant['id'])->firstOrFail();

        $this->withToken($token)->patchJson('/api/plants/'.$plant['id'], ['name' => 'Windowsill basil', 'notes' => 'Yellow tip'])->assertOk()->assertJsonPath('name', 'Windowsill basil');
        $this->assertSame($open->id, CareTask::whereNull('completed_at')->where('plant_id', $plant['id'])->value('id'), 'renaming keeps the scheduled check');

        $this->withToken($token)->patchJson('/api/plants/'.$plant['id'], ['species' => 'aloe'])->assertOk()->assertJsonPath('species', 'aloe');
        $replanned = CareTask::whereNull('completed_at')->where('plant_id', $plant['id'])->get();
        $this->assertCount(1, $replanned);
        $this->assertNotSame($open->id, $replanned[0]->id);
        $this->assertSame(1, CareTask::whereNotNull('completed_at')->where('plant_id', $plant['id'])->count(), 'completed history is kept');
        $this->assertTrue($replanned[0]->due_at->gt(now()->addDays(10)), 'aloe is checked about every two weeks');

        $this->withToken($token)->patchJson('/api/plants/'.$plant['id'], ['planted_at' => now()->addDays(3)->toDateString()])->assertUnprocessable()->assertJsonValidationErrors('planted_at');
        $this->withToken($token)->patchJson('/api/plants/'.$plant['id'], ['species' => 'unknown'])->assertUnprocessable();
        $this->withToken($token)->patchJson('/api/plants/'.$plant['id'], ['name' => ''])->assertUnprocessable();

        $second = $this->space($token, ['name' => 'Window', 'volume_litres' => 2]);
        $this->withToken($token)->patchJson('/api/plants/'.$plant['id'], ['space_id' => $second])->assertOk();
        $this->assertSame($second, Plant::findOrFail($plant['id'])->space_id);
        $this->assertSame(1, CareTask::whereNull('completed_at')->where('plant_id', $plant['id'])->count());
    }

    public function test_other_users_cannot_edit_move_or_delete_plants_and_spaces(): void
    {
        $token = $this->account();
        $space = $this->space($token);
        $plant = $this->plant($token, $space);
        $other = $this->account('other@example.com');
        $theirs = $this->space($other);
        $this->withToken($other)->patchJson('/api/plants/'.$plant['id'], ['name' => 'Mine now'])->assertNotFound();
        $this->withToken($other)->deleteJson('/api/plants/'.$plant['id'])->assertNotFound();
        $this->withToken($other)->patchJson('/api/spaces/'.$space, ['name' => 'Mine now'])->assertNotFound();
        $this->withToken($token)->patchJson('/api/plants/'.$plant['id'], ['space_id' => $theirs])->assertNotFound();
        $this->assertSame($space, Plant::findOrFail($plant['id'])->space_id);
        $this->flushHeaders();
        $this->patchJson('/api/plants/'.$plant['id'], ['name' => 'x'])->assertUnauthorized();
    }

    public function test_deleting_is_undoable_for_30_days_then_removes_everything(): void
    {
        $token = $this->account();
        $space = $this->space($token);
        $plant = $this->plant($token, $space);
        EventAction::create(['plant_id' => $plant['id'], 'event_key' => 'm-1', 'event_date' => now()->toDateString(), 'action' => 'done']);

        $this->withToken($token)->deleteJson('/api/plants/'.$plant['id'])->assertNoContent();
        $this->assertSame(0, Plant::count(), 'a deleted plant disappears from normal queries');
        $this->assertSame(1, Plant::onlyTrashed()->count(), 'but is kept so it can be restored');
        $this->withToken($token)->getJson('/api/garden')->assertJsonCount(0, 'spaces.0.plants');
        $this->assertSame([], $this->withToken($token)->getJson('/api/events')->json('events'));
        $this->withToken($token)->deleteJson('/api/plants/'.$plant['id'])->assertNotFound();
        $this->withToken($token)->getJson('/api/plants/'.$plant['id'].'/events')->assertNotFound();

        $this->withToken($token)->postJson('/api/plants/'.$plant['id'].'/restore')->assertOk()->assertJsonPath('name', 'Basil');
        $this->assertSame(1, Plant::count());
        $this->withToken($token)->getJson('/api/garden')->assertJsonCount(1, 'spaces.0.plants');
        $this->withToken($token)->getJson('/api/plants/'.$plant['id'].'/events')->assertOk();
        $this->assertDatabaseCount('care_tasks', 1);
        $this->assertDatabaseCount('event_actions', 1);

        $this->withToken($token)->deleteJson('/api/spaces/'.$space)->assertNoContent();
        $this->withToken($token)->getJson('/api/garden')->assertJsonCount(0, 'spaces');
        $this->withToken($token)->getJson('/api/plants/'.$plant['id'].'/events')->assertNotFound();
        $this->withToken($token)->postJson('/api/spaces/'.$space.'/restore')->assertOk();
        $this->withToken($token)->getJson('/api/garden')->assertJsonCount(1, 'spaces')->assertJsonCount(1, 'spaces.0.plants');

        // After 30 days the housekeeping command removes deleted items for good, with their tasks and event actions.
        $this->withToken($token)->deleteJson('/api/plants/'.$plant['id'])->assertNoContent();
        Plant::onlyTrashed()->update(['deleted_at' => now()->subDays(31)]);
        $this->artisan('ekin:prune-tokens')->assertSuccessful();
        $this->assertSame(0, Plant::withTrashed()->count());
        $this->assertDatabaseCount('care_tasks', 0);
        $this->assertDatabaseCount('event_actions', 0);
        $this->withToken($token)->postJson('/api/plants/'.$plant['id'].'/restore')->assertNotFound();

        $this->withToken($token)->deleteJson('/api/spaces/'.$space)->assertNoContent();
        Space::onlyTrashed()->update(['deleted_at' => now()->subDays(31)]);
        $this->artisan('ekin:prune-tokens')->assertSuccessful();
        $this->assertSame(0, Space::withTrashed()->count());
    }

    public function test_only_the_right_people_can_undo_a_delete(): void
    {
        $token = $this->account();
        $space = $this->space($token);
        $plant = $this->plant($token, $space);
        $this->withToken($token)->deleteJson('/api/plants/'.$plant['id'])->assertNoContent();
        $this->withToken($token)->deleteJson('/api/spaces/'.$space)->assertNoContent();
        $other = $this->account('other@example.com');
        $this->withToken($other)->postJson('/api/plants/'.$plant['id'].'/restore')->assertNotFound();
        $this->withToken($other)->postJson('/api/spaces/'.$space.'/restore')->assertNotFound();
        $this->flushHeaders();
        $this->postJson('/api/spaces/'.$space.'/restore')->assertUnauthorized();
    }

    public function test_space_edits_validate_the_whole_space_and_replan_care_when_conditions_change(): void
    {
        $token = $this->account();
        $space = $this->space($token);
        $plant = $this->plant($token, $space);
        $task = CareTask::where('plant_id', $plant['id'])->firstOrFail();

        $this->withToken($token)->patchJson('/api/spaces/'.$space, ['name' => 'Kitchen'])->assertOk()->assertJsonPath('name', 'Kitchen');
        $this->assertSame($task->id, CareTask::whereNull('completed_at')->where('plant_id', $plant['id'])->value('id'), 'a rename keeps the scheduled check');

        $this->withToken($token)->patchJson('/api/spaces/'.$space, ['volume_litres' => 2])->assertOk();
        $this->assertNotSame($task->id, CareTask::whereNull('completed_at')->where('plant_id', $plant['id'])->value('id'), 'a smaller pot replans the check');

        $this->withToken($token)->patchJson('/api/spaces/'.$space, ['indoors' => false])->assertUnprocessable()->assertJsonValidationErrors(['latitude', 'longitude']);
        $this->withToken($token)->patchJson('/api/spaces/'.$space, ['indoors' => false, 'latitude' => 41, 'longitude' => 29])->assertOk()->assertJsonPath('indoors', false);
        $this->withToken($token)->patchJson('/api/spaces/'.$space, ['exposure' => 'moon'])->assertUnprocessable();
        $this->withToken($token)->patchJson('/api/spaces/'.$space, ['kind' => 'plot'])->assertUnprocessable()->assertJsonValidationErrors('polygon');
        $this->withToken($token)->patchJson('/api/spaces/'.$space, ['kind' => 'plot', 'polygon' => [[41, 29], [41.001, 29], [41.001, 29.001]]])->assertOk()
            ->assertJsonPath('kind', 'plot')->assertJsonPath('volume_litres', null);
        $this->withToken($token)->patchJson('/api/spaces/'.$space, ['kind' => 'pot', 'volume_litres' => 12])->assertOk()->assertJsonPath('polygon', null)->assertJsonPath('volume_litres', 12);
        $this->assertSame(1, Space::count());
    }
}
