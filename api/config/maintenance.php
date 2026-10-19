<?php

// Recurring and one-off upkeep per species, as general guidance rather than a guarantee.
// Each item: [title, start, repeat, note]. `start` counts days after planting, or 'harvest'
// for the crop's first-harvest estimate (crops.php). `repeat` is days between occurrences, null for once.
$pinch = ['Pinch or trim growing tips', 21, 14, 'Pinch just above a pair of leaves to encourage bushy growth and delay flowering.'];
$feedLight = ['Light feed', 28, 21, 'Use a diluted balanced fertiliser; more is not better, and water the plant first.'];
$feedFruit = ['Feed for flowers and fruit', 28, 14, 'Use a fertiliser suited to fruiting crops and follow the label rate.'];
$thin = ['Thin seedlings', 10, null, 'Remove the weakest seedlings so the rest have room; crowded plants stay small.'];
$support = ['Check supports and ties', 14, 14, 'Tie new growth loosely to its support and check nothing is rubbing or constricted.'];
$greens = [$thin, ['Feed leafy growth', 21, 21, 'A light nitrogen-rich feed supports leaf growth; do not overfeed.'], ['Harvest outer leaves', 'harvest', 7, 'Pick the outer leaves and leave the centre to keep growing.']];
$root = fn (string $label) => [$thin, ["Check $label size for harvest", 'harvest', null, 'Check size by gently clearing soil; harvest when it reaches usable size.']];
$fruiting = fn (bool $supported) => array_values(array_filter([$supported ? $support : null, $feedFruit, ['Check for ripe harvest', 'harvest', 3, 'Pick when ripe, and check leaves and stems for pests while you are there.']]));

return [
    'basil' => [$pinch, $feedLight, ['Harvest leaves', 'harvest', 7, 'Take top growth, never more than a third of the plant at once.']],
    'parsley' => [$thin, $feedLight, ['Harvest outer stems', 'harvest', 10, 'Cut outer stems at the base and leave the centre to regrow.']],
    'rosemary' => [['Light trim', 60, 30, 'Trim soft tips only; avoid cutting into old bare wood.'], ['Harvest sprigs', 'harvest', 14, 'Take small sprigs; harvest lightly.']],
    'lettuce' => $greens, 'spinach' => $greens, 'chard' => $greens, 'kale' => $greens,
    'radish' => $root('radish'), 'carrot' => $root('carrot'), 'beetroot' => $root('beetroot'),
    'tomato' => $fruiting(true), 'pepper' => $fruiting(true), 'eggplant' => $fruiting(true), 'cucumber' => $fruiting(true),
    'peas' => [$support, ['Check for ripe harvest', 'harvest', 3, 'Pick pods regularly to keep the plant producing.']],
    'bush_beans' => $fruiting(false), 'zucchini' => $fruiting(false),
    'strawberry' => [['Remove runners and spent flowers', 14, 14, 'Pinch off runners to send energy into fruit, unless you want new plants.'], ['Light feed', 30, 21, 'Use a fertiliser suited to fruiting plants at the label rate.'], ['Check for ripe fruit', 'harvest', 3, 'Pick ripe fruit promptly and keep it off wet soil.']],
    'monstera' => [['Wipe leaves and check for pests', 30, 30, 'Wipe leaves with a damp cloth and check undersides for pests.'], ['Light feed in the growing season', 45, 30, 'Feed lightly during spring and summer only.']],
    'aloe' => [['Check for pests and soft or rotting leaves', 30, 30, 'Check the base and undersides; remove any rotting tissue and let the soil dry.']],
];
