<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class MailFailureTest extends TestCase
{
    use RefreshDatabase;

    private function failingProvider(string $message = 'The myekin.com domain is not verified'): void
    {
        Mail::shouldReceive('raw')->andThrow(new \RuntimeException($message));
    }

    private function token(string $email = 'mail@example.com'): string
    {
        // Registration sends no email, so it works even while the provider is failing.
        return $this->postJson('/api/register', ['name' => 'G', 'email' => $email, 'password' => 'a-long-password'])->assertCreated()->json('token');
    }

    public function test_a_failed_verification_email_is_logged_with_the_cause_and_reported_plainly(): void
    {
        $token = $this->token();
        $this->failingProvider();
        Log::spy();
        $response = $this->withToken($token)->postJson('/api/email/verification', [])->assertStatus(503);
        $this->assertStringContainsString('could not send the email', $response->json('message'));
        $this->assertStringNotContainsString('verified', $response->json('message'));
        Log::shouldHaveReceived('error')->withArgs(fn ($m, $c) => $m === 'mail.failed' && $c['kind'] === 'email-verification'
            && str_contains($c['error'], 'domain is not verified') && ! array_key_exists('email', $c) && ! array_key_exists('code', $c))->once();
    }

    public function test_a_failed_password_reset_email_is_logged_but_still_answers_like_any_other_request(): void
    {
        $this->token('reset@example.com');
        $this->failingProvider();
        Log::spy();
        $failed = $this->postJson('/api/password/forgot', ['email' => 'reset@example.com'])->assertStatus(202);
        $unknown = $this->postJson('/api/password/forgot', ['email' => 'nobody@example.com'])->assertStatus(202);
        $this->assertSame($failed->json(), $unknown->json());
        Log::shouldHaveReceived('error')->withArgs(fn ($m, $c) => $m === 'mail.failed' && $c['kind'] === 'password-reset')->once();
    }

    public function test_the_mail_test_command_explains_the_log_mailer(): void
    {
        config(['mail.default' => 'log']);
        $this->artisan('ekin:mail-test', ['to' => 'me@example.com'])->assertFailed()->expectsOutputToContain('nothing is sent');
    }

    public function test_the_mail_test_command_notices_a_missing_resend_key(): void
    {
        config(['mail.default' => 'resend', 'services.resend.key' => null]);
        $this->artisan('ekin:mail-test', ['to' => 'me@example.com'])->assertFailed()->expectsOutputToContain('RESEND_API_KEY is empty');
    }

    public function test_the_mail_test_command_shows_the_providers_error_with_a_hint_and_never_the_whole_key(): void
    {
        config(['mail.default' => 'resend', 'services.resend.key' => 're_abcdefghijklmnopqrstuvwxyz']);
        $this->failingProvider('The myekin.com domain is not verified');
        $this->artisan('ekin:mail-test', ['to' => 'me@example.com'])->assertFailed()
            ->expectsOutputToContain('The myekin.com domain is not verified')
            ->expectsOutputToContain('Domains')
            ->doesntExpectOutputToContain('abcdefghijklmnopqrstuvwxyz');
    }

    public function test_the_mail_test_command_reports_success(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'smtp.example.test']);
        Mail::shouldReceive('raw')->once();
        $this->artisan('ekin:mail-test', ['to' => 'me@example.com'])->assertSuccessful()->expectsOutputToContain('Accepted by the mail provider');
    }

    public function test_a_working_provider_still_returns_the_normal_answer(): void
    {
        Mail::fake();
        $token = $this->token('works@example.com');
        $this->withToken($token)->postJson('/api/email/verification', [])->assertStatus(202);
        $this->assertSame(1, User::where('email', 'works@example.com')->count());
    }
}
