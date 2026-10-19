<?php

// Run from /app with DB_DATABASE=:memory:; never use the application database.
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$kernel->bootstrap();
if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') {
    throw new RuntimeException('Smoke check requires an in-memory database.');
}
Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
$call = function (string $path, array $body, ?string $token = null) use ($kernel) {
    $request = Illuminate\Http\Request::create('/api'.$path, 'POST', [], [], [], [
        'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
        'HTTP_AUTHORIZATION' => $token ? 'Bearer '.$token : '',
    ], json_encode($body));
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);
    if ($response->getStatusCode() >= 400) {
        throw new RuntimeException($response->getContent());
    }
    return json_decode($response->getContent(), true);
};
$account = $call('/register', ['name' => 'Smoke grower', 'email' => 'smoke@example.com', 'password' => 'local-smoke-password']);
$token = $account['token'];
$space = $call('/spaces', ['name' => 'Smoke pot', 'kind' => 'pot', 'indoors' => true, 'drainage' => true, 'exposure' => 'sun', 'latitude' => 41, 'longitude' => 29, 'timezone' => 'Europe/Istanbul', 'volume_litres' => 4], $token);
$plant = $call('/plants', ['space_id' => $space['id'], 'name' => 'Basil', 'species' => 'basil', 'planted_at' => date('Y-m-d')], $token);
$suggestions = in_array('--suggestions', $argv, true);
$reply = $suggestions
    ? $call('/plant-suggestions', ['space_id' => $space['id'], 'planting_date' => \Carbon\CarbonImmutable::today('Europe/Istanbul')->toDateString()], $token)
    : $call('/helper', ['plant_id' => $plant['id'], 'question' => 'What should I observe before watering my basil? Answer briefly.'], $token);
if (($reply['mode'] ?? null) !== 'ai' || ($suggestions ? empty($reply['suggestions']) : trim($reply['answer'] ?? '') === '')) {
    throw new RuntimeException('Live LM Studio inference returned baseline fallback.');
}
echo json_encode(['mode' => $reply['mode'], 'model' => config('garden.ai_model'), 'result' => $suggestions ? $reply['suggestions'] : $reply['answer']], JSON_PRETTY_PRINT).PHP_EOL;
