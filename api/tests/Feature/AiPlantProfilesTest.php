<?php

namespace Tests\Feature;

use App\Models\AiUsage;
use App\Models\PlantProfile;
use App\Models\Space;
use App\Models\User;
use App\Services\PlantSuggestions;
use App\Services\SeasonalClimate;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiPlantProfilesTest extends TestCase
{
    use RefreshDatabase;

    private string $token;

    private int $space;

    protected function setUp(): void
    {
        parent::setUp();
        config(['garden.ai_base_url' => 'https://gemini.test/v1beta/openai', 'garden.ai_model' => 'm', 'garden.ai_key' => 'k', 'garden.ai_monthly_allowance' => 200]);
        Http::preventStrayRequests();
        $this->token = $this->postJson('/api/register', ['name' => 'G', 'email' => 'prof@example.com', 'password' => 'a-long-password'])->assertCreated()->json('token');
        $this->space = $this->withToken($this->token)->postJson('/api/spaces', ['name' => 'Pot', 'kind' => 'pot', 'exposure' => 'sun', 'indoors' => true, 'drainage' => true, 'timezone' => 'UTC', 'volume_litres' => 12])->assertCreated()->json('id');
    }

    private function jpeg(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('leaf.jpg', base64_decode('/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA='));
    }

    private function reply(array $body): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::preventStrayRequests();
        Http::fake(['gemini.test/*' => Http::response(['choices' => [['message' => ['content' => json_encode($body)]]], 'usage' => ['prompt_tokens' => 1100, 'completion_tokens' => 80]])]);
    }

    private function candidate(array $extra = []): array
    {
        return array_replace(['common_name' => 'Peace lily', 'scientific_name' => 'Spathiphyllum wallisii', 'template' => 'monstera', 'watering_days' => 7, 'light' => 'partial',
            'tip' => 'Water when the top soil is dry and wipe the leaves now and then.', 'catalogue_species' => 'none', 'confidence' => 'medium'], $extra);
    }

    private function identify(array $extra = [])
    {
        return $this->withToken($this->token)->post('/api/plants/identify', ['photo' => $this->jpeg()] + $extra, ['Accept' => 'application/json']);
    }

    public function test_a_photo_of_a_catalogue_plant_returns_that_species_without_a_profile(): void
    {
        $this->reply(['is_plant' => true, 'candidates' => [$this->candidate(['common_name' => 'Basil', 'template' => 'basil', 'catalogue_species' => 'basil', 'confidence' => 'high'])]]);
        $r = $this->identify(['hint' => 'on my windowsill'])->assertOk();
        $this->assertSame('ai', $r->json('mode'));
        $c = $r->json('candidates.0');
        $this->assertSame(['basil', true, 'high', null], [$c['species'], $c['catalogue_match'], $c['confidence'], $c['profile']]);
        Http::assertSent(function ($request) {
            $parts = $request['messages'][1]['content'];

            return str_contains($request['messages'][0]['content'], 'Built-in species') && $parts[1]['type'] === 'image_url'
                && $request['response_format']['json_schema']['schema']['properties']['candidates']['items']['properties']['template']['enum'] === array_keys(config('garden.species'));
        });
        $this->assertSame(3, AiUsage::first()->units);
    }

    public function test_a_plant_outside_the_catalogue_comes_back_with_a_checked_profile_tied_to_a_template(): void
    {
        $this->reply(['is_plant' => true, 'candidates' => [$this->candidate(['watering_days' => 99])]]);
        $c = $this->identify()->assertOk()->json('candidates.0');
        $this->assertSame(['monstera', false], [$c['species'], $c['catalogue_match']]);
        $this->assertSame(30, $c['profile']['watering_days']); // clamped
        $this->assertSame(['Peace lily', 'Spathiphyllum wallisii', 'monstera', 'partial', 'medium'], [$c['profile']['label'], $c['profile']['scientific_name'], $c['profile']['template'], $c['profile']['light'], $c['profile']['confidence']]);
    }

    public function test_bad_ai_output_is_dropped_and_non_plants_and_failures_are_explained(): void
    {
        $bad = [$this->candidate(['template' => 'nonsense']), $this->candidate(['light' => 'moonlight']), $this->candidate(['tip' => '<script>x</script>']), $this->candidate(['common_name' => '']), $this->candidate(['confidence' => 'sure']), $this->candidate(['watering_days' => '7'])];
        $this->reply(['is_plant' => true, 'candidates' => $bad]);
        $this->identify()->assertOk()->assertJsonPath('mode', 'unavailable')->assertJsonPath('candidates', []);
        $this->reply(['is_plant' => true, 'candidates' => array_merge(array_slice($bad, 0, 2), [$this->candidate()])]);
        $this->assertCount(1, $this->identify()->json('candidates'));
        $this->reply(['is_plant' => false, 'candidates' => []]);
        $this->identify()->assertOk()->assertJsonPath('mode', 'not_a_plant');
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::preventStrayRequests();
        Http::fake(['gemini.test/*' => Http::response('', 503)]);
        $this->identify()->assertOk()->assertJsonPath('mode', 'unavailable');
    }

    public function test_identify_rejects_non_images_and_missing_photos(): void
    {
        $this->withToken($this->token)->post('/api/plants/identify', ['photo' => UploadedFile::fake()->create('x.pdf', 5, 'application/pdf')], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->withToken($this->token)->post('/api/plants/identify', [], ['Accept' => 'application/json'])->assertUnprocessable();
        Http::assertNothingSent();
    }

    public function test_identify_respects_the_allowance_and_login(): void
    {
        config(['garden.ai_monthly_allowance' => 2]);
        $this->reply(['is_plant' => true, 'candidates' => [$this->candidate()]]);
        $this->identify()->assertOk()->assertJsonPath('mode', 'limit');
        Http::assertNothingSent();
        $this->flushHeaders();
        $this->post('/api/plants/identify', ['photo' => $this->jpeg()], ['Accept' => 'application/json'])->assertUnauthorized();
    }

    public function test_adding_a_plant_with_a_profile_uses_its_name_watering_and_tip_and_keeps_the_template_lifecycle(): void
    {
        $profile = ['label' => 'Peace lily', 'scientific_name' => 'Spathiphyllum wallisii', 'watering_days' => 5, 'light' => 'partial', 'tip' => 'Keep the soil lightly moist.', 'confidence' => 'medium'];
        $r = $this->withToken($this->token)->postJson('/api/plants', ['space_id' => $this->space, 'name' => 'Lily', 'species' => 'monstera', 'planted_at' => now()->toDateString(), 'profile' => $profile])->assertCreated();
        $id = $r->json('id');
        $this->assertSame('Peace lily', $r->json('profile.label'));
        $this->assertArrayNotHasKey('user_id', $r->json('profile'));
        $this->assertSame(1, PlantProfile::count());
        $advice = $this->withToken($this->token)->getJson("/api/plants/$id/advice")->assertOk();
        $this->assertSame(5, $advice->json('interval_days'));
        $this->assertStringContainsString('Keep the soil lightly moist.', $advice->json('instruction'));
        $this->assertSame('Peace lily baseline', $advice->json('factors.0.label'));
        $garden = $this->withToken($this->token)->getJson('/api/garden')->assertOk();
        $this->assertSame('Peace lily', $garden->json('spaces.0.plants.0.profile.label'));
        $this->withToken($this->token)->getJson("/api/plants/$id/lifecycle")->assertOk()->assertJsonPath('species', 'monstera');
        // Changing the species drops the old estimate; keeping it keeps the estimate.
        $this->withToken($this->token)->patchJson("/api/plants/$id", ['notes' => 'x'])->assertOk()->assertJsonPath('profile.label', 'Peace lily');
        $this->withToken($this->token)->patchJson("/api/plants/$id", ['species' => 'aloe'])->assertOk()->assertJsonPath('profile', null);
        // Another person's plant never exposes it, and the export includes it.
        $this->withToken($this->token)->postJson('/api/plants', ['space_id' => $this->space, 'name' => 'L2', 'species' => 'monstera', 'planted_at' => now()->toDateString(), 'profile' => $profile])->assertCreated();
        $this->assertStringContainsString('Peace lily', $this->withToken($this->token)->getJson('/api/account/export')->assertOk()->getContent());
    }

    public function test_profile_input_is_validated(): void
    {
        $base = ['space_id' => $this->space, 'name' => 'X', 'species' => 'monstera', 'planted_at' => now()->toDateString()];
        $ok = ['label' => 'Peace lily', 'watering_days' => 5, 'light' => 'partial', 'tip' => 'Fine.'];
        foreach ([['watering_days' => 0], ['watering_days' => 31], ['light' => 'dark'], ['label' => str_repeat('a', 81)], ['tip' => str_repeat('a', 241)], ['confidence' => 'sure']] as $bad) {
            $this->withToken($this->token)->postJson('/api/plants', $base + ['profile' => array_replace($ok, $bad)])->assertUnprocessable();
        }
        $this->withToken($this->token)->postJson('/api/plants', array_replace($base, ['species' => 'not_a_plant', 'profile' => $ok]))->assertUnprocessable();
        $this->assertSame(0, PlantProfile::count());
        $this->withToken($this->token)->postJson('/api/plants', $base)->assertCreated()->assertJsonPath('profile', null);
    }

    public function test_deleting_the_account_removes_profiles(): void
    {
        $profile = ['label' => 'Peace lily', 'watering_days' => 5, 'light' => 'partial', 'tip' => 'Fine.'];
        $this->withToken($this->token)->postJson('/api/plants', ['space_id' => $this->space, 'name' => 'X', 'species' => 'monstera', 'planted_at' => now()->toDateString(), 'profile' => $profile])->assertCreated();
        $this->withToken($this->token)->deleteJson('/api/account', ['password' => 'a-long-password'])->assertNoContent();
        $this->assertSame(0, PlantProfile::count());
    }

    // ---- AI extras in planting suggestions ----

    private function extra(array $extra = []): array
    {
        return array_replace($this->candidate(['common_name' => 'Pak choi', 'scientific_name' => 'Brassica rapa chinensis', 'template' => 'lettuce', 'light' => 'partial']) + [
            'temperature_min_c' => 10, 'temperature_max_c' => 24, 'frost_min_c' => -2, 'frost_sensitive' => false,
            'harvest_first_days' => 35, 'harvest_last_days' => 60, 'min_volume_litres' => 5,
            'planting_method' => 'Sow seeds thinly and thin to a hand apart.', 'why' => 'Cool nights and mild days suit it through the season.',
        ], $extra);
    }

    private function suggest(array $plants, ?array $context = null, bool $withAi = true): array
    {
        $months = array_fill(1, 12, ['mean_c' => 17, 'low_p10_c' => 12, 'high_p90_c' => 23, 'frost_frequency' => 0, 'mean_mo' => 1]);
        $this->mock(SeasonalClimate::class)->shouldReceive('context')->andReturn($context ?? ['climate' => ['status' => 'historical', 'note' => 'Historical patterns', 'months' => $months], 'forecast' => ['status' => 'not_applicable']]);
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::preventStrayRequests();
        Http::fake(['gemini.test/*' => function ($request) use ($plants) {
            $extras = str_contains($request['messages'][0]['content'], 'extra edible plants');

            return Http::response(['choices' => [['message' => ['content' => $extras ? json_encode(['plants' => $plants]) : '{}']]]]);
        }]);
        $space = new Space(['id' => 1, 'name' => 'Balcony', 'kind' => 'pot', 'exposure' => 'sun', 'indoors' => false, 'drainage' => true, 'volume_litres' => 40, 'latitude' => 41.4, 'longitude' => 29.2, 'timezone' => 'UTC']);

        return app(PlantSuggestions::class)->suggest($space, CarbonImmutable::parse('2027-04-01'), $withAi);
    }

    public function test_ai_extras_are_checked_against_the_same_climate_rules_and_labelled(): void
    {
        $result = $this->suggest([$this->extra(), $this->extra(['common_name' => 'Tropical melon', 'temperature_min_c' => 24, 'temperature_max_c' => 38, 'frost_sensitive' => true])]);
        $this->assertSame(['Pak choi'], array_column($result['ai_extras'], 'name')); // the heat-loving plant fails the climate check
        $e = $result['ai_extras'][0];
        $this->assertTrue($e['ai_estimated']);
        $this->assertSame(['lettuce', 'Lettuce', [35, 60]], [$e['species'], $e['species_label'], $e['harvest_days']]);
        $this->assertSame('Cool nights and mild days suit it through the season.', $e['advice']);
        $this->assertSame(['Pak choi', 'lettuce', 7, 'partial'], [$e['profile']['label'], $e['profile']['template'], $e['profile']['watering_days'], $e['profile']['light']]);
        $this->assertContains($e['suitability'], ['good_fit', 'conditional_fit']);
        $this->assertArrayNotHasKey('sources', $e);
        Http::assertSent(function ($request) {
            if (! str_contains($request['messages'][0]['content'], 'extra edible plants')) {
                return false;
            }
            $context = json_decode($request['messages'][1]['content'], true);

            return $context['approximate_area'] == ['latitude_rounded' => 41, 'longitude_rounded' => 29] && count($context['monthly_climate']) === 12
                && in_array('Basil', $context['known_plants'], true) && ! isset($context['space']['latitude']);
        });
    }

    public function test_ai_extras_drop_invalid_duplicate_and_out_of_range_plants_and_never_block_suggestions(): void
    {
        $bad = [
            $this->extra(['common_name' => 'Basil']), // already a catalogue suggestion
            $this->extra(['common_name' => 'Odd', 'template' => 'oak']), // template outside the crop list
            $this->extra(['common_name' => 'Hot', 'temperature_min_c' => 60]),
            $this->extra(['common_name' => 'Slow', 'harvest_first_days' => 400]),
            $this->extra(['common_name' => 'Huge', 'min_volume_litres' => 500]),
            $this->extra(['common_name' => 'Linky', 'why' => 'See https://x.test']),
            $this->extra(['common_name' => 'Missing']) + ['frost_sensitive' => 'no'],
        ];
        $result = $this->suggest($bad);
        $this->assertSame([], $result['ai_extras']);
        $this->assertNotEmpty($result['suggestions']);
        $this->assertSame([], $this->suggest([$this->extra()], withAi: false)['ai_extras']);
        Http::assertNothingSent();
    }

    public function test_ai_extras_are_empty_when_the_ai_fails(): void
    {
        $months = array_fill(1, 12, ['mean_c' => 17, 'low_p10_c' => 12, 'high_p90_c' => 23, 'frost_frequency' => 0, 'mean_mo' => 1]);
        $this->mock(SeasonalClimate::class)->shouldReceive('context')->andReturn(['climate' => ['status' => 'historical', 'note' => 'n', 'months' => $months], 'forecast' => ['status' => 'not_applicable']]);
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::preventStrayRequests();
        Http::fake(['gemini.test/*' => Http::response('', 500)]);
        $space = new Space(['id' => 1, 'name' => 'B', 'kind' => 'pot', 'exposure' => 'sun', 'indoors' => false, 'drainage' => true, 'volume_litres' => 40, 'latitude' => 41, 'longitude' => 29, 'timezone' => 'UTC']);
        $result = app(PlantSuggestions::class)->suggest($space, CarbonImmutable::parse('2027-04-01'));
        $this->assertSame([], $result['ai_extras']);
        $this->assertSame('rules', $result['mode']);
    }
}
