<?php

namespace Tests\Feature;

use App\Models\AiUsage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** AI needs a confirmed email (or Google sign-in); free accounts get a small monthly allowance, then the paywall. */
class AiAccessTest extends TestCase
{
    use RefreshDatabase;

    private string $token;

    private int $plant;

    protected function setUp(): void
    {
        parent::setUp();
        config(['garden.ai_base_url' => 'https://gemini.test/v1', 'garden.ai_model' => 'm', 'garden.ai_key' => 'k', 'garden.ai_require_verified' => true,
            'garden.ai_free_allowance' => 3, 'garden.ai_monthly_allowance' => 10, 'garden.entitlement_dev_unlock' => false]);
        Http::preventStrayRequests();
        $this->token = $this->postJson('/api/register', ['name' => 'G', 'email' => 'gate@example.com', 'password' => 'a-long-password'])->assertCreated()->json('token');
        $space = $this->withToken($this->token)->postJson('/api/spaces', ['name' => 'Pot', 'kind' => 'pot', 'exposure' => 'sun', 'indoors' => true, 'drainage' => true, 'timezone' => 'UTC', 'volume_litres' => 10])->json('id');
        $this->plant = $this->withToken($this->token)->postJson('/api/plants', ['space_id' => $space, 'name' => 'Basil', 'species' => 'basil', 'planted_at' => now()->toDateString()])->assertCreated()->json('id');
    }

    private function user(): User
    {
        return User::where('email', 'gate@example.com')->firstOrFail();
    }

    private function ai(string $answer = 'Check the soil.'): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(['gemini.test/*' => Http::response(['choices' => [['message' => ['content' => $answer]]], 'usage' => ['prompt_tokens' => 5, 'completion_tokens' => 2]])]);
    }

    private function ask()
    {
        return $this->withToken($this->token)->postJson('/api/helper', ['plant_id' => $this->plant, 'question' => 'Why?']);
    }

    private function jpeg(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('leaf.jpg', base64_decode('/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA='));
    }

    public function test_an_unconfirmed_account_gets_rule_text_a_verify_header_and_no_provider_call(): void
    {
        $this->ai();
        $this->ask()->assertOk()->assertJsonPath('mode', 'care_rules')->assertHeader('X-Ai-Block', 'verify');
        Http::assertNothingSent();
        $this->assertSame(0, AiUsage::count());
        $this->withToken($this->token)->getJson('/api/ai/usage')->assertOk()->assertJsonPath('blocked', 'verify')->assertJsonPath('plan', 'free');
    }

    public function test_confirming_the_email_or_signing_in_with_google_unlocks_ai(): void
    {
        $this->ai();
        $this->user()->forceFill(['email_verified_at' => now()])->save();
        $this->ask()->assertOk()->assertJsonPath('mode', 'ai')->assertHeaderMissing('X-Ai-Block');
        // A Google-linked account counts even without the timestamp.
        $this->user()->forceFill(['email_verified_at' => null, 'firebase_uid' => 'g-1'])->save();
        $this->ask()->assertOk()->assertJsonPath('mode', 'ai');
    }

    public function test_the_free_allowance_runs_out_into_a_limit_header_and_pro_raises_it(): void
    {
        $this->user()->forceFill(['email_verified_at' => now()])->save();
        $this->ai();
        foreach (range(1, 3) as $i) {
            $this->ask()->assertOk()->assertJsonPath('mode', 'ai');
        }
        $this->ask()->assertOk()->assertJsonPath('mode', 'care_rules')->assertHeader('X-Ai-Block', 'limit');
        Http::assertSentCount(3);
        $this->withToken($this->token)->getJson('/api/ai/usage')->assertJsonPath('used', 3)->assertJsonPath('limit', 3)->assertJsonPath('blocked', 'limit')->assertJsonPath('pro_limit', 10);
        // Pro raises the ceiling; an ended Pro falls back to the free one.
        $this->user()->forceFill(['plan' => 'pro', 'plan_expires_at' => now()->addDay()])->save();
        $this->ask()->assertOk()->assertJsonPath('mode', 'ai');
        $this->withToken($this->token)->getJson('/api/ai/usage')->assertJsonPath('limit', 10)->assertJsonPath('plan', 'pro');
        $this->user()->forceFill(['plan_expires_at' => now()->subMinute()])->save();
        $this->ask()->assertOk()->assertHeader('X-Ai-Block', 'limit');
        $this->withToken($this->token)->getJson('/api/ai/usage')->assertJsonPath('plan', 'free');
    }

    public function test_the_allowance_resets_each_month(): void
    {
        $this->user()->forceFill(['email_verified_at' => now()])->save();
        AiUsage::create(['user_id' => $this->user()->id, 'feature' => 'x', 'units' => 3, 'created_at' => now()->startOfMonth()->subMonth()]);
        $this->ai();
        $this->ask()->assertOk()->assertJsonPath('mode', 'ai');
    }

    public function test_streamed_answers_and_photo_features_say_why_they_fell_back(): void
    {
        $this->ai();
        $stream = $this->withToken($this->token)->post('/api/helper/stream', ['plant_id' => $this->plant, 'question' => 'Why?'], ['Accept' => 'text/event-stream'])->assertOk();
        $this->assertStringContainsString('"ai_block":"verify"', $stream->streamedContent());
        $photo = $this->withToken($this->token)->post("/api/plants/{$this->plant}/photo-check", ['photo' => $this->jpeg()], ['Accept' => 'text/event-stream'])->assertOk();
        $this->assertStringContainsString('"mode":"verify"', $photo->streamedContent());
        $this->withToken($this->token)->post('/api/plants/identify', ['photo' => $this->jpeg()], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('mode', 'verify')->assertJsonPath('ai_block', 'verify');
        $this->user()->forceFill(['email_verified_at' => now()])->save();
        AiUsage::create(['user_id' => $this->user()->id, 'feature' => 'x', 'units' => 3, 'created_at' => now()]);
        $this->withToken($this->token)->post('/api/plants/identify', ['photo' => $this->jpeg()], ['Accept' => 'application/json'])->assertJsonPath('mode', 'limit');
        Http::assertNothingSent();
    }

    public function test_the_dev_unlock_exists_only_when_switched_on(): void
    {
        $this->withToken($this->token)->postJson('/api/dev/plan', ['plan' => 'pro'])->assertNotFound();
        $this->assertFalse($this->user()->isPro());
        config(['garden.entitlement_dev_unlock' => true]);
        $this->withToken($this->token)->getJson('/api/ai/usage')->assertJsonPath('dev_unlock', true);
        $this->withToken($this->token)->postJson('/api/dev/plan', ['plan' => 'pro'])->assertOk()->assertJsonPath('plan', 'pro')->assertJsonPath('limit', 10);
        $this->assertTrue($this->user()->isPro());
        $this->withToken($this->token)->postJson('/api/dev/plan', ['plan' => 'free'])->assertOk()->assertJsonPath('plan', 'free');
        $this->withToken($this->token)->postJson('/api/dev/plan', ['plan' => 'gold'])->assertUnprocessable();
        $this->flushHeaders();
        $this->postJson('/api/dev/plan', ['plan' => 'pro'])->assertUnauthorized();
    }

    public function test_the_user_payload_says_whether_they_are_pro_and_the_plan_cannot_be_self_edited(): void
    {
        $this->withToken($this->token)->getJson('/api/garden')->assertOk()->assertJsonPath('user.is_pro', false);
        $this->withToken($this->token)->patchJson('/api/me', ['reminder_hour' => 9, 'plan' => 'pro'])->assertOk();
        $this->withToken($this->token)->patchJson('/api/me/preferences', ['plan' => 'pro']);
        $this->assertFalse($this->user()->fresh()->isPro());
    }

    public function test_the_gate_can_be_switched_off_for_local_models(): void
    {
        config(['garden.ai_require_verified' => false]);
        $this->ai();
        $this->ask()->assertOk()->assertJsonPath('mode', 'ai');
    }
}
