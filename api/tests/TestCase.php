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

        return $app;
    }
}
