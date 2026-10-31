<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\FirebaseIdentityVerifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Kreait\Firebase\Auth\UserRecord;
use Kreait\Firebase\Contract\Auth;
use Lcobucci\JWT\Configuration;
use Lcobucci\JWT\Signer\Hmac\Sha256;
use Lcobucci\JWT\Signer\Key\InMemory;
use Tests\TestCase;

class FirebaseLoginTest extends TestCase
{
    use RefreshDatabase;

    private function identity(array $extra = []): array
    {
        return array_merge(['uid' => 'google-person-1', 'email' => 'google@example.com', 'name' => 'Google grower'], $extra);
    }

    private function stub(array $identity): void
    {
        $this->mock(FirebaseIdentityVerifier::class)->shouldReceive('verify')->with('firebase-id-token')->andReturn($identity);
    }

    public function test_google_login_creates_identity_and_reuses_it_without_duplicates(): void
    {
        $this->stub($this->identity());
        $reply = $this->postJson('/api/auth/firebase', ['id_token' => 'firebase-id-token'])->assertOk()->assertJsonPath('user.google_linked', true);
        $reply->assertJsonMissingPath('user.firebase_uid')->assertJsonMissingPath('user.password');
        $token = $reply->json('token');
        $this->assertDatabaseHas('api_tokens', ['hash' => hash('sha256', $token)]);
        $this->withToken($token)->getJson('/api/garden')->assertOk();
        $this->postJson('/api/auth/firebase', ['id_token' => 'firebase-id-token'])->assertOk();
        $this->assertDatabaseCount('users', 1);
    }

    public function test_existing_password_account_requires_authenticated_linking(): void
    {
        $this->stub($this->identity());
        $token = $this->postJson('/api/register', ['name' => 'Original', 'email' => 'google@example.com', 'password' => 'original-password'])->assertCreated()->json('token');
        $this->postJson('/api/auth/firebase', ['id_token' => 'firebase-id-token'])->assertConflict();
        $this->assertNull(User::first()->firebase_uid);
        $this->withToken($token)->postJson('/api/auth/firebase/link', ['id_token' => 'firebase-id-token'])->assertOk()->assertJsonPath('user.google_linked', true);
        $this->postJson('/api/auth/firebase', ['id_token' => 'firebase-id-token'])->assertOk();
        $this->assertDatabaseCount('users', 1);
        $this->postJson('/api/login', ['email' => 'google@example.com', 'password' => 'original-password'])->assertOk();
    }

    public function test_link_cannot_attach_a_different_email_or_replace_an_identity(): void
    {
        $this->stub($this->identity());
        $token = $this->postJson('/api/register', ['name' => 'Other', 'email' => 'other@example.com', 'password' => 'original-password'])->assertCreated()->json('token');
        $this->withToken($token)->postJson('/api/auth/firebase/link', ['id_token' => 'firebase-id-token'])->assertUnprocessable();
        $user = User::first(); $user->forceFill(['email' => 'google@example.com', 'firebase_uid' => 'another-google-id'])->save();
        $this->withToken($token)->postJson('/api/auth/firebase/link', ['id_token' => 'firebase-id-token'])->assertConflict();
        $this->assertDatabaseHas('users', ['firebase_uid' => 'another-google-id']);
    }

    public function test_invalid_credentials_are_rejected_without_creating_accounts(): void
    {
        $this->postJson('/api/auth/firebase', [])->assertUnprocessable();
        $this->postJson('/api/auth/firebase/link', ['id_token' => 'anything'])->assertUnauthorized();
        $this->mock(FirebaseIdentityVerifier::class)->shouldReceive('verify')->andThrow(new \Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException('Bearer', 'Invalid identity'));
        $this->postJson('/api/auth/firebase', ['id_token' => 'invalid'])->assertUnauthorized();
        $this->assertDatabaseCount('users', 0); $this->assertDatabaseCount('api_tokens', 0);
    }

    private function claimsToken(array $claims)
    {
        $config = Configuration::forSymmetricSigner(new Sha256, InMemory::plainText(str_repeat('test-only', 8)));
        $builder = $config->builder()->relatedTo('google-person-1');
        foreach ($claims as $key => $value) { $builder = $builder->withClaim($key, $value); }
        return $builder->getToken($config->signer(), $config->signingKey());
    }

    public function test_verifier_uses_revocation_check_and_accepts_only_verified_google_users(): void
    {
        $claims = ['email' => 'GOOGLE@example.com', 'email_verified' => true, 'firebase' => ['sign_in_provider' => 'google.com']];
        $auth = \Mockery::mock(Auth::class);
        $auth->shouldReceive('verifyIdToken')->once()->with('firebase-id-token', true)->andReturn($this->claimsToken($claims));
        $auth->shouldReceive('getUser')->once()->with('google-person-1')->andReturn(UserRecord::fromResponseData(['localId' => 'google-person-1', 'createdAt' => '1600000000000', 'lastLoginAt' => '1600000000000', 'email' => 'google@example.com', 'disabled' => false]));
        $this->assertSame('google@example.com', (new FirebaseIdentityVerifier($auth))->verify('firebase-id-token')['email']);
        foreach ([array_replace($claims, ['email_verified' => false]), array_replace($claims, ['firebase' => ['sign_in_provider' => 'password']])] as $invalid) {
            $badAuth = \Mockery::mock(Auth::class);
            $badAuth->shouldReceive('verifyIdToken')->with('invalid', true)->andReturn($this->claimsToken($invalid));
            try { (new FirebaseIdentityVerifier($badAuth))->verify('invalid'); $this->fail('Invalid provider was accepted.'); }
            catch (\Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException) { $this->assertTrue(true); }
        }
    }

    public function test_verifier_rejects_expired_revoked_and_disabled_users(): void
    {
        foreach (['Expired token', 'Revoked token', 'Invalid signature'] as $reason) {
            $auth = \Mockery::mock(Auth::class);
            $auth->shouldReceive('verifyIdToken')->with('invalid', true)->andThrow(new \Kreait\Firebase\Exception\Auth\FailedToVerifyToken($reason));
            try { (new FirebaseIdentityVerifier($auth))->verify('invalid'); $this->fail('Invalid token accepted.'); }
            catch (\Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException $e) { $this->assertStringNotContainsString($reason, $e->getMessage()); }
        }
        $auth = \Mockery::mock(Auth::class);
        $auth->shouldReceive('verifyIdToken')->andReturn($this->claimsToken(['email' => 'google@example.com', 'email_verified' => true, 'firebase' => ['sign_in_provider' => 'google.com']]));
        $auth->shouldReceive('getUser')->andReturn(UserRecord::fromResponseData(['localId' => 'google-person-1', 'createdAt' => '1600000000000', 'lastLoginAt' => '1600000000000', 'disabled' => true]));
        $this->expectException(\Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException::class);
        (new FirebaseIdentityVerifier($auth))->verify('disabled');
    }

    public function test_apple_login_creates_an_account_and_reports_its_provider(): void
    {
        $this->stub($this->identity(['uid' => 'apple-person-1', 'email' => 'relay@privaterelay.appleid.com', 'provider' => 'apple.com']));
        $reply = $this->postJson('/api/auth/firebase', ['id_token' => 'firebase-id-token'])->assertOk()
            ->assertJsonPath('user.sign_in_provider', 'apple.com')->assertJsonMissingPath('user.firebase_provider');
        $this->assertDatabaseHas('users', ['firebase_uid' => 'apple-person-1', 'firebase_provider' => 'apple.com']);
        $this->withToken($reply->json('token'))->getJson('/api/garden')->assertOk()->assertJsonPath('user.sign_in_provider', 'apple.com');
    }

    public function test_an_account_with_only_a_password_has_no_sign_in_provider_and_an_older_google_one_defaults_to_google(): void
    {
        $token = $this->postJson('/api/register', ['name' => 'Pw', 'email' => 'pw@example.com', 'password' => 'a-long-password'])->assertCreated()->json('token');
        $this->withToken($token)->getJson('/api/garden')->assertJsonPath('user.sign_in_provider', null);
        User::first()->forceFill(['firebase_uid' => 'old-google-id'])->save();
        $this->withToken($token)->getJson('/api/garden')->assertJsonPath('user.sign_in_provider', 'google.com');
    }

    public function test_the_verifier_accepts_google_and_apple_providers_only(): void
    {
        $this->assertSame(['google.com', 'apple.com'], FirebaseIdentityVerifier::PROVIDERS);
    }
}
