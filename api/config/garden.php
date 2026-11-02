<?php

return [
    'ai_key' => env('AI_API_KEY'),
    // Any OpenAI-compatible chat API. Gemini by default; point these at LM Studio (http://127.0.0.1:1234/v1) to run offline.
    'ai_base_url' => env('AI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta/openai'),
    'ai_model' => env('AI_MODEL', 'gemini-3.1-flash-lite'),
    // Thinking effort sent as reasoning_effort ("minimal" keeps thinking tokens, which bill as output, near zero). Empty to omit.
    'ai_reasoning' => env('AI_REASONING', 'minimal'),
    // Output tokens per answer (structured answers get double). Keep at 1024 or more: thinking can eat a smaller budget.
    'ai_max_tokens' => (int) env('AI_MAX_TOKENS', 1024),
    // Cost guard for the whole service. AI_ENABLED=false switches every AI feature off at once (features fall back to rule text);
    // AI_DAILY_CALL_CAP stops all AI for the rest of the day once that many provider calls were made (0 means no cap).
    'ai_enabled' => (bool) env('AI_ENABLED', true),
    'ai_daily_call_cap' => (int) env('AI_DAILY_CALL_CAP', 3000),
    // Admin panel (Filament). Off unless ADMIN_ENABLED=true. With ADMIN_DOMAIN set the panel only answers on that host (for example
    // admin.myekin.com); without it, it lives at /admin on the API's own host. Admins need a confirmed email and an authenticator app.
    'admin_enabled' => (bool) env('ADMIN_ENABLED', false),
    'admin_domain' => env('ADMIN_DOMAIN') ?: null,
    'admin_path' => env('ADMIN_PATH', 'admin'),
    // Subscriptions bought in the App Store or Google Play are handled by RevenueCat. The server asks RevenueCat (never the app) what a
    // person is entitled to. REVENUECAT_SECRET_KEY is a secret v1 API key; REVENUECAT_WEBHOOK_SECRET is the value you put in the
    // webhook's Authorization header (as "Bearer <value>"); REVENUECAT_ENTITLEMENT is the entitlement id that means Pro.
    'revenuecat_secret_key' => env('REVENUECAT_SECRET_KEY'),
    'revenuecat_webhook_secret' => env('REVENUECAT_WEBHOOK_SECRET'),
    'revenuecat_entitlement' => env('REVENUECAT_ENTITLEMENT', 'pro'),
    'revenuecat_api_url' => env('REVENUECAT_API_URL', 'https://api.revenuecat.com/v1'),
    // The model that draws the shared plant icons (a one-off job, so a stronger and slightly dearer model is worth it).
    'ai_icon_model' => env('AI_ICON_MODEL', 'gemini-3.6-flash'),
    // Longest a single AI call may take, in seconds.
    'ai_timeout' => (int) env('AI_TIMEOUT', 40),
    // AI calls per person per month. A photo check counts as ai_photo_units calls. Over the limit, features use rule text.
    // Free accounts get ai_free_allowance; Pro accounts get ai_monthly_allowance. AI needs a confirmed email (or Google sign-in).
    'ai_free_allowance' => (int) env('AI_FREE_MONTHLY_ALLOWANCE', 20),
    'ai_monthly_allowance' => (int) env('AI_MONTHLY_ALLOWANCE', 200),
    'ai_require_verified' => (bool) env('AI_REQUIRE_VERIFIED', true),
    // Development only: lets a signed-in test account switch itself to Pro without paying (the paywall's test button).
    'entitlement_dev_unlock' => (bool) env('ENTITLEMENT_DEV_UNLOCK', false) && env('APP_ENV') !== 'production',
    'ai_photo_units' => (int) env('AI_PHOTO_UNITS', 3),
    // Sent with every request to GBIF, Wikipedia and Wikimedia Commons, which ask API clients to identify themselves with contact details.
    // Hostnames that show the website's landing page at / (the API host keeps its JSON note). Comma separated.
    'site_hosts' => array_values(array_filter(array_map('trim', explode(',', strtolower((string) env('SITE_HOSTS', 'myekin.com,www.myekin.com')))))),
    // Shown on the public privacy and support pages as the address for questions and data requests.
    'support_email' => env('SUPPORT_EMAIL', 'support@myekin.com'),
    'lookup_user_agent' => env('LOOKUP_USER_AGENT', 'Ekin/1.0 (plant lookup; https://myekin.com)'),
    // Annual crops, herbs and houseplants (crops.php plus the entries below) and long-lived trees, vines and shrubs (perennials.php).
    'species' => array_replace_recursive(require __DIR__.'/crops.php', [
        'basil' => ['label' => 'Basil', 'days' => 2, 'tip' => 'Check the top 2 cm of soil; water if dry. Pinch flowers to encourage leaves.'],
        'tomato' => ['label' => 'Tomato', 'days' => 2, 'tip' => 'Check soil moisture and water deeply at the base if dry. Support growing stems.'],
        'rosemary' => ['label' => 'Rosemary', 'days' => 7, 'tip' => 'Let the top few centimetres dry before watering. Check drainage.'],
        'lettuce' => ['label' => 'Lettuce', 'days' => 2, 'tip' => 'Check for evenly moist soil and protect from intense midday heat.'],
        'strawberry' => ['label' => 'Strawberry', 'days' => 3, 'tip' => 'Check moisture; keep fruit off wet soil and water at the base.'],
        'monstera' => ['label' => 'Monstera', 'days' => 7, 'tip' => 'Check the top 3–5 cm of soil; water only when dry. Use bright indirect light.', 'type' => 'houseplant'],
        'aloe' => ['label' => 'Aloe vera', 'days' => 14, 'tip' => 'Allow the soil to dry throughout before watering. Never leave standing water.', 'type' => 'houseplant'],
    ], array_map(fn ($p) => ['label' => $p['label'], 'days' => $p['days'], 'tip' => $p['tip'], 'type' => $p['type']], (require __DIR__.'/perennials.php')['species'])),
];
