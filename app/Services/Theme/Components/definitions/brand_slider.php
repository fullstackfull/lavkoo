<?php

return [
    'order' => 110, 'category' => 'brands', 'performance' => 'light', 'accessibility' => ['needs_heading', 'moves_by_itself'],
    'app' => ['version' => 1, 'engine' => 1],
    'preview' => 'marquee', 'label' => 'brand_slider', 'pages' => ['home'], 'hint' => 'brands_as_marquee_grid_or_story_cards',
    'website_only' => ['style' => 'story_looks_the_same_as_the_first_style_in_the_app'],
    'without' => ['image_ratio'],
    'schema' => [
        'eyebrow' => ['type' => 'text',    'label' => 'eyebrow', 'default' => ''],
        'title'   => ['type' => 'text',    'label' => 'title', 'default' => ''],
        'style'   => ['type' => 'select',  'label' => 'display_style', 'default' => 'marquee',
                      'options' => ['marquee', 'grid', 'story']],
        'limit'   => ['type' => 'number', 'label' => 'max_items', 'default' => 12, 'min' => 1, 'max' => 24],
    ],
];
