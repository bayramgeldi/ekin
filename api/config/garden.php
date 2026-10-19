<?php

return [
    'openai_key' => env('OPENAI_API_KEY'),
    'openai_model' => env('OPENAI_MODEL', 'gpt-4.1-mini'),
    'species' => [
        'basil' => ['label' => 'Basil', 'days' => 2, 'tip' => 'Check the top 2 cm of soil; water if dry. Pinch flowers to encourage leaves.'],
        'tomato' => ['label' => 'Tomato', 'days' => 2, 'tip' => 'Check soil moisture and water deeply at the base if dry. Support growing stems.'],
        'rosemary' => ['label' => 'Rosemary', 'days' => 7, 'tip' => 'Let the top few centimetres dry before watering. Check drainage.'],
        'lettuce' => ['label' => 'Lettuce', 'days' => 2, 'tip' => 'Check for evenly moist soil and protect from intense midday heat.'],
        'strawberry' => ['label' => 'Strawberry', 'days' => 3, 'tip' => 'Check moisture; keep fruit off wet soil and water at the base.'],
        'monstera' => ['label' => 'Monstera', 'days' => 7, 'tip' => 'Check the top 3–5 cm of soil; water only when dry. Use bright indirect light.'],
        'aloe' => ['label' => 'Aloe vera', 'days' => 14, 'tip' => 'Allow the soil to dry throughout before watering. Never leave standing water.'],
    ],
];
