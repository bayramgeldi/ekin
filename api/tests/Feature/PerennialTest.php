<?php

namespace Tests\Feature;

use App\Models\PushToken;
use App\Models\User;
use App\Services\SeasonService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PerennialTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
    }

    private function account(string $email = 'tree@example.com'): string
    {
        $token = $this->postJson('/api/register', ['name' => 'Grower', 'email' => $email, 'password' => 'a-long-password'])->assertCreated()->json('token');
        \Illuminate\Support\Facades\DB::table('api_tokens')->update(['expires_at' => '2100-01-01 00:00:00']);

        return $token;
    }

    /** A large in-ground bed (not a small pot) with coordinates so the hemisphere is known. */
    private function orchard(string $token, float $latitude = 41.0, bool $indoors = true): int
    {
        return $this->withToken($token)->postJson('/api/spaces', ['name' => 'Orchard', 'kind' => 'plot', 'exposure' => 'sun', 'indoors' => $indoors, 'drainage' => true, 'timezone' => 'UTC',
            'latitude' => $latitude, 'longitude' => 29, 'polygon' => [[1, 1], [1, 2], [2, 2]]])->assertCreated()->json('id');
    }

    private function tree(string $token, int $space, string $species, int $daysAgo, ?int $ageAtPlanting = null): int
    {
        $body = ['space_id' => $space, 'name' => ucfirst($species), 'species' => $species, 'planted_at' => now()->subDays($daysAgo)->toDateString()];
        if ($ageAtPlanting !== null) {
            $body['age_at_planting'] = $ageAtPlanting;
        }

        return $this->withToken($token)->postJson('/api/plants', $body)->assertCreated()->json('id');
    }

    private function life(string $token, int $plant)
    {
        return $this->withToken($token)->getJson('/api/plants/'.$plant.'/lifecycle')->assertOk();
    }

    private function events(string $token, int $plant): array
    {
        return $this->withToken($token)->getJson('/api/plants/'.$plant.'/events')->assertOk()->json('events');
    }

    private function titles(array $events): array
    {
        return array_column($events, 'title');
    }

    public function test_the_perennial_configuration_is_complete_and_consistent(): void
    {
        $seasons = app(SeasonService::class);
        $this->assertCount(15, config('perennials.species'));
        foreach (config('perennials.species') as $id => $def) {
            $this->assertContains($def['type'], ['tree', 'shrub', 'vine'], $id);
            foreach (['label', 'days', 'tip', 'first_fruit_years', 'mature_years', 'frost_min_c', 'phases', 'tasks'] as $key) {
                $this->assertArrayHasKey($key, $def, "$id is missing $key");
            }
            $this->assertGreaterThanOrEqual($def['first_fruit_years'][1], $def['mature_years'], "$id matures before its last first-fruit year");
            $months = collect($def['phases'])->flatten()->sort()->values()->all();
            $this->assertSame(range(1, 12), $months, "$id phases must cover every month exactly once");
            foreach (array_keys($def['phases']) as $phase) {
                $this->assertArrayHasKey($phase, config('perennials.phases_meta'), "$id uses unknown phase $phase");
            }
            foreach ($def['tasks'] as $task) {
                $this->assertArrayHasKey($task, config('perennials.tasks'), "$id uses unknown task $task");
                $this->assertNotEmpty($seasons->taskMonths($id, $task, 'north'), "$id task $task never happens");
                $this->assertSame(count($seasons->taskMonths($id, $task, 'north')), count($seasons->taskMonths($id, $task, 'south')));
            }
            $this->assertArrayHasKey($id, config('garden.species'));
        }
        // Month shifting for the Southern Hemisphere is a half-year rotation and stays a valid partition.
        $this->assertSame([3, 4], $seasons->phaseMonths('apple', 'south')['harvest']);
        $this->assertSame([6, 7, 8], $seasons->phaseMonths('apple', 'south')['dormant']);
    }

    public function test_the_catalogue_groups_every_species_by_type(): void
    {
        $token = $this->account();
        $catalogue = $this->withToken($token)->getJson('/api/catalogue')->assertOk()->json();
        $this->assertSame('tree', $catalogue['apple']['type']);
        $this->assertSame('vine', $catalogue['grapevine']['type']);
        $this->assertSame('shrub', $catalogue['blueberry']['type']);
        $this->assertSame('annual', $catalogue['tomato']['type']);
        $this->assertSame('houseplant', $catalogue['monstera']['type']);
        $this->assertSame('Apple tree', $catalogue['apple']['label']);
        $this->assertSame(['good' => [], 'avoid' => []], $catalogue['apple']['companions']);
        $this->assertCount(35, $catalogue);
    }

    public function test_age_when_planted_is_optional_validated_and_editable(): void
    {
        $token = $this->account();
        $space = $this->orchard($token);
        $base = ['space_id' => $space, 'name' => 'Old apple', 'species' => 'apple', 'planted_at' => now()->toDateString()];
        $this->withToken($token)->postJson('/api/plants', $base + ['age_at_planting' => -1])->assertUnprocessable()->assertJsonValidationErrors('age_at_planting');
        $this->withToken($token)->postJson('/api/plants', $base + ['age_at_planting' => 81])->assertUnprocessable();
        $this->withToken($token)->postJson('/api/plants', $base + ['age_at_planting' => 'old'])->assertUnprocessable();
        $this->withToken($token)->postJson('/api/plants', $base + ['age_at_planting' => null])->assertCreated()->assertJsonPath('age_at_planting', null);
        $id = $this->withToken($token)->postJson('/api/plants', $base + ['age_at_planting' => 6])->assertCreated()->assertJsonPath('age_at_planting', 6)->json('id');
        $this->withToken($token)->patchJson('/api/plants/'.$id, ['age_at_planting' => 9])->assertOk()->assertJsonPath('age_at_planting', 9);
        $this->assertSame(9 * 365, $this->life($token, $id)->json('age_days'));
    }

    public function test_an_apple_tree_moves_through_years_not_days(): void
    {
        // Apple: first fruit from year 3 to 5, fully mature at 7.
        $token = $this->account();
        $space = $this->orchard($token);
        $expected = [100 => ['establishment', '3 months'], 400 => ['young', '13 months'], 1100 => ['first_fruit', '3 years'], 1461 => ['first_fruit', '4 years'], 2600 => ['mature', '7 years 1 month']];
        foreach ($expected as $days => [$stage, $label]) {
            $plant = $this->tree($token, $space, 'apple', $days);
            $life = $this->life($token, $plant);
            $this->assertSame($stage, $life->json('current.key'), "$days days old");
            $this->assertTrue($life->json('perennial'));
            $this->assertSame('first fruit', $life->json('progress_toward'));
            $this->assertNotNull($life->json('season'));
            $this->assertSame($label, $life->json('age_label'), "$days days old");
        }
        $this->assertSame(['establishment', 'young', 'first_fruit', 'mature'], array_column($this->life($token, $this->tree($token, $space, 'apple', 10))->json('stages'), 'key'));

        $young = $this->life($token, $this->tree($token, $space, 'apple', 730));
        $this->assertSame(67, $young->json('progress_percent'), 'two of the three years to first fruit');
        $this->assertSame(365, $young->json('harvest.days_to_first'));
        $this->assertFalse($young->json('harvest.started'));
        $this->assertSame('first_fruit', $young->json('next.key'));
    }

    public function test_a_sapling_that_was_already_old_when_planted_starts_further_along(): void
    {
        $token = $this->account();
        $space = $this->orchard($token);
        $fresh = $this->life($token, $this->tree($token, $space, 'apple', 0));
        $this->assertSame('establishment', $fresh->json('current.key'));
        $sapling = $this->life($token, $this->tree($token, $space, 'apple', 0, 4));
        $this->assertSame('first_fruit', $sapling->json('current.key'));
        $this->assertSame('4 years', $sapling->json('age_label'));
        $this->assertSame(4 * 365, $sapling->json('age_days'));
        $this->assertTrue($this->life($token, $this->tree($token, $space, 'apple', 0, 12))->json('harvest.started'));
        $this->assertSame('mature', $this->life($token, $this->tree($token, $space, 'apple', 0, 12))->json('current.key'));
        $this->assertSame('14 months', $this->life($token, $this->tree($token, $space, 'apple', 61, 1))->json('age_label'), 'a one year old sapling planted two months ago');
    }

    public function test_quick_fruiters_handle_overlapping_stage_thresholds(): void
    {
        // Raspberry first fruits in year 1; its stage thresholds must still be strictly increasing.
        $token = $this->account();
        $space = $this->orchard($token);
        $life = $this->life($token, $this->tree($token, $space, 'raspberry', 400));
        $starts = array_column($life->json('stages'), 'start_day');
        $sorted = $starts;
        sort($sorted);
        $this->assertSame($sorted, $starts);
        $this->assertSame(count($starts), count(array_unique($starts)));
        $this->assertSame('first_fruit', $life->json('current.key'));
    }

    public function test_observed_stages_re_anchor_a_trees_timeline(): void
    {
        $token = $this->account();
        $space = $this->orchard($token);
        $plant = $this->tree($token, $space, 'apple', 800);
        $this->assertSame('young', $this->life($token, $plant)->json('current.key'));
        $this->withToken($token)->postJson('/api/plants/'.$plant.'/journal', ['kind' => 'milestone', 'milestone' => 'first_fruit', 'body' => 'First blossom'])->assertCreated()->assertJsonPath('body', 'Reached: Coming into fruit — First blossom');
        $life = $this->life($token, $plant);
        $this->assertSame('first_fruit', $life->json('current.key'));
        $this->assertSame('observation', $life->json('basis'));
        $this->assertSame(['young', 'first_fruit', 'mature'], array_column($life->json('stage_options'), 'key'));
    }

    public function test_the_season_follows_the_month_and_the_hemisphere(): void
    {
        $token = $this->account();
        $north = $this->orchard($token, 41.0);
        $south = $this->orchard($token, -34.0);
        $apple = $this->tree($token, $north, 'apple', 3000);
        $southApple = $this->tree($token, $south, 'apple', 3000);

        $this->travelTo(CarbonImmutable::parse('2027-04-10 12:00', 'UTC'));
        $april = $this->life($token, $apple)->json('season');
        $this->assertSame('north', $april['hemisphere']);
        $this->assertSame('blossom', $april['phase']['key']);
        $this->assertSame('Blossom', $april['phase']['label']);
        $this->assertSame('fruit_growth', $april['next']['key']);
        $this->assertSame(52, $april['next']['in_days'], 'fruit growth starts on 1 June, 52 days after 10 April');
        $this->assertSame([9, 10], $april['harvest_months']);
        $this->assertCount(12, $april['calendar']);
        $this->assertNotContains(null, array_column($april['calendar'], 'phase'));
        $this->assertSame('harvest', $this->life($token, $southApple)->json('season.phase.key'), 'April in the south is the autumn harvest');
        $this->assertSame('south', $this->life($token, $southApple)->json('season.hemisphere'));
        $this->assertSame([3, 4], $this->life($token, $southApple)->json('season.harvest_months'));

        $this->travelTo(CarbonImmutable::parse('2027-10-10 12:00', 'UTC'));
        $this->assertSame('harvest', $this->life($token, $apple)->json('season.phase.key'));
        $this->assertSame('blossom', $this->life($token, $southApple)->json('season.phase.key'), 'October in the south is spring blossom');
        $this->travelTo(CarbonImmutable::parse('2027-01-15 12:00', 'UTC'));
        $this->assertSame('dormant', $this->life($token, $apple)->json('season.phase.key'));
        $this->assertSame('bud_break', $this->life($token, $apple)->json('season.next.key'));

        // Evergreens do not go dormant.
        $olive = $this->tree($token, $north, 'olive', 3000);
        $lemon = $this->tree($token, $north, 'lemon', 3000);
        $this->assertSame('slow', $this->life($token, $olive)->json('season.phase.key'));
        $this->assertTrue($this->life($token, $olive)->json('season.evergreen'));
        $this->assertSame('harvest', $this->life($token, $lemon)->json('season.phase.key'), 'lemons ripen through winter');
    }

    public function test_the_garden_list_carries_the_stage_age_and_season(): void
    {
        $token = $this->account();
        $space = $this->orchard($token);
        $this->tree($token, $space, 'apple', 100, 3);
        $this->travelTo(CarbonImmutable::parse('2027-04-10 12:00', 'UTC'));
        $stage = $this->withToken($token)->getJson('/api/garden')->assertOk()->json('spaces.0.plants.0.stage');
        $this->assertSame('first_fruit', $stage['key']);
        $this->assertMatchesRegularExpression('/^3 years/', $stage['age_label']);
        $this->assertSame('Blossom', $stage['season']);
        $annual = $this->withToken($token)->postJson('/api/plants', ['space_id' => $space, 'name' => 'Basil', 'species' => 'basil', 'planted_at' => now()->subDays(10)->toDateString()])->assertCreated()->json('id');
        $this->assertNull(collect($this->withToken($token)->getJson('/api/garden')->json('spaces.0.plants'))->firstWhere('id', $annual)['stage']['season']);
    }

    public function test_established_and_dormant_in_ground_trees_are_watered_less_often(): void
    {
        $token = $this->account();
        $space = $this->orchard($token);
        $young = $this->tree($token, $space, 'apple', 100);
        $established = $this->tree($token, $space, 'apple', 1200);
        $interval = fn (int $plant) => $this->withToken($token)->getJson('/api/plants/'.$plant.'/advice')->assertOk();

        $this->travelTo(CarbonImmutable::parse('2027-07-10 12:00', 'UTC'));
        $this->assertSame(7, $interval($young)->json('interval_days'), 'a young tree uses the baseline');
        $r = $interval($established);
        $this->assertSame(14, $r->json('interval_days'), 'a tree over two years old has deep roots');
        $this->assertContains('Established tree (over two years old) has deep roots', array_column($r->json('factors'), 'label'));
        $this->assertSame(7, $r->json('factors.1.change'));

        $this->travelTo(CarbonImmutable::parse('2027-01-10 12:00', 'UTC'));
        $winter = $interval($established);
        $this->assertSame(30, $winter->json('interval_days'), 'dormant and established, capped at 30 days');
        $this->assertContains('Dormant season', array_column($winter->json('factors'), 'label'));
        $this->assertSame(21, $interval($young)->json('interval_days'), 'a young dormant tree: 7 days times three');
    }

    public function test_trees_in_small_pots_keep_the_baseline_and_other_plants_are_unchanged(): void
    {
        $token = $this->account();
        $pot = $this->withToken($token)->postJson('/api/spaces', ['name' => 'Pot', 'kind' => 'pot', 'exposure' => 'sun', 'indoors' => true, 'drainage' => true, 'timezone' => 'UTC', 'volume_litres' => 20])->assertCreated()->json('id');
        $potted = $this->tree($token, $pot, 'apple', 2000);
        $this->travelTo(CarbonImmutable::parse('2027-01-10 12:00', 'UTC'));
        $this->assertSame(7, $this->withToken($token)->getJson('/api/plants/'.$potted.'/advice')->json('interval_days'));
        $basil = $this->withToken($token)->postJson('/api/plants', ['space_id' => $pot, 'name' => 'Basil', 'species' => 'basil', 'planted_at' => now()->subDays(500)->toDateString()])->assertCreated()->json('id');
        $this->assertSame(2, $this->withToken($token)->getJson('/api/plants/'.$basil.'/advice')->json('interval_days'), 'annuals ignore tree rules');
    }

    public function test_yearly_tasks_follow_the_months_and_stay_until_done(): void
    {
        $token = $this->account();
        $space = $this->orchard($token);
        $mature = $this->tree($token, $space, 'apple', 3000);

        $this->travelTo(CarbonImmutable::parse('2027-02-10 12:00', 'UTC'));
        $events = collect($this->events($token, $mature));
        $pruning = $events->firstWhere('title', 'Winter pruning');
        $this->assertNotNull($pruning);
        $this->assertTrue($pruning['monthly']);
        $this->assertSame('2027-02-10', $pruning['date'], 'shown as due today');
        $this->assertSame('2027-02-01', $pruning['key_date'], 'but identified by its month');
        $this->assertFalse($pruning['overdue']);
        $feed = $events->firstWhere('title', 'Spring feed');
        $this->assertNull($feed, 'March is more than 14 days away on 10 February');
        $this->travelTo(CarbonImmutable::parse('2027-02-20 12:00', 'UTC'));
        $feed = collect($this->events($token, $mature))->firstWhere('title', 'Spring feed');
        $this->assertSame('2027-03-01', $feed['date'], 'coming up on the first of March');
        $this->assertSame('2027-03-01', $feed['key_date']);

        // Marking it done hides it for the month; the next month's task is unaffected.
        $this->withToken($token)->postJson('/api/plants/'.$mature.'/events/'.$pruning['id'].'/done', ['date' => $pruning['key_date']])->assertNoContent();
        $this->assertNotContains('Winter pruning', $this->titles($this->events($token, $mature)));
        $this->assertContains('Spring feed', $this->titles($this->events($token, $mature)));
        $this->travelTo(CarbonImmutable::parse('2028-02-05 12:00', 'UTC'));
        $this->assertContains('Winter pruning', $this->titles($this->events($token, $mature)), 'it returns next year');

        // Snoozing moves the shown date but keeps the identity.
        $this->travelTo(CarbonImmutable::parse('2027-01-12 12:00', 'UTC'));
        $january = collect($this->events($token, $mature))->firstWhere('title', 'Winter pruning');
        $this->assertSame('2027-01-01', $january['key_date']);
        $this->withToken($token)->postJson('/api/plants/'.$mature.'/events/'.$january['id'].'/snooze', ['date' => $january['key_date'], 'days' => 3])->assertNoContent();
        $snoozed = collect($this->events($token, $mature))->firstWhere('title', 'Winter pruning');
        $this->assertSame('2027-01-15', $snoozed['date']);
        $this->assertSame('2027-01-01', $snoozed['key_date']);
    }

    public function test_tasks_suit_the_kind_of_tree_the_age_and_the_hemisphere(): void
    {
        $token = $this->account();
        $north = $this->orchard($token, 41.0);
        $south = $this->orchard($token, -34.0);
        $mature = $this->tree($token, $north, 'apple', 3000);
        $young = $this->tree($token, $north, 'apple', 100);
        $cherry = $this->tree($token, $north, 'cherry', 3000);
        $southApple = $this->tree($token, $south, 'apple', 3000);

        $this->travelTo(CarbonImmutable::parse('2027-06-10 12:00', 'UTC'));
        $matureTitles = $this->titles($this->events($token, $mature));
        $this->assertContains('Thin the fruit', $matureTitles);
        $this->assertContains('Deep watering in dry spells', $matureTitles);
        $youngTitles = $this->titles($this->events($token, $young));
        $this->assertContains('Water young plant deeply', $youngTitles);
        $this->assertNotContains('Thin the fruit', $youngTitles, 'young trees should not carry fruit');
        $this->assertNotContains('Harvest', $youngTitles);

        $this->travelTo(CarbonImmutable::parse('2027-07-10 12:00', 'UTC'));
        $cherryTitles = $this->titles($this->events($token, $cherry));
        $this->assertContains('Summer pruning', $cherryTitles, 'stone fruit is pruned after harvest');
        $this->assertContains('Harvest', $cherryTitles);
        $this->assertNotContains('Winter pruning', $cherryTitles);
        $this->assertSame('Pick fruit when it comes away easily with a gentle twist or lift, and handle it gently to avoid bruising.', collect($this->events($token, $cherry))->firstWhere('title', 'Harvest')['advice']);

        // August in the south is winter.
        $this->travelTo(CarbonImmutable::parse('2027-08-10 12:00', 'UTC'));
        $this->assertContains('Winter pruning', $this->titles($this->events($token, $southApple)));
        $this->assertNotContains('Winter pruning', $this->titles($this->events($token, $mature)));
    }

    public function test_frost_matters_for_blossom_not_for_a_dormant_hardy_tree(): void
    {
        $token = $this->account();
        $space = $this->orchard($token, 41.0, false);
        $apple = $this->tree($token, $space, 'apple', 3000);
        $lemon = $this->tree($token, $space, 'lemon', 3000);
        $fake = fn (float $low) => Http::swap(new \Illuminate\Http\Client\Factory()) ?: Http::fake(['api.open-meteo.com/*' => fn () => Http::response(['daily' => [
            'time' => [now()->toDateString(), now()->addDay()->toDateString(), now()->addDays(2)->toDateString()],
            'temperature_2m_max' => [8, 9, 9], 'temperature_2m_min' => [$low, 3, 3], 'precipitation_sum' => [0, 0, 0]]])]);

        $this->travelTo(CarbonImmutable::parse('2027-04-10 12:00', 'UTC'));
        $fake(-1);
        \Illuminate\Support\Facades\Cache::flush();
        $frost = collect($this->events($token, $apple))->firstWhere('id', 'weather-frost');
        $this->assertNotNull($frost, 'a frost in blossom time can destroy the crop');
        $this->assertSame('Blossom frost risk', $frost['title']);
        $this->assertStringContainsString('fleece', $frost['advice']);

        $this->travelTo(CarbonImmutable::parse('2027-01-10 12:00', 'UTC'));
        \Illuminate\Support\Facades\Cache::flush();
        $fake(-4);
        $this->assertNull(collect($this->events($token, $apple))->firstWhere('id', 'weather-frost'), 'a dormant hardy tree is not bothered by a light winter frost');
        $winterLemon = collect($this->events($token, $lemon))->firstWhere('id', 'weather-frost');
        $this->assertNotNull($winterLemon, 'a lemon tree is frost tender');
        $this->assertSame('Frost forecast', $winterLemon['title']);
    }

    public function test_yearly_tasks_are_pushed_once_on_the_first_day_of_their_month(): void
    {
        $token = $this->account();
        $this->withToken($token)->patchJson('/api/me', ['reminder_hour' => 0])->assertOk();
        $space = $this->orchard($token);
        $this->tree($token, $space, 'apple', 3000);
        PushToken::create(['user_id' => User::firstOrFail()->id, 'token' => 'ExponentPushToken[treeTestToken12345]', 'platform' => 'ios']);
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::preventStrayRequests();
        Http::fake(['exp.host/*' => fn (Request $request) => Http::response(['data' => array_map(fn () => ['status' => 'ok', 'id' => 't'], $request->data())])]);
        $titles = fn () => collect(Http::recorded())->filter(fn ($pair) => str_contains($pair[0]->url(), 'exp.host'))->flatMap(fn ($pair) => $pair[0]->data())->pluck('title')->all();

        $this->travelTo(CarbonImmutable::parse('2027-02-01 08:00', 'UTC'));
        $this->artisan('ekin:send-reminders')->assertSuccessful();
        $this->assertContains('Apple: Winter pruning', $titles());
        $count = count($titles());
        $this->artisan('ekin:send-reminders')->assertSuccessful();
        $this->assertSame($count, count($titles()), 'once on the day');
        $this->travelTo(CarbonImmutable::parse('2027-02-02 08:00', 'UTC'));
        $this->artisan('ekin:send-reminders')->assertSuccessful();
        $this->assertSame($count, count($titles()), 'the task is still on the list but is not announced again the next day');
        $this->travelTo(CarbonImmutable::parse('2027-03-01 08:00', 'UTC'));
        $this->artisan('ekin:send-reminders')->assertSuccessful();
        $this->assertContains('Apple: Spring feed', $titles());
    }

    public function test_trees_can_be_archived_and_their_history_is_reported(): void
    {
        $token = $this->account();
        $space = $this->orchard($token);
        $plant = $this->tree($token, $space, 'apple', 2000, 2);
        $this->withToken($token)->postJson('/api/plants/'.$plant.'/journal', ['kind' => 'harvest', 'body' => '12 apples'])->assertCreated();
        $this->withToken($token)->postJson('/api/plants/'.$plant.'/journal', ['kind' => 'measurement', 'value' => 250])->assertCreated();
        $this->withToken($token)->postJson('/api/plants/'.$plant.'/archive', ['reason' => 'removed', 'note' => 'Made room for a pear'])->assertOk();
        $report = $this->withToken($token)->getJson('/api/plants/'.$plant.'/history')->assertOk();
        $this->assertSame('Apple tree', $report->json('plant.label'));
        $this->assertSame(1, $report->json('stats.harvests'));
        $this->assertNull($report->json('stats.typical_first_harvest_day'), 'trees have no fixed days-to-harvest');
        $this->assertSame('mature', $report->json('lifecycle.current.key'), 'planted 2000 days ago as a two year old sapling is over seven years old');
        $this->assertStringContainsString('Made room for a pear', implode(' ', $report->json('lessons')));
        $this->assertSame('apple', $this->withToken($token)->getJson('/api/history/insights')->json('species.0.species'));
    }
}
