<?php

return [
    'order' => 170, 'category' => 'commerce', 'performance' => 'light', 'accessibility' => ['needs_heading'],
    'app' => ['version' => 1, 'engine' => 1],
    'preview' => 'coupon', 'label' => 'coupons', 'pages' => ['home'],
    'hint' => 'your_live_coupons_as_cards_the_customer_can_copy_with_one_tap',
    'without' => ['image_ratio'],
    'schema' => [
        'eyebrow' => ['type' => 'text',   'label' => 'eyebrow', 'default' => ''],
        'title'   => ['type' => 'text',   'label' => 'title', 'default' => ''],
        'style'   => ['type' => 'select', 'label' => 'display_style', 'default' => 'tickets',
                      'options' => ['tickets', 'cards', 'strip']],
        'limit'   => ['type' => 'number', 'label' => 'max_items', 'default' => 4, 'min' => 1, 'max' => 12],
        'columns' => ['type' => 'number', 'label' => 'columns', 'default' => 4, 'min' => 1, 'max' => 8, 'responsive' => true, 'depends_on' => ['style' => ['tickets', 'cards']]],
    ],
];
