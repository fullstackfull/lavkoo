<?php

return [
    'order' => 280, 'category' => 'content', 'performance' => 'light', 'accessibility' => ['needs_heading'],
    'app' => ['version' => 1, 'engine' => 1],
    'preview' => 'quotes', 'label' => 'customer_voices', 'pages' => ['home'], 'hint' => 'real_product_reviews_from_your_customers',
    'without' => ['image_ratio'],
    'schema' => [
        'eyebrow'    => ['type' => 'text',   'label' => 'eyebrow', 'default' => ''],
        'title'      => ['type' => 'text',   'label' => 'title', 'default' => ''],
        'style'      => ['type' => 'select', 'label' => 'display_style', 'default' => 'cards',
                         'options' => ['cards', 'wall', 'compact']],
        'limit'      => ['type' => 'number', 'label' => 'max_items', 'default' => 3, 'min' => 1, 'max' => 12],
        'columns'    => ['type' => 'number', 'label' => 'columns', 'default' => 3, 'min' => 1, 'max' => 8, 'responsive' => true, 'depends_on' => ['style' => ['cards', 'wall']]],
        'min_rating' => ['type' => 'number', 'label' => 'minimum_rating', 'default' => 4, 'min' => 1, 'max' => 5],
    ],
];
