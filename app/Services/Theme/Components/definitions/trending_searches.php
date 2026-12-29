<?php

// What customers are actually typing into the search box, from the analytics rollup, or phrases the merchant writes, or those first and then the customers'.
// The two are never mixed up: a number of searches stands beside what was measured and beside nothing else.
return [
    'order' => 320, 'category' => 'discovery', 'performance' => 'light', 'accessibility' => ['needs_heading'],
    'app' => ['version' => 1, 'engine' => 3],
    'preview' => 'coupon', 'label' => 'trending_searches', 'pages' => ['home'], 'blocks' => ['phrase'],
    'hint' => 'the_terms_customers_actually_searched_for_taken_from_your_analytics',
    'without' => ['image_ratio'],
    'schema' => [
        'eyebrow' => ['type' => 'text',   'label' => 'eyebrow', 'default' => ''],
        'title'   => ['type' => 'text',   'label' => 'title', 'default' => ''],
        'terms_from' => ['type' => 'select', 'label' => 'where_the_phrases_come_from', 'default' => 'customers', 'options' => ['customers', 'written', 'mixed'],
                      'hint' => 'phrases_you_write_are_added_below_as_cards_and_stand_first'],
        'days'    => ['type' => 'number', 'label' => 'look_back_days', 'default' => 30, 'min' => 1, 'max' => 365, 'depends_on' => ['terms_from' => ['customers', 'mixed']]],
        'limit'   => ['type' => 'number', 'label' => 'max_items', 'default' => 10, 'min' => 1, 'max' => 24],
        'style'   => ['type' => 'select', 'label' => 'display_style', 'default' => 'chips',
                      'options' => ['chips', 'ranked']],
    ],
];
