<?php

// General companion-planting guidance from common gardening practice. These are hints, not guarantees:
// effects vary with variety, spacing and conditions. Lists hold crop ids from garden.species.
return [
    'basil' => ['good' => ['tomato', 'pepper', 'eggplant'], 'avoid' => []],
    'tomato' => ['good' => ['basil', 'carrot', 'parsley', 'lettuce'], 'avoid' => ['kale']],
    'rosemary' => ['good' => ['carrot', 'kale', 'bush_beans'], 'avoid' => []],
    'lettuce' => ['good' => ['carrot', 'radish', 'strawberry', 'cucumber'], 'avoid' => []],
    'strawberry' => ['good' => ['lettuce', 'spinach', 'bush_beans'], 'avoid' => ['kale']],
    'radish' => ['good' => ['lettuce', 'carrot', 'peas', 'cucumber'], 'avoid' => []],
    'spinach' => ['good' => ['strawberry', 'peas', 'radish'], 'avoid' => []],
    'chard' => ['good' => ['bush_beans', 'beetroot'], 'avoid' => []],
    'kale' => ['good' => ['beetroot', 'rosemary'], 'avoid' => ['strawberry', 'tomato']],
    'peas' => ['good' => ['carrot', 'radish', 'cucumber', 'spinach'], 'avoid' => []],
    'bush_beans' => ['good' => ['carrot', 'cucumber', 'strawberry', 'zucchini'], 'avoid' => []],
    'carrot' => ['good' => ['tomato', 'lettuce', 'radish', 'peas', 'rosemary'], 'avoid' => ['parsley']],
    'beetroot' => ['good' => ['bush_beans', 'lettuce', 'kale'], 'avoid' => []],
    'cucumber' => ['good' => ['bush_beans', 'peas', 'radish', 'lettuce'], 'avoid' => []],
    'zucchini' => ['good' => ['bush_beans'], 'avoid' => []],
    'pepper' => ['good' => ['basil', 'carrot', 'spinach'], 'avoid' => []],
    'eggplant' => ['good' => ['bush_beans', 'basil'], 'avoid' => []],
    'parsley' => ['good' => ['tomato', 'pepper'], 'avoid' => ['carrot']],
];
