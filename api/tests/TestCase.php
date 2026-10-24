<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $app = parent::createApplication();
        $config = $app['config'];
        $safeSqlite = $config->get('database.default') === 'sqlite' && $config->get('database.connections.sqlite.database') === ':memory:';
        $safePostgres = $config->get('database.default') === 'pgsql'
            && $config->get('database.connections.pgsql.host') === 'postgres-test'
            && $config->get('database.connections.pgsql.database') === 'ekin_test'
            && $config->get('database.connections.pgsql.username') === 'ekin_test';
        if ((! $safeSqlite && ! $safePostgres) || $config->get('cache.default') !== 'array' || $app->environment() !== 'testing') {
            throw new \LogicException('Tests require isolated SQLite memory or the dedicated postgres-test service, plus array cache.');
        }

        // Whatever the machine's environment says (the Docker container sets real AI settings), tests start from known AI rules;
        // a test that cares sets its own. The gate on unconfirmed accounts is off and the free allowance is roomy by default.
        $config->set(['garden.ai_require_verified' => false, 'garden.ai_free_allowance' => 200, 'garden.ai_monthly_allowance' => 200,
            'garden.entitlement_dev_unlock' => false, 'garden.ai_enabled' => true, 'garden.ai_daily_call_cap' => 0, 'garden.ai_base_url' => null, 'garden.ai_key' => null]);

        // No test may reach Firebase. Without this the real client is built from a credentials file, which exists on this machine's
        // container but not in CI, so tests that touch Google sign-in or account deletion passed locally and failed there.
        $app->instance(\Kreait\Firebase\Contract\Auth::class, \Mockery::mock(\Kreait\Firebase\Contract\Auth::class)->shouldIgnoreMissing());

        return $app;
    }
}
