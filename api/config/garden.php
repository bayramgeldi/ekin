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
    // Longest a single AI call may take, in seconds.
    'ai_timeout' => (int) env('AI_TIMEOUT', 40),
    // AI calls per person per month. A photo check counts as ai_photo_units calls. Over the limit, features use rule text.
    'ai_monthly_allowance' => (int) env('AI_MONTHLY_ALLOWANCE', 200),
    'ai_photo_units' => (int) env('AI_PHOTO_UNITS', 3),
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
