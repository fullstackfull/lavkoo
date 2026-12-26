<?php

return [
    'order' => 14, 'category' => 'products', 'performance' => 'light', 'accessibility' => ['keep_it_short', 'describe_pictures'],
    'app' => ['version' => 1, 'engine' => 3],
    'preview' => 'rail', 'label' => 'signs_on_products', 'pages' => ['header'], 'blocks' => ['product_sign'], 'hint' => 'your_own_words_on_the_cards_of_the_products_you_pick_anywhere_in_the_shop',
    'needs' => ['blocks' => ['text']],
    'without' => ['background'],
    'picture' => ['size' => [960, 540], 'least' => [480, 270]],
    'schema' => [],
];
