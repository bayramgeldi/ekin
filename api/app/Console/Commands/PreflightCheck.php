<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class PreflightCheck extends Command
{
    protected $signature = 'ekin:check';

    protected $description = 'Check that the settings this server needs are in place (run it after every deploy)';

    public function handle(): int
    {
        $production = app()->environment('production');
        $rows = [];
        $add = function (string $name, bool $ok, string $level, string $hint) use (&$rows) {
            $rows[] = [$name, $ok ? 'ok' : ($level === 'critical' ? 'FAIL' : 'warn'), $ok ? '' : $hint, $level, $ok];
        };

        $add('APP_KEY is set', (bool) config('app.key'), 'critical', 'Generate one with `php artisan key:generate --show` and set APP_KEY.');
        $add('APP_DEBUG is off', ! config('app.debug') || ! $production, 'critical', 'Set APP_DEBUG=false: debug pages leak settings and code.');
        $add('Development unlock is off', ! config('garden.entitlement_dev_unlock') || ! $production, 'critical', 'ENTITLEMENT_DEV_UNLOCK must be false in production (it lets any account grant itself Pro).');
        $add('Database is PostgreSQL', ! $production || config('database.default') === 'pgsql', 'warn', 'Set DB_CONNECTION=pgsql: Ekin is built and tested for PostgreSQL in production; SQLite is for the fast tests only.');
        try {
            DB::select('select 1');
            $add('Database is reachable', true, 'critical', '');
        } catch (\Throwable) {
            $add('Database is reachable', false, 'critical', 'Check DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME and DB_PASSWORD.');
        }
        try {
            Cache::put('ekin-check', '1', 30);
            $add('Cache store works', Cache::get('ekin-check') === '1', 'critical', 'Check CACHE_STORE (database needs the cache tables from the migrations).');
        } catch (\Throwable) {
            $add('Cache store works', false, 'critical', 'Check CACHE_STORE (database needs the cache tables from the migrations).');
        }
        $add('APP_URL uses https', ! $production || str_starts_with((string) config('app.url'), 'https://'), 'warn', 'Set APP_URL=https://api.your-domain.');
        $add('Cache is shared and lasting', ! $production || ! in_array(config('cache.default'), ['file', 'array'], true), 'warn', 'Use CACHE_STORE=database (or redis): the file cache is not shared between containers and is lost on redeploy.');
        $add('Proxies are trusted', ! $production || (bool) env('TRUSTED_PROXIES'), 'warn', 'Set TRUSTED_PROXIES=* (Caddy trusts private ranges already) so rate limits see the real client address.');
        $credentials = config('firebase.credentials');
        $add('Firebase credentials file is readable', ! $production || ($credentials && is_readable($credentials)), 'warn', 'Mount the service-account JSON and set FIREBASE_CREDENTIALS to its path: Google sign-in and account deletion need it.');
        // The service-account file must belong to the same Firebase project the app is set up for, or Google sign-in tokens are rejected.
        $firebaseOk = true;
        $firebaseHint = '';
        if ($credentials && is_readable($credentials)) {
            $json = json_decode((string) file_get_contents($credentials), true);
            if (! is_array($json) || ($json['type'] ?? null) !== 'service_account' || empty($json['private_key']) || empty($json['client_email'])) {
                [$firebaseOk, $firebaseHint] = [false, 'The Firebase file is not a service-account key (download a new private key under Project settings, Service accounts).'];
            } elseif (($json['project_id'] ?? null) !== config('firebase.project_id')) {
                [$firebaseOk, $firebaseHint] = [false, 'The Firebase file is for project "'.($json['project_id'] ?? '?').'" but FIREBASE_PROJECT_ID is "'.config('firebase.project_id').'".'];
            }
        }
        $add('Firebase file matches the project', $firebaseOk, 'warn', $firebaseHint);
        $add('AI key is set', ! $production || (bool) config('garden.ai_key'), 'warn', 'Set AI_API_KEY (AI features fall back to rule text without it).');
        $mailer = config('mail.default');
        $mailReady = ! in_array($mailer, ['log', 'array'], true)
            && ($mailer !== 'resend' || (bool) config('services.resend.key'))
            && ($mailer !== 'smtp' || (config('mail.mailers.smtp.host') && config('mail.mailers.smtp.host') !== '127.0.0.1'));
        $add('Mail is configured', ! $production || $mailReady, 'warn', 'Set MAIL_MAILER=resend with RESEND_API_KEY (or smtp with its host and credentials): confirmation and reset codes are only written to the log otherwise.');
        if (config('garden.admin_enabled')) {
            $add('Admin sessions are lasting', ! $production || in_array(config('session.driver'), ['database', 'redis', 'file'], true), 'critical', 'Set SESSION_DRIVER=database: the admin panel cannot keep anyone signed in with the array or cookie driver.');
            $add('Admin panel has its own host', ! $production || (bool) config('garden.admin_domain'), 'warn', 'Set ADMIN_DOMAIN (for example admin.myekin.com) so the panel does not live on the API host.');
            $add('Session cookie is secure', ! $production || (bool) config('session.secure'), 'warn', 'Set SESSION_SECURE_COOKIE=true so the admin cookie is only sent over https.');
        }
        $secret = (string) config('garden.revenuecat_secret_key');
        $add('Subscriptions are set up (RevenueCat)', ! $production || $secret !== '', 'warn', 'Set REVENUECAT_SECRET_KEY (and REVENUECAT_WEBHOOK_SECRET): without them the Ekin Pro screen cannot confirm a purchase and nobody can become Pro by buying.');
        $add('RevenueCat webhook is protected', $secret === '' || (string) config('garden.revenuecat_webhook_secret') !== '', 'warn', 'Set REVENUECAT_WEBHOOK_SECRET and put the same value in the RevenueCat webhook\'s Authorization header as "Bearer <value>", so renewals and cancellations reach the server.');
        $add('Daily AI cap is set', ! $production || (int) config('garden.ai_daily_call_cap') > 0, 'warn', 'Set AI_DAILY_CALL_CAP so a runaway cannot spend without limit.');

        $this->table(['Check', 'Result', 'What to do'], array_map(fn ($r) => array_slice($r, 0, 3), $rows));
        $failed = array_filter($rows, fn ($r) => ! $r[4] && $r[3] === 'critical');

        return $failed === [] ? self::SUCCESS : self::FAILURE;
    }
}
