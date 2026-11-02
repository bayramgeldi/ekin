<?php

namespace Tests\Feature;

use App\Models\AiUsage;
use App\Models\User;
use App\Services\RevenueCat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Pro bought in the store: the server asks RevenueCat what a person is entitled to, and never believes the app or a webhook body. */
class BillingTest extends TestCase
{
    use RefreshDatabase;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        config(['garden.revenuecat_secret_key' => 'sk_test_secret', 'garden.revenuecat_webhook_secret' => 'whsec_test', 'garden.revenuecat_entitlement' => 'pro',
            'garden.ai_free_allowance' => 3, 'garden.ai_monthly_allowance' => 10]);
        Http::preventStrayRequests();
        $this->token = $this->postJson('/api/register', ['name' => 'G', 'email' => 'buyer@example.com', 'password' => 'a-long-password'])->assertCreated()->json('token');
    }

    private function buyer(): User
    {
        return User::where('email', 'buyer@example.com')->firstOrFail();
    }

    private function revenueCat($response, ?string $forId = null): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::preventStrayRequests();
        Http::fake([($forId ? 'api.revenuecat.com/v1/subscribers/'.$forId : 'api.revenuecat.com/*') => $response, 'api.revenuecat.com/*' => $response]);
    }

    private function entitlement(?string $expires, string $product = 'ekin_pro_monthly'): array
    {
        return ['subscriber' => ['entitlements' => ['pro' => ['expires_date' => $expires, 'product_identifier' => $product]]]];
    }

    private function sync()
    {
        return $this->withToken($this->token)->postJson('/api/billing/sync');
    }

    private function webhook(array $event, ?string $authorization = 'Bearer whsec_test')
    {
        $this->flushHeaders();

        return $this->postJson('/api/webhooks/revenuecat', ['event' => $event], $authorization ? ['Authorization' => $authorization] : []);
    }

    // ---- syncing from the app

    public function test_a_purchase_is_confirmed_with_revenuecat_and_raises_the_allowance(): void
    {
        $until = now()->addMonth()->startOfSecond();
        $this->revenueCat(Http::response($this->entitlement($until->toIso8601String())));
        $r = $this->sync()->assertOk()->assertJsonPath('plan', 'pro')->assertJsonPath('plan_source', 'store')->assertJsonPath('limit', 10)->assertJsonPath('free_limit', 3);
        $this->assertEqualsWithDelta($until->timestamp, strtotime($r->json('plan_expires_at')), 2);
        $user = $this->buyer();
        $this->assertSame('ekin_pro_monthly', $user->store_product);
        $this->assertTrue($user->hasStorePro() && $user->isPro());
        Http::assertSent(fn ($request) => $request->method() === 'GET' && $request->url() === 'https://api.revenuecat.com/v1/subscribers/ekin_'.$user->id && $request->hasHeader('Authorization', 'Bearer sk_test_secret'));
        Http::assertSentCount(1);
    }

    public function test_an_expired_missing_or_unknown_entitlement_means_free_and_clears_an_earlier_purchase(): void
    {
        $this->buyer()->forceFill(['store_pro_until' => now()->addDays(3), 'store_product' => 'old'])->save();
        $this->revenueCat(Http::response($this->entitlement(now()->subDay()->toIso8601String())));
        $this->sync()->assertOk()->assertJsonPath('plan', 'free')->assertJsonPath('plan_source', null)->assertJsonPath('limit', 3);
        $this->assertNull($this->buyer()->store_pro_until);
        $this->assertNull($this->buyer()->store_product);
        $this->buyer()->forceFill(['store_pro_until' => now()->addDays(3)])->save();
        $this->revenueCat(Http::response(['subscriber' => ['entitlements' => []]]));
        $this->sync()->assertOk()->assertJsonPath('plan', 'free');
        $this->buyer()->forceFill(['store_pro_until' => now()->addDays(3)])->save();
        $this->revenueCat(Http::response(['message' => 'not found'], 404));
        $this->sync()->assertOk()->assertJsonPath('plan', 'free');
        // An entitlement under another name is not Pro.
        $this->revenueCat(Http::response(['subscriber' => ['entitlements' => ['other' => ['expires_date' => now()->addYear()->toIso8601String(), 'product_identifier' => 'x']]]]));
        $this->sync()->assertOk()->assertJsonPath('plan', 'free');
    }

    public function test_a_lifetime_entitlement_without_an_end_date_is_pro_for_good(): void
    {
        $this->revenueCat(Http::response($this->entitlement(null, 'ekin_pro_lifetime')));
        $r = $this->sync()->assertOk()->assertJsonPath('plan', 'pro');
        $this->assertStringStartsWith('2100-01-01', $r->json('plan_expires_at'));
    }

    public function test_if_revenuecat_cannot_be_reached_nothing_changes_and_the_person_is_told_how_to_recover(): void
    {
        $this->buyer()->forceFill(['store_pro_until' => now()->addDays(3), 'store_product' => 'keep'])->save();
        foreach ([Http::response('', 500), Http::response(['message' => 'bad key'], 401)] as $response) {
            $this->revenueCat($response);
            $r = $this->sync()->assertStatus(502);
            $this->assertStringContainsString('Restore purchases', $r->json('message'));
            $this->assertTrue($this->buyer()->hasStorePro());
            $this->assertSame('keep', $this->buyer()->store_product);
        }
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::preventStrayRequests();
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('timed out'));
        $this->sync()->assertStatus(502);
        $this->assertTrue($this->buyer()->hasStorePro());
    }

    public function test_without_a_revenuecat_key_the_endpoint_says_purchases_are_off_and_calls_nothing(): void
    {
        config(['garden.revenuecat_secret_key' => '']);
        $this->sync()->assertStatus(503);
        Http::assertNothingSent();
        $this->flushHeaders();
        $this->postJson('/api/billing/sync')->assertUnauthorized();
    }

    public function test_syncing_is_rate_limited(): void
    {
        $this->revenueCat(Http::response($this->entitlement(now()->addMonth()->toIso8601String())));
        foreach (range(1, 10) as $i) {
            $this->sync()->assertOk();
        }
        $this->sync()->assertTooManyRequests();
    }

    // ---- store and granted Pro are kept apart

    public function test_a_store_sync_never_removes_pro_an_admin_granted_and_ending_the_grant_never_removes_a_purchase(): void
    {
        $user = $this->buyer();
        $user->forceFill(['plan' => 'pro', 'plan_expires_at' => now()->addDays(20)])->save();
        $this->revenueCat(Http::response(['subscriber' => ['entitlements' => []]]));
        $this->sync()->assertOk()->assertJsonPath('plan', 'pro')->assertJsonPath('plan_source', 'granted');
        $this->revenueCat(Http::response($this->entitlement(now()->addDays(40)->toIso8601String())));
        $r = $this->sync()->assertOk()->assertJsonPath('plan_source', 'store');
        $this->assertEqualsWithDelta(now()->addDays(40)->timestamp, strtotime($r->json('plan_expires_at')), 5);
        $user = $this->buyer();
        $user->forceFill(['plan' => 'free', 'plan_expires_at' => null])->save();
        $this->assertTrue($user->fresh()->isPro());
        $this->assertSame('store', $user->fresh()->proSource());
    }

    public function test_pro_source_and_end_date_follow_whichever_applies(): void
    {
        $u = new User;
        $this->assertNull($u->proSource());
        $this->assertNull($u->proUntil());
        $u->plan = 'pro';
        $this->assertSame('granted', $u->proSource());
        $this->assertNull($u->proUntil());
        $u->plan_expires_at = now()->addDays(5);
        $u->store_pro_until = now()->addDays(9);
        $this->assertSame('store', $u->proSource());
        $this->assertEqualsWithDelta(now()->addDays(9)->timestamp, $u->proUntil()->timestamp, 2);
        $u->store_pro_until = now()->subDay();
        $this->assertSame('granted', $u->proSource());
        $u->plan_expires_at = now()->subDay();
        $this->assertFalse($u->isPro());
    }

    public function test_the_usage_summary_says_where_pro_comes_from_and_the_plan_columns_cannot_be_edited_by_the_person(): void
    {
        $this->withToken($this->token)->getJson('/api/ai/usage')->assertOk()->assertJsonPath('plan', 'free')->assertJsonPath('plan_source', null);
        $this->withToken($this->token)->patchJson('/api/me', ['reminder_hour' => 9, 'store_pro_until' => now()->addYear()->toDateString(), 'plan' => 'pro'])->assertOk();
        $this->withToken($this->token)->patchJson('/api/me/preferences', ['store_pro_until' => now()->addYear()->toDateString(), 'plan' => 'pro']);
        $this->assertFalse($this->buyer()->isPro());
        $user = $this->withToken($this->token)->getJson('/api/garden')->json('user');
        foreach (['store_pro_until', 'store_product', 'store_synced_at'] as $hidden) {
            $this->assertArrayNotHasKey($hidden, $user);
        }
    }

    // ---- the webhook

    public function test_the_webhook_needs_the_shared_secret(): void
    {
        $event = ['id' => 'e1', 'type' => 'INITIAL_PURCHASE', 'app_user_id' => 'ekin_'.$this->buyer()->id];
        $this->webhook($event, null)->assertUnauthorized();
        $this->webhook($event, 'Bearer wrong')->assertUnauthorized();
        $this->webhook($event, 'whsec_test')->assertUnauthorized();
        $this->assertSame(0, DB::table('billing_events')->count());
        Http::assertNothingSent();
        config(['garden.revenuecat_webhook_secret' => '']);
        $this->webhook($event, 'Bearer ')->assertStatus(503);
    }

    public function test_a_webhook_is_only_a_nudge_the_server_asks_revenuecat_and_ignores_what_the_body_claims(): void
    {
        $id = $this->buyer()->id;
        $this->revenueCat(Http::response($this->entitlement(now()->addMonth()->toIso8601String())));
        $this->webhook(['id' => 'e-buy', 'type' => 'INITIAL_PURCHASE', 'app_user_id' => 'ekin_'.$id, 'product_id' => 'ekin_pro_monthly', 'expiration_at_ms' => now()->addYears(50)->getTimestampMs()])->assertOk()->assertJsonPath('ok', true);
        $this->assertTrue($this->buyer()->hasStorePro());
        $this->assertEqualsWithDelta(now()->addMonth()->timestamp, $this->buyer()->store_pro_until->timestamp, 5); // not the 50 years the body claimed
        $row = DB::table('billing_events')->first();
        $this->assertSame(['revenuecat', 'e-buy', 'INITIAL_PURCHASE', $id, 'synced', 'ekin_pro_monthly'], [$row->provider, $row->event_id, $row->type, $row->user_id, $row->outcome, $row->product]);
        // A body that claims Pro while RevenueCat says otherwise leaves the person free.
        $this->revenueCat(Http::response(['subscriber' => ['entitlements' => []]]));
        $this->webhook(['id' => 'e-expire', 'type' => 'EXPIRATION', 'app_user_id' => 'ekin_'.$id, 'expiration_at_ms' => now()->addYear()->getTimestampMs()])->assertOk();
        $this->assertFalse($this->buyer()->hasStorePro());
    }

    public function test_a_repeated_delivery_is_recorded_once_and_unknown_people_are_ignored(): void
    {
        $id = $this->buyer()->id;
        $this->revenueCat(Http::response($this->entitlement(now()->addMonth()->toIso8601String())));
        $event = ['id' => 'e-twice', 'type' => 'RENEWAL', 'app_user_id' => 'ekin_'.$id];
        $this->webhook($event)->assertOk()->assertJsonPath('duplicate', false);
        $this->webhook($event)->assertOk()->assertJsonPath('duplicate', true);
        $this->assertSame(1, DB::table('billing_events')->where('event_id', 'e-twice')->count());
        $this->webhook(['id' => 'e-anon', 'type' => 'INITIAL_PURCHASE', 'app_user_id' => '$RCAnonymousID:abc123'])->assertOk();
        $this->webhook(['id' => 'e-test', 'type' => 'TEST', 'app_user_id' => 'ekin_999999'])->assertOk();
        $this->assertSame('ignored', DB::table('billing_events')->where('event_id', 'e-anon')->value('outcome'));
        $this->assertSame('ignored', DB::table('billing_events')->where('event_id', 'e-test')->value('outcome'));
    }

    public function test_a_transfer_checks_every_ekin_account_named_and_aliases_count(): void
    {
        $id = $this->buyer()->id;
        $other = new User(['name' => 'O', 'email' => 'other-buyer@example.com', 'password' => 'a-long-password']);
        $other->forceFill(['email_verified_at' => now()])->save();
        $this->revenueCat(Http::response($this->entitlement(now()->addMonth()->toIso8601String())));
        $this->webhook(['id' => 'e-move', 'type' => 'TRANSFER', 'app_user_id' => '$RCAnonymousID:zzz', 'original_app_user_id' => '$RCAnonymousID:zzz',
            'aliases' => ['$RCAnonymousID:zzz', 'ekin_'.$id], 'transferred_to' => ['ekin_'.$other->id], 'transferred_from' => ['ekin_'.$id]])->assertOk();
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/subscribers/ekin_'.$id));
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/subscribers/ekin_'.$other->id));
    }

    public function test_when_revenuecat_cannot_be_asked_the_webhook_answers_500_so_it_is_delivered_again(): void
    {
        $this->revenueCat(Http::response('', 503));
        $this->webhook(['id' => 'e-retry', 'type' => 'RENEWAL', 'app_user_id' => 'ekin_'.$this->buyer()->id])->assertStatus(500)->assertJsonPath('ok', false);
        $this->assertSame('failed', DB::table('billing_events')->where('event_id', 'e-retry')->value('outcome'));
    }

    public function test_malformed_webhook_bodies_are_rejected(): void
    {
        $this->flushHeaders();
        $this->postJson('/api/webhooks/revenuecat', [], ['Authorization' => 'Bearer whsec_test'])->assertUnprocessable();
        $this->postJson('/api/webhooks/revenuecat', ['event' => ['type' => 'RENEWAL']], ['Authorization' => 'Bearer whsec_test'])->assertUnprocessable();
        $this->postJson('/api/webhooks/revenuecat', ['event' => 'nope'], ['Authorization' => 'Bearer whsec_test'])->assertUnprocessable();
    }

    // ---- identity and cleanup

    public function test_ids_round_trip_and_foreign_ids_are_not_ours(): void
    {
        $u = new User;
        $u->id = 42;
        $this->assertSame('ekin_42', RevenueCat::appUserId($u));
        $this->assertSame(42, RevenueCat::userIdFrom('ekin_42'));
        foreach (['$RCAnonymousID:abc', 'ekin_', 'ekin_4x', 'user_42', '', null, 'ekin_1234567890123456789012'] as $foreign) {
            $this->assertNull(RevenueCat::userIdFrom($foreign));
        }
    }

    public function test_deleting_an_account_also_removes_the_revenuecat_record_but_never_blocks_on_it(): void
    {
        $id = $this->buyer()->id;
        $this->revenueCat(Http::response('', 500));
        $this->withToken($this->token)->deleteJson('/api/account', ['password' => 'a-long-password'])->assertNoContent();
        $this->assertNull(User::find($id));
        Http::assertSent(fn ($r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/subscribers/ekin_'.$id) && $r->hasHeader('Authorization', 'Bearer sk_test_secret'));
        $this->assertSame(0, AiUsage::count());
    }

    public function test_accounts_are_deleted_normally_when_purchases_are_not_set_up(): void
    {
        config(['garden.revenuecat_secret_key' => '']);
        $this->withToken($this->token)->deleteJson('/api/account', ['password' => 'a-long-password'])->assertNoContent();
        Http::assertNothingSent();
    }
}
