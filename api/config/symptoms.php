<?php

// Guided plant symptom checker. This is a screening aid built on common houseplant and vegetable-garden advice, not a diagnosis.
// Every answer contributes points to the causes it points toward; the checker ranks causes by score and shows which clues
// matched. Suggested actions are deliberately low risk (observe, adjust care, isolate, remove affected parts) and never include
// pesticide or fungicide doses.

return [
    // Question options the app shows, and the only values the API accepts.
    'options' => [
        'area' => ['leaves' => 'Leaves', 'stems' => 'Stems or base', 'soil' => 'Soil', 'whole' => 'Whole plant', 'flowers_fruit' => 'Flowers or fruit'],
        'symptom' => [
            'yellow_lower_leaves' => ['label' => 'Lower leaves turning yellow', 'area' => 'leaves'],
            'yellow_new_leaves' => ['label' => 'New leaves turning yellow or pale', 'area' => 'leaves'],
            'brown_tips' => ['label' => 'Brown leaf tips', 'area' => 'leaves'],
            'crispy_edges' => ['label' => 'Dry, crispy leaf edges', 'area' => 'leaves'],
            'brown_spots' => ['label' => 'Brown or dark spots on leaves', 'area' => 'leaves'],
            'white_powder' => ['label' => 'White powdery coating', 'area' => 'leaves'],
            'holes_in_leaves' => ['label' => 'Holes or chewed leaves', 'area' => 'leaves'],
            'sticky_residue' => ['label' => 'Sticky residue on leaves', 'area' => 'leaves'],
            'curling_leaves' => ['label' => 'Curling or distorted leaves', 'area' => 'leaves'],
            'leaf_drop' => ['label' => 'Leaves dropping off', 'area' => 'leaves'],
            'soft_stem_base' => ['label' => 'Soft, dark or mushy stem base', 'area' => 'stems'],
            'leggy_growth' => ['label' => 'Tall, stretched, spindly growth', 'area' => 'stems'],
            'mold_on_soil' => ['label' => 'Mould or a musty smell on the soil', 'area' => 'soil'],
            'wilting' => ['label' => 'Wilting or drooping', 'area' => 'whole'],
            'pale_slow_growth' => ['label' => 'Pale colour and slow growth', 'area' => 'whole'],
            'no_flowers_fruit' => ['label' => 'Few or no flowers or fruit', 'area' => 'flowers_fruit'],
            'fruit_problems' => ['label' => 'Fruit cracking, dark bottoms or dropping', 'area' => 'flowers_fruit'],
        ],
        'soil' => ['dry' => 'Dry', 'damp' => 'Slightly damp', 'wet' => 'Wet or soggy', 'unknown' => 'Not sure'],
        'watering' => ['too_often' => 'Often, before the soil dries', 'about_right' => 'When the soil is dry', 'too_rarely' => 'Rarely', 'unsure' => 'Not sure'],
        'light' => ['low' => 'Low light', 'bright_indirect' => 'Bright, indirect light', 'direct_sun' => 'Direct sun for hours', 'unsure' => 'Not sure'],
        'recent_change' => ['none' => 'Nothing changed', 'moved' => 'Moved or repotted', 'cold_draft' => 'Cold or a draught', 'heat' => 'Hot spell or heat'],
        'onset' => ['sudden' => 'Suddenly, within days', 'gradual' => 'Gradually, over weeks'],
        'pests_seen' => ['yes' => 'Yes, I can see insects', 'no' => 'No', 'unsure' => 'Not sure'],
    ],

    // Each rule is [field, accepted values, points, clue shown to the user]. Derived fields: drainage_missing, shade, small_pot,
    // indoors, young_plant (under 40 days) and mature_plant (over 90 days) are 'yes' when true.
    'causes' => [
        'overwatering' => [
            'label' => 'Too much water',
            'rules' => [
                ['symptom', ['yellow_lower_leaves', 'wilting', 'soft_stem_base', 'mold_on_soil', 'leaf_drop'], 3, 'Yellowing, drooping or soft growth often follows too much water'],
                ['soil', ['wet'], 3, 'The soil is wet'],
                ['watering', ['too_often'], 3, 'It is watered before the soil dries'],
                ['drainage_missing', ['yes'], 2, 'The container or bed has poor drainage'],
                ['shade', ['yes'], 1, 'Shade slows drying'],
            ],
            'checks' => ['Push a finger 3 to 5 cm into the soil: it should feel barely damp, not wet.', 'Lift the pot: a very heavy pot usually means waterlogged soil.', 'Look for a saucer holding standing water.'],
            'actions' => ['Skip watering until the top few centimetres are dry.', 'Empty any standing water and make sure drainage holes are clear.', 'In a persistent case, gently check the roots; healthy roots are pale and firm.'],
        ],
        'root_rot' => [
            'label' => 'Root or stem-base rot',
            'rules' => [
                ['symptom', ['soft_stem_base'], 4, 'A soft, dark stem base points to rot'],
                ['symptom', ['wilting', 'leaf_drop'], 1, 'Wilting even though the soil is wet suggests the roots are not working'],
                ['soil', ['wet'], 3, 'The soil is wet'],
                ['watering', ['too_often'], 2, 'It is watered before the soil dries'],
                ['drainage_missing', ['yes'], 2, 'Drainage is poor'],
                ['onset', ['gradual'], 1, 'It developed over weeks'],
            ],
            'checks' => ['Slide the plant out and look at the roots: mushy, brown or smelly roots are a warning sign.', 'Check that the stem base is firm, not squashy.'],
            'actions' => ['Remove rotten roots with clean scissors and repot into fresh, free-draining mix.', 'Water only when the top of the soil is dry and improve drainage.', 'If most of the plant is affected, take a cutting from healthy growth if possible.'],
        ],
        'underwatering' => [
            'label' => 'Not enough water',
            'rules' => [
                ['symptom', ['wilting', 'crispy_edges', 'brown_tips', 'leaf_drop', 'curling_leaves'], 2, 'Wilting and dry edges are typical of thirst'],
                ['soil', ['dry'], 3, 'The soil is dry'],
                ['watering', ['too_rarely'], 3, 'It is watered rarely'],
                ['small_pot', ['yes'], 1, 'Small pots dry out quickly'],
                ['recent_change', ['heat'], 1, 'Heat increases water use'],
            ],
            'checks' => ['Check how deep the dryness goes; bone-dry soil can shrink away from the pot edge.', 'Check whether the pot is small for the plant.'],
            'actions' => ['Water slowly until it drains, then let the surface dry slightly before the next watering.', 'If the soil repels water, soak the pot in a basin for 15 minutes.', 'Shorten the check interval in this plant’s care plan.'],
        ],
        'low_light' => [
            'label' => 'Not enough light',
            'rules' => [
                ['symptom', ['leggy_growth', 'pale_slow_growth', 'no_flowers_fruit'], 3, 'Stretched, pale or non-flowering growth suggests low light'],
                ['symptom', ['yellow_lower_leaves'], 1, 'Lower leaves are shed when light is short'],
                ['light', ['low'], 3, 'It gets low light'],
                ['shade', ['yes'], 2, 'The space is in shade'],
            ],
            'checks' => ['Compare how far the plant is from the window or open sky.', 'Notice whether it leans toward the light.'],
            'actions' => ['Move it somewhere brighter, gradually over a week or so.', 'Rotate the pot a quarter turn weekly for even growth.', 'Outdoors, move it to a spot with more direct light.'],
        ],
        'sun_or_heat_stress' => [
            'label' => 'Too much sun or heat',
            'rules' => [
                ['symptom', ['brown_spots', 'crispy_edges', 'wilting', 'curling_leaves'], 2, 'Scorched spots, dry edges and curling can follow strong sun or heat'],
                ['light', ['direct_sun'], 2, 'It gets hours of direct sun'],
                ['recent_change', ['heat'], 3, 'There was a hot spell'],
                ['recent_change', ['moved'], 1, 'A move into brighter light can scorch leaves'],
                ['onset', ['sudden'], 1, 'It appeared quickly'],
            ],
            'checks' => ['Look for damage on the leaves facing the sun.', 'Check whether the soil dries out in the afternoon.'],
            'actions' => ['Give afternoon shade or move it back from hot glass.', 'Water deeply in the morning or evening, not in the midday heat.', 'Leave scorched leaves; trim them only once new growth appears.'],
        ],
        'nutrient_shortage' => [
            'label' => 'Running low on nutrients',
            'rules' => [
                ['symptom', ['pale_slow_growth', 'yellow_lower_leaves', 'yellow_new_leaves'], 2, 'Pale, yellowing growth can mean the soil has run out of nutrients'],
                ['onset', ['gradual'], 1, 'It developed gradually'],
                ['watering', ['about_right'], 1, 'Watering looks right, so the soil itself may be the issue'],
                ['mature_plant', ['yes'], 2, 'The plant has used its potting mix for a long time'],
                ['soil', ['damp'], 1, 'The soil moisture seems fine'],
            ],
            'checks' => ['When did you last feed or repot it?', 'Check whether older leaves or new leaves are affected first: old leaves point to mobile nutrients like nitrogen.'],
            'actions' => ['Feed lightly with a balanced fertiliser, following the product label.', 'Refresh or top up the potting mix if it has not been changed for a year or more.', 'Do not feed a plant that is wilting from dry or waterlogged soil.'],
        ],
        'pests' => [
            'label' => 'Sap-sucking or chewing pests',
            'rules' => [
                ['pests_seen', ['yes'], 4, 'You can see insects'],
                ['symptom', ['sticky_residue'], 4, 'Sticky residue is often honeydew left by aphids, scale or whiteflies'],
                ['symptom', ['holes_in_leaves'], 3, 'Holes suggest chewing insects, caterpillars or slugs'],
                ['symptom', ['curling_leaves', 'yellow_new_leaves'], 1, 'Curled or pale new growth can follow feeding damage'],
                ['pests_seen', ['unsure'], 1, 'You are not sure, so a closer look is worthwhile'],
            ],
            'checks' => ['Look under leaves and along new shoots, ideally with a magnifier.', 'Check at dusk or with a torch for slugs and caterpillars.', 'Look for fine webbing or tiny moving dots.'],
            'actions' => ['Isolate the plant from others while you investigate.', 'Rinse leaves with water and wipe off insects; remove badly damaged leaves.', 'Pick off caterpillars and slugs by hand. If you choose a treatment, follow the product label.'],
        ],
        'powdery_mildew' => [
            'label' => 'Powdery mildew or a similar fungal problem',
            'rules' => [
                ['symptom', ['white_powder'], 6, 'A white powdery coating is the typical sign of mildew'],
                ['symptom', ['brown_spots'], 1, 'Spots can be an early fungal sign'],
                ['soil', ['damp', 'wet'], 1, 'Humid, still conditions favour fungus'],
                ['onset', ['gradual'], 1, 'It spread gradually'],
            ],
            'checks' => ['Look at both sides of leaves and the stems.', 'Notice whether air moves freely around the plant.'],
            'actions' => ['Remove the worst affected leaves and bin them, not compost.', 'Improve airflow by spacing or pruning, and water the soil rather than the leaves.', 'Keep leaves dry; in the garden, water early in the day.'],
        ],
        'transplant_shock' => [
            'label' => 'Adjusting after a move or repotting',
            'rules' => [
                ['recent_change', ['moved'], 4, 'It was moved or repotted recently'],
                ['symptom', ['wilting', 'leaf_drop', 'yellow_lower_leaves'], 1, 'Drooping and leaf loss are common while roots settle'],
                ['onset', ['sudden'], 1, 'It started soon after the change'],
                ['young_plant', ['yes'], 1, 'Young plants feel changes more'],
            ],
            'checks' => ['Compare the new light, temperature and watering with the old spot.', 'Check that the plant sits at the same depth as before.'],
            'actions' => ['Keep conditions steady and avoid more changes for a couple of weeks.', 'Water when the top of the soil is dry; do not feed while it recovers.', 'Provide light shade for a few days if it was moved outdoors.'],
        ],
        'cold_damage' => [
            'label' => 'Cold or a draught',
            'rules' => [
                ['recent_change', ['cold_draft'], 4, 'It was exposed to cold or a draught'],
                ['symptom', ['brown_spots', 'wilting', 'leaf_drop', 'curling_leaves'], 1, 'Dark patches, drooping and leaf loss can follow a chill'],
                ['onset', ['sudden'], 1, 'It appeared quickly'],
            ],
            'checks' => ['Check for cold windows, vents or doors close to the plant.', 'Outdoors, check recent night temperatures against what this crop tolerates.'],
            'actions' => ['Move it away from cold glass and draughts, or cover tender plants overnight outdoors.', 'Hold back on watering until growth resumes.', 'Trim only clearly dead tissue after the weather settles.'],
        ],
        'dry_air' => [
            'label' => 'Dry indoor air',
            'rules' => [
                ['symptom', ['brown_tips', 'crispy_edges'], 3, 'Brown tips and crisp edges are a classic sign of dry air'],
                ['indoors', ['yes'], 2, 'The plant lives indoors, where heating and air conditioning dry the air'],
                ['soil', ['damp', 'unknown'], 1, 'The soil moisture does not explain it'],
                ['onset', ['gradual'], 1, 'It developed gradually'],
            ],
            'checks' => ['Check whether the plant sits near a heater, radiator or air conditioner.', 'If the tap water is hard, mineral build-up can cause similar tips.'],
            'actions' => ['Move it away from heat sources and group plants together.', 'Occasionally use rainwater or filtered water if your tap water is very hard.', 'Trim brown tips with clean scissors if they bother you.'],
        ],
        'uneven_watering_fruit' => [
            'label' => 'Uneven watering affecting fruit',
            'rules' => [
                ['symptom', ['fruit_problems'], 4, 'Cracking, dark bottoms and fruit drop often follow swings between dry and wet'],
                ['watering', ['too_rarely', 'unsure'], 1, 'Watering may be irregular'],
                ['recent_change', ['heat'], 1, 'Heat makes fruit more sensitive to swings'],
            ],
            'checks' => ['Think about gaps between waterings in the last two weeks.', 'Check mulch depth: bare soil dries and wets in swings.'],
            'actions' => ['Water deeply and regularly so the soil stays evenly moist, not soggy.', 'Mulch the surface to even out moisture.', 'Remove affected fruit so the plant can focus on healthy ones.'],
        ],
        'flowering_or_pollination' => [
            'label' => 'Stress or too little pollination',
            'rules' => [
                ['symptom', ['no_flowers_fruit'], 3, 'Few flowers or fruit'],
                ['indoors', ['yes'], 2, 'Indoors there are few pollinating insects and often less light'],
                ['recent_change', ['heat'], 2, 'Very hot spells can make flowers drop'],
                ['young_plant', ['yes'], 2, 'Young plants often need time before flowering'],
                ['mature_plant', ['yes'], 1, 'Mature plants may need feeding to keep fruiting'],
            ],
            'checks' => ['Check the crop’s usual time to first flowers or fruit.', 'Look for flowers that open and drop without setting fruit.'],
            'actions' => ['Be patient with young plants; many crops need several weeks before flowering.', 'Gently shake or tap flowering stems to help pollination, or hand pollinate with a soft brush.', 'Use a feed made for flowering plants once buds appear, following its label.'],
        ],
        'natural_ageing' => [
            'label' => 'Normal ageing of older leaves',
            'rules' => [
                ['symptom', ['yellow_lower_leaves', 'leaf_drop'], 1, 'Older lower leaves naturally yellow and drop'],
                ['onset', ['gradual'], 2, 'It is slow, over weeks'],
                ['mature_plant', ['yes'], 2, 'The plant is mature'],
                ['soil', ['damp'], 1, 'Soil moisture looks normal'],
                ['watering', ['about_right'], 1, 'Watering looks right'],
            ],
            'checks' => ['Is it only one or two of the oldest leaves, while new growth is healthy?'],
            'actions' => ['Remove the old leaves once they are fully yellow or dry.', 'Carry on with your regular care and keep watching new growth.'],
        ],
    ],
];
