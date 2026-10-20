<?php

return [
    'ai_key' => env('AI_API_KEY'),
    'ai_base_url' => env('AI_BASE_URL', 'http://127.0.0.1:1234/v1'),
    'ai_model' => env('AI_MODEL', 'qwen3.5-9b'),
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
