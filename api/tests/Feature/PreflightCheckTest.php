<?php

namespace Tests\Feature;

use Tests\TestCase;

class PreflightCheckTest extends TestCase
{
    public function test_the_preflight_passes_with_a_working_setup(): void
    {
        $this->artisan('ekin:check')->assertSuccessful()->expectsOutputToContain('Database is reachable');
    }

    public function test_a_missing_app_key_is_a_critical_failure(): void
    {
        config(['app.key' => '']);
        $this->artisan('ekin:check')->assertFailed();
    }

    public function test_production_problems_are_reported_and_a_debug_or_dev_unlock_setting_is_critical(): void
    {
        $this->app['env'] = 'production';
        config(['app.debug' => true, 'garden.entitlement_dev_unlock' => true, 'app.url' => 'http://example.test', 'cache.default' => 'file']);
        $this->artisan('ekin:check')->assertFailed()->expectsOutputToContain('APP_DEBUG is off');
    }

    public function test_resend_counts_as_configured_only_with_a_key_and_the_transport_is_installed(): void
    {
        $this->app['env'] = 'production';
        config(['app.debug' => false, 'session.driver' => 'database', 'mail.default' => 'resend', 'services.resend.key' => 're_test_dummy']);
        $this->assertInstanceOf(\Illuminate\Mail\Transport\ResendTransport::class, app('mail.manager')->mailer('resend')->getSymfonyTransport());
        $this->artisan('ekin:check')->assertSuccessful();
    }

    public function test_the_admin_panel_needs_lasting_sessions_in_production(): void
    {
        $this->app['env'] = 'production';
        config(['app.debug' => false, 'garden.admin_enabled' => true, 'session.driver' => 'array']);
        $this->artisan('ekin:check')->assertFailed()->expectsOutputToContain('Admin sessions are lasting');
        config(['session.driver' => 'database']);
        $this->artisan('ekin:check')->assertSuccessful();
    }

    public function test_the_database_engine_is_reported_but_only_as_a_warning(): void
    {
        $this->app['env'] = 'production';
        config(['app.debug' => false, 'session.driver' => 'database']);
        // On the SQLite test run this is a warning, on the PostgreSQL run it is ok; neither stops the start.
        $this->artisan('ekin:check')->expectsOutputToContain('Database is PostgreSQL')->assertSuccessful();
    }

    public function test_the_firebase_file_must_be_a_service_account_for_the_same_project(): void
    {
        $dir = sys_get_temp_dir();
        $good = $dir.'/ekin-firebase-good.json';
        $other = $dir.'/ekin-firebase-other.json';
        $junk = $dir.'/ekin-firebase-junk.json';
        file_put_contents($good, json_encode(['type' => 'service_account', 'project_id' => 'ekin-test', 'private_key' => 'k', 'client_email' => 'a@b.c']));
        file_put_contents($other, json_encode(['type' => 'service_account', 'project_id' => 'someone-else', 'private_key' => 'k', 'client_email' => 'a@b.c']));
        file_put_contents($junk, 'not json');
        config(['firebase.project_id' => 'ekin-test']);
        foreach ([[$good, false], [$other, true], [$junk, true]] as [$file, $flagged]) {
            config(['firebase.credentials' => $file]);
            $result = $this->artisan('ekin:check');
            $result->assertSuccessful(); // only ever a warning
            if ($flagged) {
                $result->expectsOutputToContain('Firebase file');
            }
        }
        $this->assertSame('someone-else', json_decode(file_get_contents($other), true)['project_id']);
        array_map('unlink', [$good, $other, $junk]);
    }

    public function test_warnings_alone_do_not_fail_the_check(): void
    {
        $this->app['env'] = 'production';
        config(['app.debug' => false, 'session.driver' => 'database', 'garden.entitlement_dev_unlock' => false, 'app.url' => 'http://example.test', 'mail.default' => 'log']);
        $this->artisan('ekin:check')->assertSuccessful();
    }
}
