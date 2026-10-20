<?php

namespace Tests\Feature;

use App\Models\AiUsage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiStreamingTest extends TestCase
{
    use RefreshDatabase;

    private string $token;

    private int $plant;

    protected function setUp(): void
    {
        parent::setUp();
        config(['garden.ai_base_url' => 'https://gemini.test/v1beta/openai', 'garden.ai_model' => 'gemini-3.1-flash-lite', 'garden.ai_key' => 'secret', 'garden.ai_monthly_allowance' => 200]);
        Http::preventStrayRequests();
        $this->token = $this->postJson('/api/register', ['name' => 'G', 'email' => 'ai@example.com', 'password' => 'a-long-password'])->assertCreated()->json('token');
        $space = $this->withToken($this->token)->postJson('/api/spaces', ['name' => 'Pot', 'kind' => 'pot', 'exposure' => 'partial', 'indoors' => true, 'drainage' => true, 'timezone' => 'UTC', 'volume_litres' => 10])->assertCreated()->json('id');
        $this->plant = $this->withToken($this->token)->postJson('/api/plants', ['space_id' => $space, 'name' => 'Basil', 'species' => 'basil', 'planted_at' => now()->subDays(20)->toDateString()])->assertCreated()->json('id');
    }

    /** A provider stream: the given pieces as deltas, then usage and [DONE]. */
    private function sse(array $pieces, bool $usage = true): string
    {
        $out = '';
        foreach ($pieces as $piece) {
            $out .= 'data: '.json_encode(['choices' => [['delta' => ['content' => $piece]]]])."\n\n";
        }
        if ($usage) {
            $out .= 'data: '.json_encode(['choices' => [], 'usage' => ['prompt_tokens' => 40, 'completion_tokens' => 12]])."\n\n";
        }

        return $out."data: [DONE]\n\n";
    }

    private function jpeg(): UploadedFile
    {
        // The smallest valid JPEG (GD is not installed in the test image, so UploadedFile::image() cannot be used).
        return UploadedFile::fake()->createWithContent('leaf.jpg', base64_decode('/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA='));
    }

    private function events(string $body): array
    {
        return collect(preg_split("/\n\n/", trim($body)))->map(fn ($e) => json_decode(substr($e, 6), true))->all();
    }

    private function fake($response): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::preventStrayRequests();
        Http::fake(['gemini.test/*' => $response]);
    }

    private function stream(string $uri, array $data = [])
    {
        $response = $this->withToken($this->token)->post('/api/'.$uri, $data, ['Accept' => 'text/event-stream']);
        $response->assertOk();

        return $response;
    }

    public function test_helper_streams_deltas_then_a_final_done_event_and_counts_the_call(): void
    {
        $this->fake(Http::response($this->sse(['Check the ', 'soil first.'])));
        $response = $this->stream('helper/stream', ['plant_id' => $this->plant, 'question' => 'Why yellow?']);
        $this->assertStringContainsString('text/event-stream', $response->headers->get('Content-Type'));
        $this->assertSame('no', $response->headers->get('X-Accel-Buffering'));
        $events = $this->events($response->streamedContent());
        $this->assertSame(['delta', 'delta', 'done'], array_column($events, 'type'));
        $this->assertSame('Check the ', $events[0]['text']);
        $this->assertSame('ai', $events[2]['mode']);
        $this->assertSame('Check the soil first.', $events[2]['answer']);
        $this->assertArrayHasKey('care', $events[2]);
        Http::assertSent(fn ($r) => $r->url() === 'https://gemini.test/v1beta/openai/chat/completions' && $r->hasHeader('Authorization', 'Bearer secret')
            && $r['stream'] === true && $r['reasoning_effort'] === 'minimal' && $r['max_tokens'] === 1024 && $r['stream_options']['include_usage'] === true);
        $usage = AiUsage::first();
        $this->assertSame([1, 40, 12], [$usage->units, $usage->prompt_tokens, $usage->completion_tokens]);
        $this->assertSame('api/helper/stream', $usage->feature);
    }

    public function test_helper_stream_falls_back_to_care_rules_when_the_provider_fails_or_leaks_reasoning(): void
    {
        foreach ([Http::response('', 503), Http::response($this->sse(['<think>hmm</think> answer'])), Http::response($this->sse([]))] as $response) {
            $this->fake($response);
            $events = $this->events($this->stream('helper/stream', ['plant_id' => $this->plant, 'question' => 'Why?'])->streamedContent());
            $done = end($events);
            $this->assertSame('done', $done['type']);
            $this->assertSame('care_rules', $done['mode']);
        }
        $this->assertSame(1, AiUsage::count()); // only the call that reached the provider and was billed
    }

    public function test_helper_stream_still_validates_input_and_ownership(): void
    {
        $this->withToken($this->token)->postJson('/api/helper/stream', ['plant_id' => $this->plant])->assertUnprocessable();
        $other = $this->postJson('/api/register', ['name' => 'O', 'email' => 'other-ai@example.com', 'password' => 'a-long-password'])->json('token');
        $this->flushHeaders();
        $this->withToken($other)->postJson('/api/helper/stream', ['plant_id' => $this->plant, 'question' => 'x'])->assertNotFound();
        $this->flushHeaders();
        $this->postJson('/api/helper/stream', ['plant_id' => $this->plant, 'question' => 'x'])->assertUnauthorized();
    }

    public function test_symptom_summary_streams_as_plain_text_and_rules_remain_when_ai_is_down(): void
    {
        $answers = ['symptom' => 'yellow_lower_leaves', 'soil' => 'wet', 'watering' => 'too_often'];
        $this->fake(Http::response($this->sse(['Likely too much water. ', 'Check drainage first.'])));
        $events = $this->events($this->stream('plants/'.$this->plant.'/symptoms/explain/stream', $answers)->streamedContent());
        $done = end($events);
        $this->assertSame('ai', $done['mode']);
        $this->assertSame('Likely too much water. Check drainage first.', $done['summary']);
        $this->assertSame('overwatering', $done['causes'][0]['id']);
        $this->fake(Http::response('', 500));
        $events = $this->events($this->stream('plants/'.$this->plant.'/symptoms/explain/stream', $answers)->streamedContent());
        $done = end($events);
        $this->assertSame('rules', $done['mode']);
        $this->assertStringContainsString('too much water', $done['summary']);
    }


    public function test_photo_check_sends_an_inline_image_streams_and_stores_nothing(): void
    {
        $this->fake(Http::response($this->sse(['What I see: ', 'yellow leaves.'])));
        $photo = $this->jpeg();
        $events = $this->events($this->stream('plants/'.$this->plant.'/photo-check', ['photo' => $photo, 'note' => 'Started last week'])->streamedContent());
        $this->assertSame(['delta', 'delta', 'done'], array_column($events, 'type'));
        $this->assertSame('ai', $events[2]['mode']);
        Http::assertSent(function ($request) {
            $parts = $request['messages'][1]['content'];
            $context = json_decode($parts[0]['text'], true);

            return $parts[1]['type'] === 'image_url' && str_starts_with($parts[1]['image_url']['url'], 'data:image/jpeg;base64,')
                && $context['note_from_grower'] === 'Started last week' && $context['plant']['species'] === 'basil'
                && ! isset($context['user']) && ! isset($context['space']['latitude']);
        });
        $this->assertSame(3, AiUsage::first()->units);
        $this->assertSame([], array_values(array_diff(\Illuminate\Support\Facades\Storage::disk('local')->allFiles(), ['.gitignore'])));
    }

    public function test_photo_check_rejects_non_images_oversize_files_and_other_peoples_plants(): void
    {
        $uri = '/api/plants/'.$this->plant.'/photo-check';
        $json = ['Accept' => 'application/json'];
        $this->withToken($this->token)->post($uri, ['photo' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')], $json)->assertUnprocessable();
        $this->withToken($this->token)->post($uri, ['photo' => UploadedFile::fake()->create('big.jpg', 7000, 'image/jpeg')], $json)->assertUnprocessable();
        $this->withToken($this->token)->post($uri, [], $json)->assertUnprocessable();
        $other = $this->postJson('/api/register', ['name' => 'O', 'email' => 'other-photo@example.com', 'password' => 'a-long-password'])->json('token');
        $this->flushHeaders();
        $this->withToken($other)->post($uri, ['photo' => $this->jpeg()], $json)->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_photo_check_says_so_when_the_ai_is_unavailable(): void
    {
        $this->fake(Http::response('', 500));
        $events = $this->events($this->stream('plants/'.$this->plant.'/photo-check', ['photo' => $this->jpeg()])->streamedContent());
        $this->assertSame('unavailable', end($events)['mode']);
    }

    public function test_allowance_is_counted_per_month_and_over_it_features_use_rules_without_calling_the_provider(): void
    {
        config(['garden.ai_monthly_allowance' => 4]);
        $user = User::first();
        AiUsage::create(['user_id' => $user->id, 'feature' => 'helper', 'units' => 1, 'created_at' => now()->subMonths(2)]);
        $this->withToken($this->token)->getJson('/api/ai/usage')->assertOk()->assertJsonPath('used', 0)->assertJsonPath('limit', 4);
        AiUsage::create(['user_id' => $user->id, 'feature' => 'helper', 'units' => 2, 'created_at' => now()]);
        $this->withToken($this->token)->getJson('/api/ai/usage')->assertJsonPath('used', 2);
        // 2 used plus 3 for a photo is over 4, so the photo is refused without calling the provider.
        $this->fake(Http::response($this->sse(['ok'])));
        $events = $this->events($this->stream('plants/'.$this->plant.'/photo-check', ['photo' => $this->jpeg()])->streamedContent());
        $this->assertSame('limit', end($events)['mode']);
        Http::assertNothingSent();
        // A text call (1 unit) still fits: 2 + 1 <= 4.
        $this->fake(Http::response(['choices' => [['message' => ['content' => 'Fine.']]], 'usage' => ['prompt_tokens' => 5, 'completion_tokens' => 2]]));
        $this->withToken($this->token)->postJson('/api/helper', ['plant_id' => $this->plant, 'question' => 'Hi'])->assertJsonPath('mode', 'ai');
        // 3 used: one more still fits (the limit is inclusive), then it is exhausted and the rule text is returned.
        $this->withToken($this->token)->postJson('/api/helper', ['plant_id' => $this->plant, 'question' => 'Hi'])->assertJsonPath('mode', 'ai');
        $this->withToken($this->token)->postJson('/api/helper', ['plant_id' => $this->plant, 'question' => 'Hi'])->assertJsonPath('mode', 'care_rules');
        Http::assertSentCount(2);
    }

    public function test_suggestion_explanations_can_be_switched_off(): void
    {
        $space = $this->withToken($this->token)->getJson('/api/garden')->json('spaces.0.id');
        $this->withToken($this->token)->patchJson('/api/me/preferences', ['ai_explanations' => false])->assertOk()->assertJsonPath('ai_explanations', false);
        $this->fake(Http::response(['choices' => [['message' => ['content' => '{}']]]]));
        $this->withToken($this->token)->postJson('/api/plant-suggestions', ['space_id' => $space, 'planting_date' => now()->toDateString()])->assertOk()->assertJsonPath('mode', 'rules');
        Http::assertNothingSent();
    }
}
