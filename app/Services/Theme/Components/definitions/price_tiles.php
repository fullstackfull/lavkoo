<?php

// Shop by what the customer can spend, which is how a lot of people actually shop.
return [
    'order' => 350, 'category' => 'discovery', 'performance' => 'light', 'accessibility' => ['needs_heading'],
    'app' => ['version' => 1, 'engine' => 1],
    'preview' => 'tiles', 'label' => 'shop_by_price', 'pages' => ['home'],
    'blocks' => ['price_band'],
    'hint' => 'tiles_that_lead_to_a_price_filtered_listing',
    'picture' => ['as' => 'tile', 'height' => 118],
    'without' => ['image_ratio'],
    'schema' => [
        'eyebrow' => ['type' => 'text',   'label' => 'eyebrow', 'default' => ''],
        'title'   => ['type' => 'text',   'label' => 'title', 'default' => ''],
        'columns' => ['type' => 'number', 'label' => 'columns', 'default' => 4, 'min' => 1, 'max' => 8, 'responsive' => true],
    ],
];
