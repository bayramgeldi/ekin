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

    public function test_warnings_alone_do_not_fail_the_check(): void
    {
        $this->app['env'] = 'production';
        config(['app.debug' => false, 'garden.entitlement_dev_unlock' => false, 'app.url' => 'http://example.test', 'mail.default' => 'log']);
        $this->artisan('ekin:check')->assertSuccessful();
    }
}
