<?php

namespace Tests\Feature;

use App\Models\Space;
use App\Services\PlantSuggestions;
use App\Services\SeasonalClimate;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PlantSuggestionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['garden.ai_base_url' => null]);
        Http::preventStrayRequests();
    }

    private function space(array $extra = []): Space
    {
        return new Space(array_merge(['id' => 1, 'name' => 'Balcony', 'kind' => 'pot', 'exposure' => 'sun', 'indoors' => false, 'drainage' => true, 'volume_litres' => 40, 'latitude' => 41, 'longitude' => 29, 'timezone' => 'Europe/Istanbul'], $extra));
    }

    private function context(float $mean = 20, float $low = 16, float $high = 25, float $frost = 0): array
    {
        return ['climate' => ['status' => 'historical', 'note' => 'Historical patterns', 'months' => array_fill(1, 12, ['mean_c' => $mean, 'low_p10_c' => $low, 'high_p90_c' => $high, 'frost_frequency' => $frost, 'mean_monthly_rain_mm' => 30])], 'forecast' => ['status' => 'not_applicable']];
    }

    private function assess(string $id, ?Space $space = null, ?array $context = null, string $date = '2027-06-01'): array
    {
        return app(PlantSuggestions::class)->assess($id, config('crops.'.$id), $space ?? $this->space(), CarbonImmutable::parse($date), $context ?? $this->context());
    }

    public function test_space_constraints_and_difficulty_are_independent(): void
    {
        $this->assertSame('unsuitable', $this->assess('tomato', $this->space(['volume_litres' => 4]))['suitability']);
        $this->assertSame('unsuitable', $this->assess('basil', $this->space(['exposure' => 'shade']))['suitability']);
        $item = $this->assess('basil', $this->space(['drainage' => false, 'exposure' => 'partial']));
        $this->assertSame('conditional_fit', $item['suitability']);
        $this->assertSame('easy', $item['difficulty']);
        $this->assertSame('conditional_fit', $this->assess('lettuce', $this->space(['volume_litres' => null]))['suitability']);
        $this->assertSame('unsuitable', $this->assess('tomato', $this->space(['indoors' => true]))['suitability']);
        $this->assertSame('good_fit', $this->assess('lettuce', $this->space(['indoors' => true]), $this->context(-20, -30, -10, 1))['suitability']);
    }

    public function test_seasons_and_entire_growing_period_are_checked(): void
    {
        $warm = $this->context(); $cold = $this->context(0, -5, 5, .6);
        $this->assertSame('good_fit', $this->assess('basil', context: $warm)['suitability']);
        $this->assertSame('unsuitable', $this->assess('basil', context: $cold)['suitability']);
        $this->assertSame('unsuitable', $this->assess('spinach', context: $this->context(35, 25, 40))['suitability']);
        $warm['climate']['months'][1] = $cold['climate']['months'][1];
        $item = $this->assess('tomato', context: $warm, date: '2026-12-01');
        $this->assertContains(1, $item['growing_months']);
        $this->assertSame('unsuitable', $item['suitability']);
        // Southern hemisphere seasons come from location-specific monthly data,
        // never from a hardcoded northern-hemisphere planting-month table.
        $south = $this->context();
        $south['climate']['months'][7] = $cold['climate']['months'][7];
        $this->assertSame('good_fit', $this->assess('basil', $this->space(['latitude' => -34]), $south, '2027-01-01')['suitability']);
        $this->assertSame('unsuitable', $this->assess('basil', $this->space(['latitude' => -34]), $south, '2027-07-01')['suitability']);
    }

    public function test_forecast_and_missing_climate_are_explicit(): void
    {
        $context = $this->context();
        $context['forecast'] = ['status' => 'live', 'days' => [['min_c' => 0, 'max_c' => 35, 'rain_mm' => 15]]];
        $this->assertSame('unsuitable', $this->assess('basil', context: $context)['suitability']);
        $item = $this->assess('basil', context: ['climate' => ['status' => 'unavailable'], 'forecast' => ['status' => 'unavailable']]);
        $this->assertSame('conditional_fit', $item['suitability']);
        $this->assertStringContainsString('provisional', implode(' ', $item['warnings']));
    }

    public function test_ordering_catalogue_and_no_matches(): void
    {
        $this->mock(SeasonalClimate::class)->shouldReceive('context')->andReturn($this->context());
        $result = app(PlantSuggestions::class)->suggest($this->space(), CarbonImmutable::parse('2027-06-01'));
        $ranks = ['easy' => 0, 'moderate' => 1, 'hard' => 2];
        $keys = array_map(fn ($i) => [$ranks[$i['difficulty']], $i['suitability'] === 'good_fit' ? 0 : 1, $i['label']], $result['suggestions']);
        $sorted = $keys; sort($sorted);
        $this->assertSame($sorted, $keys);
        $this->assertCount(18, config('crops'));
        $this->assertCount(35, config('garden.species'), '18 crops, 2 houseplants and 15 long-lived plants');
        $this->assertCount(15, config('perennials.species'));
        $this->assertSame([], array_values(array_intersect(array_keys(config('perennials.species')), array_column($result['suggestions'], 'species'))), 'year-round suggestions cover annual crops only');
        $this->assertNotContains('aloe', array_column($result['suggestions'], 'species'));
        $empty = app(PlantSuggestions::class)->suggest($this->space(['exposure' => 'shade']), CarbonImmutable::parse('2027-06-01'));
        $this->assertSame([], $empty['suggestions']);
        $this->assertCount(18, $empty['excluded']);
        Http::assertNothingSent();
    }

    public function test_explanations_are_strictly_validated(): void
    {
        $service = app(PlantSuggestions::class);
        $valid = json_encode(['explanations' => [['species' => 'basil', 'advice' => 'Start with a seedling.']]]);
        $this->assertSame(['basil' => 'Start with a seedling.'], $service->validateExplanations($valid, ['basil']));
        foreach ([null, 'broken', '{}', '{"explanations":[]}', json_encode(['explanations' => [['species' => 'alien', 'advice' => 'Hello']]]),
            json_encode(['explanations' => [['species' => 'basil', 'advice' => str_repeat('x', 401)]]]),
            json_encode(['explanations' => [['species' => 'basil', 'advice' => '<think>hidden</think>']]]),
            json_encode(['explanations' => [['species' => 'basil', 'advice' => 'ok'], ['species' => 'basil', 'advice' => 'duplicate']]])] as $invalid) {
            $this->assertNull($service->validateExplanations($invalid, ['basil']));
        }
    }

    public function test_ai_cannot_change_rankings_and_receives_no_location_or_account(): void
    {
        $this->mock(SeasonalClimate::class)->shouldReceive('context')->andReturn($this->context());
        $service = app(PlantSuggestions::class);
        $baseline = $service->suggest($this->space(), CarbonImmutable::parse('2027-06-01'));
        config(['garden.ai_base_url' => 'http://lm.test/v1']);
        $rows = array_map(fn ($i) => ['species' => $i['species'], 'advice' => 'Confirm soil conditions and start carefully.'], $baseline['suggestions']);
        Http::fake(['lm.test/*' => Http::response(['choices' => [['message' => ['content' => json_encode(['explanations' => $rows])]]]])]);
        $ai = $service->suggest($this->space(), CarbonImmutable::parse('2027-06-01'));
        $this->assertSame('ai', $ai['mode']);
        $this->assertSame(array_column($baseline['suggestions'], 'species'), array_column($ai['suggestions'], 'species'));
        $this->assertSame(array_column($baseline['suggestions'], 'suitability'), array_column($ai['suggestions'], 'suitability'));
        Http::assertSent(function ($request) {
            $context = json_decode($request['messages'][1]['content'], true);
            return ! array_key_exists('latitude', $context['space']) && ! array_key_exists('longitude', $context['space']) && ! array_key_exists('user', $context) && isset($request['response_format']);
        });
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('Timeout'));
        $this->assertSame('rules', $service->suggest($this->space(), CarbonImmutable::parse('2027-06-01'))['mode']);
    }

    private function accountAndSpace(string $email = 'suggestions@example.com'): array
    {
        $token = $this->postJson('/api/register', ['name' => 'Grower', 'email' => $email, 'password' => 'long-password-here'])->assertCreated()->json('token');
        $s = $this->space(['indoors' => true])->toArray(); unset($s['id']);
        $id = $this->withToken($token)->postJson('/api/spaces', $s)->assertCreated()->json('id');
        return [$token, $id];
    }

    public function test_endpoint_auth_dates_ownership_and_independent_limits(): void
    {
        $this->postJson('/api/plant-suggestions', [])->assertUnauthorized();
        [$token, $id] = $this->accountAndSpace();
        $today = CarbonImmutable::today('Europe/Istanbul');
        $this->withToken($token)->postJson('/api/plant-suggestions', ['space_id' => $id, 'planting_date' => $today->subDay()->toDateString()])->assertUnprocessable();
        $this->withToken($token)->postJson('/api/plant-suggestions', ['space_id' => $id, 'planting_date' => $today->addYear()->addDay()->toDateString()])->assertUnprocessable();
        $this->withToken($token)->postJson('/api/plant-suggestions', ['space_id' => $id, 'planting_date' => 'not-a-date'])->assertUnprocessable();
        $this->withToken($token)->postJson('/api/plant-suggestions', ['space_id' => $id, 'planting_date' => $today->toDateString()])->assertOk()->assertJsonPath('mode', 'rules');
        $this->withToken($token)->postJson('/api/plant-suggestions', ['space_id' => $id, 'planting_date' => $today->addYearNoOverflow()->toDateString()])->assertOk();
        $this->withToken($token)->postJson('/api/plant-suggestions', ['space_id' => $id, 'planting_date' => $today->toDateString()])->assertTooManyRequests();
        $this->withToken($token)->getJson('/api/garden')->assertOk();
        $this->withToken($token)->postJson('/api/plants', ['space_id' => $id, 'name' => 'Planned basil', 'species' => 'basil', 'planted_at' => $today->addDay()->toDateString()])->assertUnprocessable();
        $this->assertDatabaseCount('plants', 0); $this->assertDatabaseCount('care_tasks', 0);
        [$other] = $this->accountAndSpace('other-suggestions@example.com');
        $this->withToken($other)->postJson('/api/plant-suggestions', ['space_id' => $id, 'planting_date' => $today->toDateString()])->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_archive_aggregation_validation_cache_and_forecast_date_overlap(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-10-19 12:00:00', 'Europe/Istanbul'));
        try {
            $daily = ['time' => [], 'temperature_2m_min' => [], 'temperature_2m_max' => [], 'precipitation_sum' => []];
            for ($d = CarbonImmutable::parse('2016-01-01'); $d < CarbonImmutable::parse('2026-01-01'); $d = $d->addDay()) {
                $daily['time'][] = $d->toDateString(); $daily['temperature_2m_min'][] = 10; $daily['temperature_2m_max'][] = 20; $daily['precipitation_sum'][] = 1;
            }
            Http::fake(['archive-api.open-meteo.com/*' => Http::response(['daily' => $daily])]);
            $service = app(SeasonalClimate::class);
            $context = $service->context($this->space(), CarbonImmutable::parse('2027-06-01'));
            $this->assertSame('historical', $context['climate']['status']);
            $this->assertSame([2016, 2025], $context['climate']['reference_years']);
            $this->assertEquals(15, $context['climate']['months'][1]['mean_c']);
            $this->assertEquals(31, $context['climate']['months'][1]['mean_monthly_rain_mm']);
            $this->assertSame('not_applicable', $context['forecast']['status']);
            $service->context($this->space(), CarbonImmutable::parse('2027-07-01'));
            Http::assertSentCount(1);
            Http::fake(['api.open-meteo.com/*' => Http::response(['daily' => ['time' => ['2026-10-19', '2026-10-20', '2026-10-21'], 'temperature_2m_min' => [5, 6, 7], 'temperature_2m_max' => [15, 16, 17], 'precipitation_sum' => [0, 1, 0]]])]);
            $forecast = $service->context($this->space(), CarbonImmutable::parse('2026-10-20'))['forecast'];
            $this->assertCount(2, $forecast['days']);
            $this->assertSame('2026-10-20', $forecast['days'][0]['date']);
            array_pop($daily['temperature_2m_min']);
            $this->expectException(\UnexpectedValueException::class);
            $service->aggregate($daily, 2016, 2025);
        } finally { CarbonImmutable::setTestNow(); }
    }

    public function test_unavailable_and_malformed_archive_and_indoor_skip(): void
    {
        $service = app(SeasonalClimate::class);
        foreach ([Http::response([], 503), Http::response(['daily' => ['time' => ['2025-01-01']]])] as $response) {
            Http::fake(['archive-api.open-meteo.com/*' => $response]);
            $this->assertSame('unavailable', $service->context($this->space(), CarbonImmutable::today()->addMonths(2))['climate']['status']);
        }
        Http::fake();
        $this->assertSame('indoors', $service->context($this->space(['indoors' => true]), CarbonImmutable::today())['climate']['status']);
        Http::assertNothingSent();
    }

    public function test_anonymous_preview_is_rules_only_stores_nothing_and_is_limited(): void
    {
        config(['garden.ai_base_url' => 'http://lm-studio.test/v1', 'garden.ai_model' => 'm']);
        Http::fake(['lm-studio.test/*' => Http::response(['choices' => [['message' => ['content' => 'x']]]])]);
        $body = ['kind' => 'pot', 'exposure' => 'sun', 'indoors' => true, 'drainage' => true, 'volume_litres' => 6, 'latitude' => 41, 'longitude' => 29, 'timezone' => 'Europe/Istanbul'];
        $this->postJson('/api/plant-suggestions/preview', $body)->assertOk()
            ->assertJsonPath('mode', 'rules')->assertJsonPath('planting_date', CarbonImmutable::today('Europe/Istanbul')->toDateString())
            ->assertJsonStructure(['suggestions' => [['species', 'label', 'difficulty', 'suitability', 'advice']], 'warnings']);
        Http::assertNothingSent();
        $this->assertDatabaseCount('spaces', 0);
        $this->postJson('/api/plant-suggestions/preview', ['kind' => 'pot'])->assertUnprocessable();
        $this->postJson('/api/plant-suggestions/preview', array_replace($body, ['timezone' => 'Nowhere/Land']))->assertUnprocessable()->assertJsonValidationErrors('timezone');
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/plant-suggestions/preview', $body)->assertOk();
        }
        $this->postJson('/api/plant-suggestions/preview', $body)->assertTooManyRequests();
    }
}
