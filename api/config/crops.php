<?php

// Conservative screening profiles, not cultivar guarantees. Temperature bands
// are air-temperature planning heuristics, not soil germination temperatures.
$sources = [
    'https://extension.oregonstate.edu/catalog/em-9032-educators-guide-vegetable-gardening',
    'https://extension.umd.edu/resource/growing-vegetables-containers-and-salad-tables',
];
// id, label, difficulty, litres, cool/warm, harvest days, planting method, indoor
$rows = [
    ['basil', 'Basil', 'easy', 4, 'warm', [30, 60], 'Transplant a seedling', true],
    ['tomato', 'Tomato', 'moderate', 20, 'warm', [60, 100], 'Transplant a compact variety; provide support', false],
    ['rosemary', 'Rosemary', 'moderate', 8, 'mild', [90, 180], 'Transplant an established young plant; harvest lightly', true],
    ['lettuce', 'Lettuce', 'easy', 4, 'cool', [30, 70], 'Direct sow leaf varieties or transplant seedlings', true],
    ['strawberry', 'Strawberry', 'hard', 8, 'mild', [90, 180], 'Plant day-neutral starts; first harvest varies with variety', false],
    ['radish', 'Radish', 'easy', 4, 'cool', [25, 45], 'Direct sow and thin seedlings', false],
    ['spinach', 'Spinach', 'easy', 4, 'cool', [35, 60], 'Direct sow and thin seedlings', true],
    ['chard', 'Swiss chard', 'easy', 8, 'cool', [45, 70], 'Direct sow or transplant seedlings', true],
    ['kale', 'Kale', 'easy', 12, 'cool', [50, 80], 'Transplant seedlings or direct sow', false],
    ['peas', 'Peas', 'moderate', 12, 'cool', [55, 75], 'Direct sow a dwarf variety; provide support', false],
    ['bush_beans', 'Bush beans', 'easy', 12, 'warm', [50, 65], 'Direct sow after soil warms', false],
    ['carrot', 'Carrot', 'moderate', 12, 'cool', [60, 90], 'Direct sow short-rooted varieties in deep loose soil', false],
    ['beetroot', 'Beetroot', 'easy', 8, 'cool', [50, 70], 'Direct sow and thin seedlings', false],
    ['cucumber', 'Cucumber', 'moderate', 20, 'warm', [50, 75], 'Direct sow a compact variety; provide a trellis', false],
    ['zucchini', 'Zucchini', 'moderate', 30, 'warm', [45, 65], 'Direct sow a compact variety; allow spreading room', false],
    ['pepper', 'Pepper', 'hard', 16, 'warm', [65, 100], 'Transplant a hardened seedling', false],
    ['eggplant', 'Eggplant', 'hard', 20, 'warm', [70, 100], 'Transplant a hardened seedling; provide support', false],
    ['parsley', 'Parsley', 'moderate', 4, 'cool', [70, 100], 'Direct sow; germination can be slow', true],
];
$profiles = [];
foreach ($rows as [$id, $label, $difficulty, $litres, $season, $harvest, $method, $indoor]) {
    $profiles[$id] = [
        'label' => $label, 'edible' => true, 'difficulty' => $difficulty,
        'difficulty_reason' => match ($difficulty) {
            'easy' => 'A forgiving crop with relatively simple routine care.',
            'moderate' => 'Needs attention to establishment, spacing, pruning or support.',
            'hard' => 'Needs a longer suitable season and careful establishment or fruiting care.',
        },
        'settings' => $indoor ? ['indoors', 'outdoors'] : ['outdoors'],
        'light' => $season === 'cool' ? ['sun', 'partial'] : ['sun'],
        'min_volume_litres' => $litres, 'drainage_required' => true,
        'temperature_c' => match ($season) { 'warm' => [16, 30], 'cool' => [7, 24], default => [10, 27] },
        'frost_min_c' => $season === 'warm' ? 2 : ($season === 'cool' ? -3 : 0),
        'frost_sensitive' => $season === 'warm', 'harvest_days' => $harvest,
        'planting_method' => $method, 'sources' => array_merge($sources, in_array($id, ['basil', 'rosemary', 'parsley']) ? ['https://extension.umn.edu/garden-and-home/yard-and-garden/gardening-in-minnesota/growing-herbs'] : ($id === 'strawberry' ? ['https://extension.umn.edu/agriculture/specialty-crops/commercial-fruit-production/strawberry-farming/day-neutral-strawberries'] : [])),
        'days' => $season === 'warm' ? 2 : 3,
        'tip' => 'Check soil moisture below the surface; water when needed and avoid standing water.',
    ];
}

return $profiles;
