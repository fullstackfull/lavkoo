<?php

// What customers are actually typing into the search box, from the analytics rollup.
// Not a guess and not a hand-written list: a shop's own demand, on its own home page.
return [
    'order' => 320, 'category' => 'discovery', 'performance' => 'light', 'accessibility' => ['needs_heading'],
    'app' => 'no_public_endpoint_for_search_terms',
    'preview' => 'coupon', 'label' => 'trending_searches', 'pages' => ['home'],
    'hint' => 'the_terms_customers_actually_searched_for_taken_from_your_analytics',
    'schema' => [
        'eyebrow' => ['type' => 'text',   'label' => 'eyebrow', 'default' => ''],
        'title'   => ['type' => 'text',   'label' => 'title', 'default' => ''],
        'days'    => ['type' => 'number', 'label' => 'look_back_days', 'default' => 30, 'min' => 1, 'max' => 365],
        'limit'   => ['type' => 'number', 'label' => 'max_items', 'default' => 10, 'min' => 1, 'max' => 24],
        'style'   => ['type' => 'select', 'label' => 'display_style', 'default' => 'chips',
                      'options' => ['chips', 'ranked']],
    ],
];
