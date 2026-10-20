<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SymptomTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['garden.ai_base_url' => 'http://lm-studio.test/v1', 'garden.ai_model' => 'm', 'garden.ai_key' => null]);
        Http::preventStrayRequests();
    }

    private function plant(array $space = [], string $email = 'sym@example.com'): array
    {
        $token = $this->postJson('/api/register', ['name' => 'G', 'email' => $email, 'password' => 'a-long-password'])->assertCreated()->json('token');
        $spaceId = $this->withToken($token)->postJson('/api/spaces', array_merge(['name' => 'Pot', 'kind' => 'pot', 'exposure' => 'partial', 'indoors' => true, 'drainage' => true, 'timezone' => 'UTC', 'volume_litres' => 10], $space))->assertCreated()->json('id');
        $plant = $this->withToken($token)->postJson('/api/plants', ['space_id' => $spaceId, 'name' => 'Basil', 'species' => 'basil', 'planted_at' => now()->subDays(20)->toDateString()])->assertCreated()->json('id');

        return [$token, $plant];
    }

    public function test_options_come_from_the_same_list_the_api_validates_against(): void
    {
        [$token] = $this->plant();
        $options = $this->withToken($token)->getJson('/api/symptoms/options')->assertOk()->json();
        foreach (['area', 'symptom', 'soil', 'watering', 'light', 'recent_change', 'onset', 'pests_seen'] as $key) {
            $this->assertArrayHasKey($key, $options);
        }
        $this->assertSame('Lower leaves turning yellow', $options['symptom']['yellow_lower_leaves']['label']);
        $this->flushHeaders();
        $this->getJson('/api/symptoms/options')->assertUnauthorized();
    }

    public function test_wet_soil_and_frequent_watering_point_to_overwatering_with_the_clues_shown(): void
    {
        [$token, $plant] = $this->plant();
        $r = $this->withToken($token)->postJson('/api/plants/'.$plant.'/symptoms', ['symptom' => 'yellow_lower_leaves', 'soil' => 'wet', 'watering' => 'too_often'])->assertOk();
        $this->assertSame('overwatering', $r->json('causes.0.id'));
        $this->assertSame('high', $r->json('causes.0.likelihood'));
        $this->assertContains('The soil is wet', $r->json('causes.0.because'));
        $this->assertNotEmpty($r->json('causes.0.checks'));
        $this->assertNotEmpty($r->json('causes.0.actions'));
        $this->assertLessThanOrEqual(3, count($r->json('causes')));
        $this->assertTrue($r->json('enough_information'));
        $this->assertSame('rules', $r->json('mode'));
        $this->assertStringContainsString('too much water', $r->json('summary'));
        $this->assertStringContainsString('not a diagnosis', $r->json('disclaimer'));
        $scores = array_column($r->json('causes'), 'score');
        $sorted = $scores;
        rsort($sorted);
        $this->assertSame($sorted, $scores);
    }

    public function test_other_clues_lead_to_other_causes(): void
    {
        [$token, $plant] = $this->plant();
        $mildew = $this->withToken($token)->postJson('/api/plants/'.$plant.'/symptoms', ['symptom' => 'white_powder'])->assertOk();
        $this->assertSame('powdery_mildew', $mildew->json('causes.0.id'));
        $pests = $this->withToken($token)->postJson('/api/plants/'.$plant.'/symptoms', ['symptom' => 'sticky_residue', 'pests_seen' => 'yes'])->assertOk();
        $this->assertSame('pests', $pests->json('causes.0.id'));
        $thirst = $this->withToken($token)->postJson('/api/plants/'.$plant.'/symptoms', ['symptom' => 'wilting', 'soil' => 'dry', 'watering' => 'too_rarely'])->assertOk();
        $this->assertSame('underwatering', $thirst->json('causes.0.id'));
        $light = $this->withToken($token)->postJson('/api/plants/'.$plant.'/symptoms', ['symptom' => 'leggy_growth', 'light' => 'low'])->assertOk();
        $this->assertSame('low_light', $light->json('causes.0.id'));
    }

    public function test_the_space_itself_contributes_clues(): void
    {
        [$token, $plant] = $this->plant(['drainage' => false, 'exposure' => 'shade']);
        $r = $this->withToken($token)->postJson('/api/plants/'.$plant.'/symptoms', ['symptom' => 'yellow_lower_leaves', 'soil' => 'wet'])->assertOk();
        $this->assertSame('overwatering', $r->json('causes.0.id'));
        $this->assertContains('The container or bed has poor drainage', $r->json('causes.0.because'));
        $this->assertContains('Shade slows drying', $r->json('causes.0.because'));
    }

    public function test_unclear_answers_say_so_instead_of_guessing(): void
    {
        [$token, $plant] = $this->plant(['indoors' => false, 'latitude' => 41, 'longitude' => 29]);
        $r = $this->withToken($token)->postJson('/api/plants/'.$plant.'/symptoms', ['symptom' => 'curling_leaves'])->assertOk();
        $this->assertFalse($r->json('enough_information'));
        $this->assertSame([], $r->json('causes'));
        $this->assertStringContainsString('do not point clearly', $r->json('summary'));
    }

    public function test_answers_are_validated_and_ownership_is_enforced(): void
    {
        [$token, $plant] = $this->plant();
        $this->withToken($token)->postJson('/api/plants/'.$plant.'/symptoms', [])->assertUnprocessable()->assertJsonValidationErrors('symptom');
        $this->withToken($token)->postJson('/api/plants/'.$plant.'/symptoms', ['symptom' => 'dancing'])->assertUnprocessable();
        $this->withToken($token)->postJson('/api/plants/'.$plant.'/symptoms', ['symptom' => 'wilting', 'soil' => 'sparkly'])->assertUnprocessable();
        [$other] = $this->plant([], 'other@example.com');
        $this->withToken($other)->postJson('/api/plants/'.$plant.'/symptoms', ['symptom' => 'wilting'])->assertNotFound();
        $this->withToken($other)->postJson('/api/plants/'.$plant.'/symptoms/explain', ['symptom' => 'wilting'])->assertNotFound();
    }

    public function test_ai_only_rewrites_the_summary_and_falls_back_when_its_output_is_unusable(): void
    {
        [$token, $plant] = $this->plant();
        $body = ['symptom' => 'yellow_lower_leaves', 'soil' => 'wet', 'watering' => 'too_often'];
        Http::fake(['lm-studio.test/*' => Http::response(['choices' => [['message' => ['content' => json_encode(['summary' => 'Likely too much water. Check the soil first.'])]]]])]);
        $ai = $this->withToken($token)->postJson('/api/plants/'.$plant.'/symptoms/explain', $body)->assertOk();
        $this->assertSame('ai', $ai->json('mode'));
        $this->assertSame('Likely too much water. Check the soil first.', $ai->json('summary'));
        $this->assertSame('overwatering', $ai->json('causes.0.id'), 'the causes still come from the rules');
        Http::assertSent(function ($request) {
            $context = json_decode($request['messages'][1]['content'], true);

            return $context['causes'][0]['cause'] === 'Too much water' && ! isset($context['space']['latitude']);
        });

        foreach ([json_encode(['summary' => '']), json_encode(['summary' => str_repeat('a', 601)]), json_encode(['summary' => '<think>x</think>']), 'not json'] as $content) {
            Http::swap(new \Illuminate\Http\Client\Factory()); Http::preventStrayRequests(); Http::fake(['lm-studio.test/*' => Http::response(['choices' => [['message' => ['content' => $content]]]])]);
            $r = $this->withToken($token)->postJson('/api/plants/'.$plant.'/symptoms/explain', $body)->assertOk();
            $this->assertSame('rules', $r->json('mode'));
            $this->assertStringContainsString('too much water', $r->json('summary'));
        }
        Http::swap(new \Illuminate\Http\Client\Factory()); Http::preventStrayRequests(); Http::fake(['lm-studio.test/*' => Http::response([], 503)]);
        $this->withToken($token)->postJson('/api/plants/'.$plant.'/symptoms/explain', $body)->assertOk()->assertJsonPath('mode', 'rules');
    }
}
