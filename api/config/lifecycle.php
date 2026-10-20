<?php

// Plant life stages. General guidance built on each crop's own harvest window (config/crops.php), not a prediction for a
// particular variety. A stage starts either at a fraction of the first-harvest day ('h'), at a fixed day ('d'), or when the
// harvest window ends ('end'). Users can correct the timeline by logging the stage they actually see.

return [
    'archetypes' => [
        'tomato' => 'fruiting', 'pepper' => 'fruiting', 'eggplant' => 'fruiting', 'cucumber' => 'fruiting', 'zucchini' => 'fruiting',
        'bush_beans' => 'fruiting', 'peas' => 'fruiting', 'strawberry' => 'fruiting',
        'lettuce' => 'leafy', 'spinach' => 'leafy', 'chard' => 'leafy', 'kale' => 'leafy',
        'radish' => 'root', 'carrot' => 'root', 'beetroot' => 'root',
        'basil' => 'herb', 'parsley' => 'herb', 'rosemary' => 'herb',
        'monstera' => 'houseplant', 'aloe' => 'houseplant',
    ],

    'stages' => [
        'fruiting' => [
            ['key' => 'establishment', 'label' => 'Establishing', 'start' => ['d' => 0], 'summary' => 'Roots are settling in and the first true leaves appear.', 'focus' => 'Keep the soil evenly moist and protect young plants from cold and harsh sun.'],
            ['key' => 'vegetative', 'label' => 'Leafy growth', 'start' => ['h' => 0.2], 'summary' => 'The plant is building leaves and stems.', 'focus' => 'Support stems, start light feeding and watch for pests.'],
            ['key' => 'flowering', 'label' => 'Flowering', 'start' => ['h' => 0.5], 'summary' => 'Flower buds open; pollination decides the harvest.', 'focus' => 'Keep watering steady, avoid heavy nitrogen feeding, and help pollination if the plant is indoors.'],
            ['key' => 'fruiting', 'label' => 'Fruit developing', 'start' => ['h' => 0.8], 'summary' => 'Fruit swells and ripens.', 'focus' => 'Water regularly, feed for fruit and support heavy branches.'],
            ['key' => 'harvest', 'label' => 'Harvest', 'start' => ['h' => 1.0], 'summary' => 'Ripe fruit is ready to pick.', 'focus' => 'Pick often; regular picking keeps the plant producing.'],
            ['key' => 'end_of_season', 'label' => 'End of season', 'start' => ['end' => 1], 'summary' => 'Production slows down.', 'focus' => 'Collect the last fruit, then decide whether to keep the plant or archive it and note what you learned.'],
        ],
        'leafy' => [
            ['key' => 'establishment', 'label' => 'Seedling', 'start' => ['d' => 0], 'summary' => 'Seeds sprout and the first leaves open.', 'focus' => 'Keep the soil evenly moist and thin crowded seedlings.'],
            ['key' => 'growth', 'label' => 'Leaf growth', 'start' => ['h' => 0.25], 'summary' => 'The rosette fills out with leaves.', 'focus' => 'Water regularly, feed lightly and protect from midday heat.'],
            ['key' => 'harvest', 'label' => 'Harvest', 'start' => ['h' => 1.0], 'summary' => 'Leaves are ready to pick.', 'focus' => 'Pick outer leaves or cut whole heads before the plant bolts.'],
            ['key' => 'past_prime', 'label' => 'Past its prime', 'start' => ['end' => 1], 'summary' => 'Leaves turn bitter or the plant flowers (bolts).', 'focus' => 'Harvest what is left, then archive the plant and replant a fresh batch.'],
        ],
        'root' => [
            ['key' => 'establishment', 'label' => 'Germination', 'start' => ['d' => 0], 'summary' => 'Seeds sprout and the first leaves appear.', 'focus' => 'Keep the soil evenly moist and thin seedlings.'],
            ['key' => 'root_growth', 'label' => 'Root development', 'start' => ['h' => 0.2], 'summary' => 'Leaves grow while the root swells below ground.', 'focus' => 'Water evenly; uneven watering splits roots.'],
            ['key' => 'harvest', 'label' => 'Harvest window', 'start' => ['h' => 1.0], 'summary' => 'Roots reach usable size.', 'focus' => 'Check size by gently clearing soil and pull when ready.'],
            ['key' => 'past_prime', 'label' => 'Past its prime', 'start' => ['end' => 1], 'summary' => 'Roots turn woody and the plant may flower.', 'focus' => 'Pull what is left, then archive the plant and learn from the batch.'],
        ],
        'herb' => [
            ['key' => 'establishment', 'label' => 'Establishing', 'start' => ['h' => 0], 'summary' => 'Roots are settling in.', 'focus' => 'Keep the soil lightly moist and avoid harvesting yet.'],
            ['key' => 'growth', 'label' => 'Growing', 'start' => ['h' => 0.4], 'summary' => 'The plant is bushing out.', 'focus' => 'Pinch or trim tips to encourage branching.'],
            ['key' => 'harvest', 'label' => 'Ongoing harvest', 'start' => ['h' => 1.0], 'summary' => 'You can pick regularly while it keeps growing.', 'focus' => 'Harvest lightly and often; never more than a third at once.'],
        ],
        // Long-lived plants run in years: the first years are about survival, then the first fruit, then full production.
        'perennial' => [
            ['key' => 'establishment', 'label' => 'Establishing', 'start' => ['d' => 0], 'summary' => 'Roots are spreading into their new home; the first year is about survival.', 'focus' => 'Water deeply and regularly, mulch the base, stake if needed and remove any early fruit so the plant puts its energy into roots.'],
            ['key' => 'young', 'label' => 'Young growth', 'start' => ['d' => 365], 'summary' => 'The framework of branches is forming.', 'focus' => 'Shape with light pruning, keep weeds back and soak the soil in dry spells.'],
            ['key' => 'first_fruit', 'label' => 'Coming into fruit', 'start' => ['py' => 'first'], 'summary' => 'Blossom and the first crops begin; yields are still small.', 'focus' => 'Thin fruit so branches do not break, support heavy branches and feed in spring.'],
            ['key' => 'mature', 'label' => 'Mature and productive', 'start' => ['py' => 'mature'], 'summary' => 'Full crops year after year.', 'focus' => 'Prune every year, feed in spring and watch for pests and disease.'],
        ],
        'houseplant' => [
            ['key' => 'establishment', 'label' => 'Settling in', 'start' => ['d' => 0], 'summary' => 'The plant is adjusting to its spot.', 'focus' => 'Keep conditions steady and avoid repotting or feeding yet.'],
            ['key' => 'growing', 'label' => 'Established', 'start' => ['d' => 30], 'summary' => 'The plant is settled and growing at its own pace.', 'focus' => 'Follow its regular care; new growth is the best sign things are going well.'],
        ],
    ],

    // Stage used for the progress bar of plants without a harvest date (houseplants): days to become established.
    'establishment_days' => 30,
];
