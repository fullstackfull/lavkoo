<?php

return [
    'order' => 30, 'category' => 'categories', 'performance' => 'light', 'accessibility' => ['needs_heading'],
    'app' => ['version' => 1, 'engine' => 1],
    'preview' => 'circles', 'label' => 'category_grid', 'pages' => ['home'], 'hint' => 'round_category_shortcuts_pulled_from_your_categories',
    'website_only' => ['style' => 'rail_and_mosaic_look_like_tiles_in_the_app'],
    'schema' => [
        'eyebrow' => ['type' => 'text',   'label' => 'eyebrow', 'default' => ''],
        'title'   => ['type' => 'text',   'label' => 'title', 'default' => ''],
        // Hand-pick the categories, in the order you pick them. Empty = the top-level
        // categories by priority, which is what the section did before.
        'category_ids' => ['type' => 'resource', 'label' => 'choose_categories', 'default' => null,
                           'resource' => 'category', 'multiple' => true],
        'style'   => ['type' => 'select', 'label' => 'display_style', 'default' => 'circles',
                      'options' => ['circles', 'cards', 'tiles', 'chips', 'rail', 'mosaic']],
        'limit'   => ['type' => 'number', 'label' => 'max_items', 'default' => 12, 'min' => 1, 'max' => 24, 'depends_on' => ['category_ids' => ['']]],
        'columns' => ['type' => 'number', 'label' => 'columns', 'default' => 6, 'min' => 1, 'max' => 8, 'responsive' => true, 'depends_on' => ['style' => ['circles', 'cards', 'tiles']]],
    ],
];
