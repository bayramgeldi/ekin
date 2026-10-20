<?php

return [
    'paths' => ['api/*'], 'allowed_methods' => ['*'],
    'allowed_origins' => explode(',', env('CORS_ALLOWED_ORIGINS', 'http://localhost:8081,http://localhost:19006')),
    'allowed_origins_patterns' => [], 'allowed_headers' => ['Content-Type', 'Authorization', 'Accept'],
    'exposed_headers' => ['X-Ai-Block'], 'max_age' => 0, 'supports_credentials' => false,
];
