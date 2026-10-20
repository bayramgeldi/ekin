<?php

namespace Tests\Feature;

use App\Models\CareTask;
use App\Models\JournalEntry;
use App\Models\Plant;
use App\Models\PushToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ArchiveTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['garden.ai_base_url' => 'http://lm-studio.test/v1', 'garden.ai_model' => 'm', 'garden.ai_key' => null]);
        Http::preventStrayRequests();
    }

    private function account(string $email = 'arch@example.com'): string
    {
        return $this->postJson('/api/register', ['name' => 'Grower', 'email' => $email, 'password' => 'a-long-password'])->assertCreated()->json('token');
    }

    private function space(string $token, array $extra = []): int
    {
        return $this->withToken($token)->postJson('/api/spaces', array_merge(['name' => 'Balcony', 'kind' => 'pot', 'exposure' => 'sun', 'indoors' => true, 'drainage' => true, 'timezone' => 'UTC', 'volume_litres' => 10], $extra))->assertCreated()->json('id');
    }

    private function plant(string $token, int $space, int $ageDays = 50, string $species = 'basil'): int
    {
        return $this->withToken($token)->postJson('/api/plants', ['space_id' => $space, 'name' => ucfirst($species), 'species' => $species, 'planted_at' => now()->subDays($ageDays)->toDateString()])->assertCreated()->json('id');
    }

    /** Give a plant a history: completed checks with soil observations, harvests and measurements. */
    private function history(int $plant, array $soil = ['wet', 'wet', 'wet', 'dry'], ?int $firstHarvestDay = 41): void
    {
        foreach ($soil as $i => $observation) {
            CareTask::create(['plant_id' => $plant, 'kind' => 'moisture_check', 'instruction' => 'Check', 'due_at' => now()->subDays(40 - $i * 3), 'completed_at' => now()->subDays(40 - $i * 3), 'observation' => $observation]);
        }
        $planted = Plant::findOrFail($plant)->planted_at;
        if ($firstHarvestDay !== null) {
            JournalEntry::create(['plant_id' => $plant, 'kind' => 'harvest', 'body' => 'First leaves', 'entry_date' => \Carbon\CarbonImmutable::parse(substr($planted, 0, 10))->addDays($firstHarvestDay)->toDateString()]);
            JournalEntry::create(['plant_id' => $plant, 'kind' => 'harvest', 'body' => 'More leaves', 'entry_date' => \Carbon\CarbonImmutable::parse(substr($planted, 0, 10))->addDays($firstHarvestDay + 5)->toDateString()]);
        }
        JournalEntry::create(['plant_id' => $plant, 'kind' => 'measurement', 'body' => 'Height 10 cm', 'value' => 10, 'entry_date' => now()->subDays(30)->toDateString()]);
        JournalEntry::create(['plant_id' => $plant, 'kind' => 'measurement', 'body' => 'Height 24 cm', 'value' => 24, 'entry_date' => now()->subDays(16)->toDateString()]);
    }

    public function test_archiving_removes_a_plant_from_care_while_keeping_its_history(): void
    {
        Http::fake();
        $token = $this->account();
        $space = $this->space($token);
        $plant = $this->plant($token, $space);
        $this->history($plant);
        $this->assertNotEmpty($this->withToken($token)->getJson('/api/events')->json('events'));

        $this->withToken($token)->postJson('/api/plants/'.$plant.'/archive', [])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->withToken($token)->postJson('/api/plants/'.$plant.'/archive', ['reason' => 'exploded'])->assertUnprocessable();
        $this->withToken($token)->postJson('/api/plants/'.$plant.'/archive', ['reason' => 'finished', 'note' => '  Loved the leaves  '])->assertOk()
            ->assertJsonPath('archive_reason', 'finished')->assertJsonPath('archive_note', 'Loved the leaves');

        $this->assertSame(0, CareTask::where('plant_id', $plant)->whereNull('completed_at')->count(), 'open checks are removed');
        $this->assertSame(4, CareTask::where('plant_id', $plant)->whereNotNull('completed_at')->count(), 'completed checks are kept');
        $this->assertSame(2, JournalEntry::where('plant_id', $plant)->where('kind', 'harvest')->count());
        $this->withToken($token)->getJson('/api/garden')->assertJsonCount(0, 'spaces.0.plants')->assertJsonPath('archived_count', 1);
        $this->assertSame([], $this->withToken($token)->getJson('/api/events')->json('events'));
        $this->withToken($token)->getJson('/api/plants/'.$plant.'/events')->assertNotFound();
        $this->withToken($token)->getJson('/api/plants/'.$plant.'/advice')->assertNotFound();
        $this->withToken($token)->postJson('/api/plants/'.$plant.'/symptoms', ['symptom' => 'wilting'])->assertNotFound();
        $this->withToken($token)->postJson('/api/helper', ['plant_id' => $plant, 'question' => 'Hi'])->assertNotFound();
        $this->withToken($token)->postJson('/api/plants/'.$plant.'/journal', ['kind' => 'note', 'body' => 'Late note'])->assertUnprocessable();
        $this->withToken($token)->patchJson('/api/plants/'.$plant, ['name' => 'Renamed'])->assertUnprocessable();
        $this->withToken($token)->postJson('/api/plants/'.$plant.'/archive', ['reason' => 'died'])->assertUnprocessable();
        $this->assertSame(0, $this->withToken($token)->getJson('/api/digest')->json('plants'));
        // The journal is still readable and ends with the archive entry.
        $items = $this->withToken($token)->getJson('/api/plants/'.$plant.'/journal')->assertOk()->json('items');
        $this->assertSame('archived', $items[0]['type']);
        $this->assertSame('Archived (finished)', $items[0]['body']);
    }

    public function test_the_archive_lists_plants_with_facts_and_can_restore_them(): void
    {
        Http::fake();
        $token = $this->account();
        $space = $this->space($token);
        $plant = $this->plant($token, $space);
        $this->history($plant);
        $this->withToken($token)->postJson('/api/plants/'.$plant.'/archive', ['reason' => 'died'])->assertOk();
        $list = $this->withToken($token)->getJson('/api/archive')->assertOk()->assertJsonCount(1, 'plants');
        $row = $list->json('plants.0');
        $this->assertSame($plant, $row['id']);
        $this->assertSame('died', $row['archive_reason']);
        $this->assertSame('Balcony', $row['space_name']);
        $this->assertSame(2, $row['harvests']);
        $this->assertSame(4, $row['checks_done']);
        $this->assertSame(50, $row['days_grown']);

        $tasks = $this->withToken($token)->postJson('/api/plants/'.$plant.'/unarchive')->assertOk()->json('tasks');
        $this->assertCount(1, array_filter($tasks, fn ($t) => $t['completed_at'] === null), 'one fresh open check; the completed history stays');
        $this->assertNull(Plant::findOrFail($plant)->archive_reason);
        $this->withToken($token)->getJson('/api/garden')->assertJsonCount(1, 'spaces.0.plants');
        $this->withToken($token)->getJson('/api/archive')->assertJsonCount(0, 'plants');
        $this->assertSame(1, CareTask::where('plant_id', $plant)->whereNull('completed_at')->count());
        $this->withToken($token)->postJson('/api/plants/'.$plant.'/unarchive')->assertUnprocessable();
    }

    public function test_the_report_turns_logs_into_facts_and_lessons(): void
    {
        Http::fake();
        $token = $this->account();
        $space = $this->space($token);
        $plant = $this->plant($token, $space);
        $this->history($plant);
        $this->withToken($token)->postJson('/api/plants/'.$plant.'/archive', ['reason' => 'died', 'note' => 'Moved it to a shady corner'])->assertOk();
        $r = $this->withToken($token)->getJson('/api/plants/'.$plant.'/history')->assertOk();

        $this->assertTrue($r->json('plant.archived'));
        $this->assertSame('Basil', $r->json('plant.label'));
        $this->assertSame(50, $r->json('stats.days_grown'));
        $this->assertSame(4, $r->json('stats.checks_done'));
        $this->assertSame(['dry' => 1, 'damp' => 0, 'wet' => 3, 'observed' => 4], $r->json('stats.soil'));
        $this->assertSame(2, $r->json('stats.harvests'));
        $this->assertSame(41, $r->json('stats.first_harvest_day'));
        $this->assertSame(30, $r->json('stats.typical_first_harvest_day'));
        $this->assertEquals(['from' => 10, 'to' => 24, 'cm_per_week' => 7], $r->json('stats.growth'));
        $this->assertSame('rules', $r->json('lessons_mode'));
        $text = implode(' | ', $r->json('lessons'));
        $this->assertStringContainsString('still wet at 3 of 4 checks', $text);
        $this->assertStringContainsString('day 41, 11 days later than the usual 30', $text);
        $this->assertStringContainsString('2 harvests', $text);
        $this->assertStringContainsString('grew from 10 cm to 24 cm', $text);
        $this->assertStringContainsString('too much water is the most likely cause', $text);
        $this->assertStringContainsString('Your own note: Moved it to a shady corner', $text);
        $this->assertSame('harvest', $r->json('lifecycle.current.key'), 'the lifecycle is described as of the day it was archived');
    }

    public function test_lessons_are_honest_when_there_is_too_little_to_go_on(): void
    {
        Http::fake();
        $token = $this->account();
        $space = $this->space($token);
        $plant = $this->plant($token, $space, 10);
        $this->withToken($token)->postJson('/api/plants/'.$plant.'/archive', ['reason' => 'removed'])->assertOk();
        $lessons = $this->withToken($token)->getJson('/api/plants/'.$plant.'/history')->json('lessons');
        $this->assertCount(1, $lessons);
        $this->assertStringContainsString('Answer the soil question', $lessons[0]);
        $dry = $this->plant($token, $space, 50);
        $this->history($dry, ['dry', 'dry', 'dry', 'dry', 'damp'], null);
        $this->withToken($token)->postJson('/api/plants/'.$dry.'/archive', ['reason' => 'finished'])->assertOk();
        $text = implode(' ', $this->withToken($token)->getJson('/api/plants/'.$dry.'/history')->json('lessons'));
        $this->assertStringContainsString('dry at 4 of 5 checks', $text);
        $this->assertStringContainsString('No harvest was logged', $text);
        $this->assertStringContainsString('same species in the same space should do well again', $text);
    }

    public function test_active_plants_also_have_a_report(): void
    {
        Http::fake();
        $token = $this->account();
        $space = $this->space($token);
        $plant = $this->plant($token, $space);
        $this->history($plant, ['damp', 'damp', 'wet', 'dry']);
        $r = $this->withToken($token)->getJson('/api/plants/'.$plant.'/history')->assertOk();
        $this->assertFalse($r->json('plant.archived'));
        $this->assertStringContainsString('mixed', implode(' ', $r->json('lessons')));
    }

    public function test_ai_may_rewrite_the_lessons_but_unusable_answers_fall_back(): void
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class); // this test makes more calls than the per-minute limit allows
        $token = $this->account();
        $space = $this->space($token);
        $plant = $this->plant($token, $space);
        $this->history($plant);
        Http::fake();
        $this->withToken($token)->postJson('/api/plants/'.$plant.'/archive', ['reason' => 'finished'])->assertOk();
        $rules = $this->withToken($token)->getJson('/api/plants/'.$plant.'/history')->json('lessons');

        Http::swap(new \Illuminate\Http\Client\Factory()); Http::preventStrayRequests();
        Http::fake(['lm-studio.test/*' => Http::response(['choices' => [['message' => ['content' => json_encode(['lessons' => ['Space your checks out.', 'Pick basil earlier next time.']])]]]])]);
        $ai = $this->withToken($token)->postJson('/api/plants/'.$plant.'/history/lessons')->assertOk();
        $this->assertSame('ai', $ai->json('lessons_mode'));
        $this->assertSame(['Space your checks out.', 'Pick basil earlier next time.'], $ai->json('lessons'));
        Http::assertSent(function ($request) {
            $context = json_decode($request['messages'][1]['content'], true);

            return $context['plant']['species'] === 'basil' && isset($context['lessons'], $context['facts']['soil']) && ! isset($context['space']) && ! str_contains(json_encode($context), '@');
        });

        foreach ([json_encode(['lessons' => []]), json_encode(['lessons' => array_fill(0, 5, 'Too many')]), json_encode(['lessons' => [str_repeat('a', 221)]]), json_encode(['lessons' => ['<think>x</think>']]), json_encode(['lessons' => 'text']), 'not json'] as $content) {
            Http::swap(new \Illuminate\Http\Client\Factory()); Http::preventStrayRequests();
            Http::fake(['lm-studio.test/*' => Http::response(['choices' => [['message' => ['content' => $content]]]])]);
            $r = $this->withToken($token)->postJson('/api/plants/'.$plant.'/history/lessons')->assertOk();
            $this->assertSame('rules', $r->json('lessons_mode'));
            $this->assertSame($rules, $r->json('lessons'));
        }
        Http::swap(new \Illuminate\Http\Client\Factory()); Http::preventStrayRequests();
        Http::fake(['lm-studio.test/*' => Http::response([], 503)]);
        $this->withToken($token)->postJson('/api/plants/'.$plant.'/history/lessons')->assertOk()->assertJsonPath('lessons_mode', 'rules');
    }

    public function test_insights_summarise_what_each_species_taught_across_archived_plants(): void
    {
        Http::fake();
        $token = $this->account();
        $space = $this->space($token);
        $first = $this->plant($token, $space);
        $this->history($first, ['wet', 'wet', 'dry', 'wet'], 40);
        $this->withToken($token)->postJson('/api/plants/'.$first.'/archive', ['reason' => 'finished'])->assertOk();
        $second = $this->plant($token, $space);
        $this->history($second, ['wet', 'wet', 'wet', 'damp'], 50);
        $this->withToken($token)->postJson('/api/plants/'.$second.'/archive', ['reason' => 'died'])->assertOk();
        $active = $this->plant($token, $space, 5, 'lettuce');
        $this->assertNotNull($active);

        $r = $this->withToken($token)->getJson('/api/history/insights')->assertOk();
        $this->assertSame(2, $r->json('archived_plants'));
        $this->assertCount(1, $r->json('species'), 'active plants are not part of the history');
        $basil = $r->json('species.0');
        $this->assertSame('basil', $basil['species']);
        $this->assertSame(2, $basil['plants']);
        $this->assertSame(1, $basil['finished']);
        $this->assertSame(1, $basil['died']);
        $this->assertSame(45, $basil['avg_first_harvest_day']);
        $this->assertSame(30, $basil['typical_first_harvest_day']);
        $notes = implode(' ', $basil['notes']);
        $this->assertStringContainsString('first harvest came on day 45', $notes);
        $this->assertStringContainsString('often still wet', $notes);
        $this->assertStringContainsString('1 did not survive', $notes);
    }

    public function test_a_replacement_plant_inherits_what_the_last_one_learned(): void
    {
        Http::fake();
        $token = $this->account();
        $space = $this->space($token);
        $other = $this->space($token);
        $old = $this->plant($token, $space);
        Plant::whereKey($old)->update(['interval_adjust' => 2]);
        $this->withToken($token)->postJson('/api/plants/'.$old.'/archive', ['reason' => 'finished'])->assertOk();

        $again = $this->plant($token, $space);
        $this->assertSame(2, Plant::findOrFail($again)->interval_adjust, 'same species in the same space');
        $this->assertSame(2 + 2, $this->withToken($token)->getJson('/api/plants/'.$again.'/advice')->json('interval_days'), 'the basil baseline of 2 days plus the learned 2');
        $this->assertContains('Your soil observations', array_column($this->withToken($token)->getJson('/api/plants/'.$again.'/advice')->json('factors'), 'label'));
        $this->assertSame(0, Plant::findOrFail($this->plant($token, $other))->interval_adjust, 'a different space starts fresh');
        $this->assertSame(0, Plant::findOrFail($this->plant($token, $space, 5, 'lettuce'))->interval_adjust, 'a different species starts fresh');
    }

    public function test_archived_plants_get_no_push_reminders_and_the_export_keeps_them(): void
    {
        Http::fake(['exp.host/*' => Http::response(['data' => []])]);
        $token = $this->account();
        $this->withToken($token)->patchJson('/api/me', ['reminder_hour' => 0])->assertOk();
        $space = $this->space($token);
        $plant = $this->plant($token, $space, 30);
        $this->history($plant);
        PushToken::create(['user_id' => \App\Models\User::firstOrFail()->id, 'token' => 'ExponentPushToken[archiveTestToken1]', 'platform' => 'ios']);
        $this->withToken($token)->postJson('/api/plants/'.$plant.'/archive', ['reason' => 'finished'])->assertOk();
        CareTask::create(['plant_id' => $plant, 'kind' => 'moisture_check', 'instruction' => 'Stray', 'due_at' => now()->subHour()]);
        $this->artisan('ekin:send-reminders')->assertSuccessful();
        $sent = collect(Http::recorded())->filter(fn ($pair) => str_contains($pair[0]->url(), 'exp.host'));
        $this->assertCount(0, $sent, 'nothing is pushed for an archived plant');

        $export = $this->withToken($token)->getJson('/api/account/export')->assertOk();
        $this->assertSame('Basil', $export->json('spaces.0.plants.0.name'));
        $this->assertNotNull($export->json('spaces.0.plants.0.archived_at'));
        $this->assertNotEmpty($export->json('spaces.0.plants.0.journal'), 'journal entries are part of the export');
    }

    public function test_archive_access_follows_space_sharing_and_ownership(): void
    {
        Http::fake();
        $owner = $this->account();
        $space = $this->space($owner);
        $plant = $this->plant($owner, $space);
        $stranger = $this->account('stranger@example.com');
        $this->withToken($stranger)->postJson('/api/plants/'.$plant.'/archive', ['reason' => 'finished'])->assertNotFound();
        $this->withToken($stranger)->getJson('/api/plants/'.$plant.'/history')->assertNotFound();
        $this->withToken($stranger)->postJson('/api/plants/'.$plant.'/history/lessons')->assertNotFound();
        $this->withToken($stranger)->postJson('/api/plants/'.$plant.'/unarchive')->assertNotFound();

        $member = $this->account('member@example.com');
        $code = $this->withToken($owner)->postJson('/api/spaces/'.$space.'/invites')->json('code');
        $this->withToken($member)->postJson('/api/invites/redeem', ['code' => $code])->assertOk();
        $this->withToken($member)->postJson('/api/plants/'.$plant.'/archive', ['reason' => 'finished'])->assertOk();
        $this->withToken($owner)->getJson('/api/archive')->assertJsonCount(1, 'plants');
        $this->withToken($member)->getJson('/api/archive')->assertJsonCount(1, 'plants');
        $this->withToken($stranger)->getJson('/api/archive')->assertJsonCount(0, 'plants');
        $this->withToken($stranger)->getJson('/api/history/insights')->assertJsonPath('archived_plants', 0);
        $this->flushHeaders();
        $this->getJson('/api/archive')->assertUnauthorized();
    }

    public function test_changing_a_space_does_not_revive_archived_plants(): void
    {
        Http::fake();
        $token = $this->account();
        $space = $this->space($token);
        $plant = $this->plant($token, $space);
        $this->withToken($token)->postJson('/api/plants/'.$plant.'/archive', ['reason' => 'finished'])->assertOk();
        $this->withToken($token)->patchJson('/api/spaces/'.$space, ['volume_litres' => 2])->assertOk();
        $this->assertSame(0, CareTask::where('plant_id', $plant)->whereNull('completed_at')->count());
    }
}
