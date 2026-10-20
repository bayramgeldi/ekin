<?php

namespace Tests\Feature;

use App\Models\CareTask;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class JournalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
    }

    private function account(string $email = 'journal@example.com'): string
    {
        return $this->postJson('/api/register', ['name' => 'Grower '.$email, 'email' => $email, 'password' => 'a-long-password'])->assertCreated()->json('token');
    }

    private function plant(string $token): int
    {
        $space = $this->withToken($token)->postJson('/api/spaces', ['name' => 'Pot', 'kind' => 'pot', 'exposure' => 'sun', 'indoors' => true, 'drainage' => true, 'timezone' => 'UTC', 'volume_litres' => 10])->assertCreated()->json('id');

        return $this->withToken($token)->postJson('/api/plants', ['space_id' => $space, 'name' => 'Basil', 'species' => 'basil', 'planted_at' => now()->subDays(4)->toDateString()])->assertCreated()->json('id');
    }

    public function test_timeline_combines_planting_checks_notes_and_harvests_newest_first(): void
    {
        $token = $this->account();
        $plant = $this->plant($token);
        $task = CareTask::where('plant_id', $plant)->firstOrFail();
        $this->withToken($token)->postJson('/api/tasks/'.$task->id.'/complete', ['soil' => 'wet'])->assertOk();
        $this->withToken($token)->postJson('/api/plants/'.$plant.'/journal', ['kind' => 'note', 'body' => 'Moved to a brighter window', 'entry_date' => now()->subDays(2)->toDateString()])->assertCreated()->assertJsonPath('type', 'note');
        $this->withToken($token)->postJson('/api/plants/'.$plant.'/journal', ['kind' => 'harvest', 'body' => 'About 20 leaves'])->assertCreated()->assertJsonPath('type', 'harvest')->assertJsonPath('deletable', true);

        $items = $this->withToken($token)->getJson('/api/plants/'.$plant.'/journal')->assertOk()->json('items');
        $this->assertSame(['planted', 'note'], [array_pop($items)['type'], $items[count($items) - 1]['type']]);
        $dates = array_column($items, 'date');
        $sorted = $dates;
        rsort($sorted);
        $this->assertSame($sorted, $dates, 'newest first');
        $byType = collect($items)->groupBy('type');
        $this->assertSame('Soil was still wet', $byType['check'][0]['body']);
        $this->assertSame('Grower journal@example.com', $byType['check'][0]['by']);
        $this->assertSame('About 20 leaves', $byType['harvest'][0]['body']);
    }

    public function test_entries_are_validated_and_cannot_be_future_dated(): void
    {
        $token = $this->account();
        $plant = $this->plant($token);
        $this->withToken($token)->postJson('/api/plants/'.$plant.'/journal', ['kind' => 'diary', 'body' => 'x'])->assertUnprocessable();
        $this->withToken($token)->postJson('/api/plants/'.$plant.'/journal', ['kind' => 'note', 'body' => ''])->assertUnprocessable();
        $this->withToken($token)->postJson('/api/plants/'.$plant.'/journal', ['kind' => 'note', 'body' => str_repeat('a', 1001)])->assertUnprocessable();
        $this->withToken($token)->postJson('/api/plants/'.$plant.'/journal', ['kind' => 'note', 'body' => 'Tomorrow', 'entry_date' => now()->addDays(2)->toDateString()])->assertUnprocessable()->assertJsonValidationErrors('entry_date');
    }

    public function test_only_the_owner_can_read_write_or_delete_entries(): void
    {
        $token = $this->account();
        $plant = $this->plant($token);
        $id = (int) substr($this->withToken($token)->postJson('/api/plants/'.$plant.'/journal', ['kind' => 'note', 'body' => 'Private'])->json('id'), 2);
        $other = $this->account('other@example.com');
        $this->withToken($other)->getJson('/api/plants/'.$plant.'/journal')->assertNotFound();
        $this->withToken($other)->postJson('/api/plants/'.$plant.'/journal', ['kind' => 'note', 'body' => 'Intruder'])->assertNotFound();
        $this->withToken($other)->deleteJson('/api/journal/'.$id)->assertNotFound();
        $this->flushHeaders();
        $this->getJson('/api/plants/'.$plant.'/journal')->assertUnauthorized();
        $this->withToken($token)->deleteJson('/api/journal/'.$id)->assertNoContent();
        $this->assertDatabaseCount('journal_entries', 0);
    }

    public function test_catalogue_includes_companion_hints_with_valid_crop_ids(): void
    {
        $token = $this->account();
        $catalogue = $this->withToken($token)->getJson('/api/catalogue')->assertOk()->json();
        $this->assertSame(['tomato', 'pepper', 'eggplant'], $catalogue['basil']['companions']['good']);
        $this->assertSame(['good' => [], 'avoid' => []], $catalogue['monstera']['companions']);
        foreach ($catalogue as $id => $species) {
            foreach (['good', 'avoid'] as $kind) {
                foreach ($species['companions'][$kind] as $other) {
                    $this->assertArrayHasKey($other, $catalogue, "$id lists unknown companion $other");
                }
            }
            $this->assertSame([], array_intersect($species['companions']['good'], $species['companions']['avoid']), "$id lists the same crop as good and bad");
        }
    }
}
