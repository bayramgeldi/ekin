<?php

namespace Tests\Feature;

use App\Models\CareTask;
use App\Models\EventAction;
use App\Models\User;
use App\Services\FirebaseIdentityVerifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AccountTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
    }

    private function register(string $email = 'acct@example.com', string $password = 'a-long-password'): string
    {
        return $this->postJson('/api/register', ['name' => 'G', 'email' => $email, 'password' => $password])->assertCreated()->json('token');
    }

    private function garden(string $token): array
    {
        $space = $this->withToken($token)->postJson('/api/spaces', ['name' => 'Pot', 'kind' => 'pot', 'exposure' => 'sun', 'indoors' => true, 'drainage' => true, 'timezone' => 'UTC', 'volume_litres' => 10])->assertCreated()->json('id');
        $plant = $this->withToken($token)->postJson('/api/plants', ['space_id' => $space, 'name' => 'Basil', 'species' => 'basil', 'planted_at' => now()->subDays(2)->toDateString()])->assertCreated()->json('id');

        return [$space, $plant];
    }

    /** The six-digit code from the most recent email sent through the array mailer. */
    private function emailedCode(): string
    {
        $message = Mail::mailer('array')->getSymfonyTransport()->messages()->last()->getOriginalMessage();
        preg_match('/code is (\d{6})/', $message->getTextBody(), $m);

        return $m[1];
    }

    public function test_garden_returns_open_and_recent_tasks_but_not_old_history(): void
    {
        $token = $this->register();
        [, $plant] = $this->garden($token);
        CareTask::create(['plant_id' => $plant, 'kind' => 'moisture_check', 'instruction' => 'old', 'due_at' => now()->subDays(60), 'completed_at' => now()->subDays(59)]);
        CareTask::create(['plant_id' => $plant, 'kind' => 'moisture_check', 'instruction' => 'recent', 'due_at' => now()->subDays(3), 'completed_at' => now()->subDays(2)]);
        $tasks = $this->withToken($token)->getJson('/api/garden')->assertOk()->json('spaces.0.plants.0.tasks');
        $this->assertCount(2, $tasks);
        $this->assertNotContains('old', array_column($tasks, 'instruction'));
        $this->assertContains('recent', array_column($tasks, 'instruction'));
        $this->assertContains(null, array_column($tasks, 'completed_at'), 'the open check is always included');
    }

    public function test_expired_tokens_are_pruned_on_login_and_by_the_command(): void
    {
        $token = $this->register();
        $user = User::firstOrFail();
        DB::table('api_tokens')->insert(['user_id' => $user->id, 'hash' => hash('sha256', 'expired-one'), 'expires_at' => now()->subDay(), 'created_at' => now(), 'updated_at' => now()]);
        $this->postJson('/api/login', ['email' => 'acct@example.com', 'password' => 'a-long-password'])->assertOk();
        $this->assertDatabaseMissing('api_tokens', ['hash' => hash('sha256', 'expired-one')]);
        DB::table('api_tokens')->insert(['user_id' => $user->id, 'hash' => hash('sha256', 'expired-two'), 'expires_at' => now()->subDay(), 'created_at' => now(), 'updated_at' => now()]);
        [, $plant] = $this->garden($token);
        EventAction::create(['plant_id' => $plant, 'event_key' => 'm-old', 'event_date' => now()->subDays(61)->toDateString(), 'action' => 'done']);
        EventAction::create(['plant_id' => $plant, 'event_key' => 'm-new', 'event_date' => now()->subDays(10)->toDateString(), 'action' => 'done']);
        $this->artisan('ekin:prune-tokens')->assertSuccessful();
        $this->assertDatabaseMissing('event_actions', ['event_key' => 'm-old']);
        $this->assertDatabaseHas('event_actions', ['event_key' => 'm-new']);
        $this->assertDatabaseMissing('api_tokens', ['hash' => hash('sha256', 'expired-two')]);
        $this->assertDatabaseHas('api_tokens', ['hash' => hash('sha256', $token)]);
    }

    public function test_sign_out_everywhere_revokes_every_session(): void
    {
        $first = $this->register();
        $second = $this->postJson('/api/login', ['email' => 'acct@example.com', 'password' => 'a-long-password'])->json('token');
        $this->withToken($first)->getJson('/api/garden')->assertOk();
        $this->withToken($first)->postJson('/api/logout-everywhere')->assertNoContent();
        $this->withToken($first)->getJson('/api/garden')->assertUnauthorized();
        $this->withToken($second)->getJson('/api/garden')->assertUnauthorized();
    }

    public function test_export_contains_only_the_owners_data(): void
    {
        $token = $this->register();
        [$space, $plant] = $this->garden($token);
        EventAction::create(['plant_id' => $plant, 'event_key' => 'm-1', 'event_date' => now()->toDateString(), 'action' => 'done']);
        $other = $this->register('other@example.com');
        $this->garden($other);
        $r = $this->withToken($token)->getJson('/api/account/export')->assertOk();
        $r->assertJsonPath('account.email', 'acct@example.com')->assertJsonCount(1, 'spaces')->assertJsonCount(1, 'event_actions')->assertJsonPath('spaces.0.plants.0.name', 'Basil');
        $this->assertStringContainsString('attachment', $r->headers->get('Content-Disposition'));
        $this->assertStringNotContainsString('password', json_encode($r->json()));
        $this->assertSame($space, $r->json('spaces.0.id'));
    }

    public function test_account_deletion_requires_confirmation_and_removes_everything(): void
    {
        $token = $this->register();
        $this->garden($token);
        $other = $this->register('keep@example.com');
        $this->garden($other);
        $this->withToken($token)->deleteJson('/api/account')->assertForbidden();
        $this->withToken($token)->deleteJson('/api/account', ['password' => 'wrong-password-x'])->assertForbidden();
        $this->assertDatabaseCount('users', 2);
        $this->withToken($token)->deleteJson('/api/account', ['password' => 'a-long-password'])->assertNoContent();
        $this->assertDatabaseCount('users', 1);
        $this->assertSame(1, DB::table('spaces')->count());
        $this->assertSame(1, DB::table('plants')->count());
        $this->assertSame(1, DB::table('care_tasks')->count());
        $this->assertSame(1, DB::table('api_tokens')->count());
        $this->withToken($token)->getJson('/api/garden')->assertUnauthorized();
    }

    public function test_google_account_deletion_needs_a_fresh_matching_google_identity(): void
    {
        $token = $this->register('g@example.com');
        User::firstOrFail()->forceFill(['firebase_uid' => 'uid-1'])->save();
        $this->mock(FirebaseIdentityVerifier::class, function ($mock) {
            $mock->shouldReceive('verify')->with('good')->andReturn(['uid' => 'uid-1', 'email' => 'g@example.com', 'name' => 'G']);
            $mock->shouldReceive('verify')->with('other')->andReturn(['uid' => 'uid-2', 'email' => 'g@example.com', 'name' => 'G']);
        });
        $this->withToken($token)->deleteJson('/api/account', ['id_token' => 'other'])->assertForbidden();
        $this->assertDatabaseCount('users', 1);
        $this->mock(\Kreait\Firebase\Contract\Auth::class)->shouldReceive('deleteUser')->once()->with('uid-1');
        $this->withToken($token)->deleteJson('/api/account', ['id_token' => 'good'])->assertNoContent();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_account_deletion_succeeds_even_if_firebase_cleanup_fails(): void
    {
        $token = $this->register('fb@example.com');
        User::firstOrFail()->forceFill(['firebase_uid' => 'uid-9'])->save();
        $this->mock(\Kreait\Firebase\Contract\Auth::class)->shouldReceive('deleteUser')->once()->andThrow(new \RuntimeException('firebase unreachable'));
        $this->withToken($token)->deleteJson('/api/account', ['password' => 'a-long-password'])->assertNoContent();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_password_reset_with_emailed_code(): void
    {
        $token = $this->register('reset@example.com');
        $this->postJson('/api/password/forgot', ['email' => 'RESET@example.com'])->assertStatus(202);
        $code = $this->emailedCode();
        $this->assertDatabaseHas('password_reset_tokens', ['email' => 'reset@example.com']);

        $wrong = $code === '000000' ? '111111' : '000000';
        $this->postJson('/api/password/reset', ['email' => 'reset@example.com', 'code' => $wrong, 'password' => 'new-long-password'])->assertUnprocessable();
        $this->postJson('/api/password/reset', ['email' => 'reset@example.com', 'code' => $code, 'password' => 'short'])->assertUnprocessable();
        $this->postJson('/api/password/reset', ['email' => 'reset@example.com', 'code' => $code, 'password' => 'new-long-password'])->assertNoContent();
        $this->withToken($token)->getJson('/api/garden')->assertUnauthorized();
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'reset@example.com']);
        $this->flushHeaders();
        $this->postJson('/api/login', ['email' => 'reset@example.com', 'password' => 'new-long-password'])->assertOk();
        $this->postJson('/api/login', ['email' => 'reset@example.com', 'password' => 'a-long-password'])->assertUnauthorized();
        $this->postJson('/api/password/reset', ['email' => 'reset@example.com', 'code' => $code, 'password' => 'another-long-password'])->assertUnprocessable();
    }

    public function test_email_verification_with_an_emailed_code(): void
    {
        $token = $this->register('verify@example.com');
        $this->assertFalse($this->withToken($token)->getJson('/api/garden')->json('user.email_verified'));
        $this->withToken($token)->postJson('/api/email/verification')->assertStatus(202);
        $code = $this->emailedCode();
        $this->assertStringContainsString('verification code', Mail::mailer('array')->getSymfonyTransport()->messages()->last()->getOriginalMessage()->getTextBody());

        $wrong = $code === '000000' ? '111111' : '000000';
        $this->withToken($token)->postJson('/api/email/verify', ['code' => $wrong])->assertUnprocessable();
        $this->withToken($token)->postJson('/api/email/verify', ['code' => 'abc'])->assertUnprocessable();
        $this->withToken($token)->postJson('/api/email/verify', ['code' => $code])->assertOk()->assertJsonPath('email_verified', true);
        $this->assertTrue($this->withToken($token)->getJson('/api/garden')->json('user.email_verified'));
        $this->assertDatabaseMissing('email_verifications', ['email' => 'verify@example.com']);
        $this->withToken($token)->postJson('/api/email/verification')->assertUnprocessable();
        $this->withToken($token)->postJson('/api/email/verify', ['code' => $code])->assertUnprocessable();
    }

    public function test_verification_codes_lock_after_wrong_guesses_and_expire(): void
    {
        $token = $this->register('lockv@example.com');
        DB::table('email_verifications')->insert(['email' => 'lockv@example.com', 'token' => Hash::make('123456'), 'created_at' => now()]);
        for ($i = 0; $i < 5; $i++) {
            $this->withToken($token)->postJson('/api/email/verify', ['code' => '000001'])->assertUnprocessable();
        }
        $this->withToken($token)->postJson('/api/email/verify', ['code' => '123456'])->assertUnprocessable();
        Cache::flush();
        DB::table('email_verifications')->update(['created_at' => now()->subMinutes(31)]);
        $this->withToken($token)->postJson('/api/email/verify', ['code' => '123456'])->assertUnprocessable();
        $this->assertFalse($this->withToken($token)->getJson('/api/garden')->json('user.email_verified'));
    }

    public function test_reset_codes_expire_lock_after_wrong_guesses_and_do_not_reveal_accounts(): void
    {
        $this->register('lock@example.com');
        $this->postJson('/api/password/forgot', ['email' => 'nobody@example.com'])->assertStatus(202);
        $this->assertDatabaseCount('password_reset_tokens', 0);

        DB::table('password_reset_tokens')->insert(['email' => 'lock@example.com', 'token' => Hash::make('123456'), 'created_at' => now()]);
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/password/reset', ['email' => 'lock@example.com', 'code' => '000001', 'password' => 'new-long-password'])->assertUnprocessable();
        }
        $this->postJson('/api/password/reset', ['email' => 'lock@example.com', 'code' => '123456', 'password' => 'new-long-password'])->assertUnprocessable();

        Cache::flush();
        DB::table('password_reset_tokens')->update(['created_at' => now()->subMinutes(31)]);
        $this->postJson('/api/password/reset', ['email' => 'lock@example.com', 'code' => '123456', 'password' => 'new-long-password'])->assertUnprocessable();
        $this->postJson('/api/login', ['email' => 'lock@example.com', 'password' => 'a-long-password'])->assertOk();
    }
}
