<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

class MailTest extends Command
{
    protected $signature = 'ekin:mail-test {to : an address you can read}';

    protected $description = 'Send a test email with the production mail settings and show the provider\'s real error if it fails';

    public function handle(): int
    {
        $to = trim($this->argument('to'));
        $mailer = (string) config('mail.default');
        $from = (string) config('mail.from.address');
        $this->table(['Setting', 'Value'], [
            ['Mailer (MAIL_MAILER)', $mailer],
            ['From (MAIL_FROM_ADDRESS)', $from],
            ['Resend key set (RESEND_API_KEY)', config('services.resend.key') ? 'yes ('.substr((string) config('services.resend.key'), 0, 3).'…, '.strlen((string) config('services.resend.key')).' characters)' : 'NO'],
            ['SMTP host (if smtp)', (string) config('mail.mailers.smtp.host')],
            ['Environment', app()->environment()],
        ]);
        if (in_array($mailer, ['log', 'array'], true)) {
            $this->warn("The mailer is \"$mailer\": nothing is sent, messages are only written to the log. Set MAIL_MAILER=resend (or smtp) and redeploy.");

            return self::FAILURE;
        }
        if ($mailer === 'resend' && ! config('services.resend.key')) {
            $this->error('MAIL_MAILER is resend but RESEND_API_KEY is empty in this container. Add it as a runtime variable and redeploy.');

            return self::FAILURE;
        }
        try {
            Mail::raw('This is a test email from your Ekin server. If you can read it, sending works.', fn ($m) => $m->to($to)->subject('Ekin mail test'));
        } catch (\Throwable $e) {
            $this->error('Sending failed: '.get_class($e));
            $this->line($e->getMessage());
            $this->newLine();
            $this->line($this->hint($e->getMessage()));

            return self::FAILURE;
        }
        $this->info("Accepted by the mail provider for $to. Check the inbox and the spam folder, and the provider's dashboard for delivery.");

        return self::SUCCESS;
    }

    private function hint(string $message): string
    {
        $m = strtolower($message);

        return match (true) {
            str_contains($m, 'not verified') || str_contains($m, 'domain') && str_contains($m, 'verif') => 'The sending domain is not verified in the provider. In Resend, open Domains, add the DNS records it shows to Cloudflare (DNS only), and wait for "Verified". MAIL_FROM_ADDRESS must be an address on that domain.',
            str_contains($m, 'api key') || str_contains($m, 'unauthorized') || str_contains($m, '401') || str_contains($m, 'invalid') && str_contains($m, 'key') => 'The API key was rejected. Create a new key with sending access in the provider, update RESEND_API_KEY, and redeploy.',
            str_contains($m, 'testing emails') || str_contains($m, 'own email') => 'The account may only send to its own address until a domain is verified.',
            str_contains($m, 'rate') || str_contains($m, '429') => 'The provider is rate limiting this account. Check its sending limits (the free plan allows 100 emails a day).',
            str_contains($m, 'could not resolve') || str_contains($m, 'connection') || str_contains($m, 'timed out') => 'The server could not reach the provider. Check the server\'s outbound network and DNS.',
            default => 'See the provider\'s dashboard (Resend: Emails and Logs) for the exact reason.',
        };
    }
}
