<?php

// Docker supplies these through both $_SERVER and getenv(). Override both before
// Laravel boots so tests can never inherit the application's persistent store.
$settings = [
    'APP_ENV' => 'testing',
    'DB_CONNECTION' => 'sqlite',
    'DB_DATABASE' => ':memory:',
    'DB_URL' => '',
    'CACHE_STORE' => 'array',
    'SESSION_DRIVER' => 'array',
];
if (getenv('EKIN_TEST_POSTGRES') === '1') {
    $settings = array_merge($settings, [
        'DB_CONNECTION' => 'pgsql', 'DB_HOST' => 'postgres-test', 'DB_PORT' => '5432',
        'DB_DATABASE' => 'ekin_test', 'DB_USERNAME' => 'ekin_test', 'DB_PASSWORD' => 'ekin-test-only',
    ]);
}
foreach ($settings as $key => $value) {
    putenv($key.'='.$value);
    $_ENV[$key] = $_SERVER[$key] = $value;
}

require dirname(__DIR__).'/vendor/autoload.php';
