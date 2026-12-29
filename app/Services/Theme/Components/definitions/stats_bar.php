<?php

// --- Storytelling, trust and conversion -------------------------------------------
return [
    'order' => 180, 'category' => 'content', 'performance' => 'light', 'accessibility' => ['keep_it_short'],
    'app' => ['version' => 1, 'engine' => 1],
    'preview' => 'usp', 'label' => 'store_stats', 'pages' => ['home'],
    'hint' => 'counters_that_count_up_products_brands_customers_and_anything_you_add',
    'blocks' => ['stat'],
    'without' => ['image_ratio'],
    'schema' => [
        'eyebrow'    => ['type' => 'text',   'label' => 'eyebrow', 'default' => ''],
        'title'      => ['type' => 'text',   'label' => 'title', 'default' => ''],
        'columns'    => ['type' => 'number', 'label' => 'columns', 'default' => 4, 'min' => 1, 'max' => 8, 'responsive' => true],
        'style'      => ['type' => 'select', 'label' => 'display_style', 'default' => 'boxed',
                         'options' => ['boxed', 'dark']],
        'animate'    => ['type' => 'boolean','label' => 'count_up_when_it_scrolls_into_view', 'default' => true],
    ],
];
