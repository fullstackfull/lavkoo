<?php

return [
    'order' => 240, 'category' => 'commerce', 'performance' => 'light', 'accessibility' => [],
    'app' => ['version' => 1, 'engine' => 1],
    'preview' => 'bar', 'label' => 'ship_today_countdown', 'pages' => ['home'],
    'hint' => 'order_within_x_to_have_it_shipped_today_counts_down_to_your_cut_off_time',
    'without' => ['image_ratio', 'motion_stagger'],
    'schema' => [
        'cutoff'   => ['type' => 'text',   'label' => 'cut_off_time_24h', 'default' => '16:00', 'plain' => true],
        'title'    => ['type' => 'text',   'label' => 'title', 'default' => ''],
        'subtitle' => ['type' => 'text',   'label' => 'subtitle', 'default' => ''],
        'style'    => ['type' => 'select', 'label' => 'display_style', 'default' => 'strip',
                       'options' => ['strip', 'card']],
    ],
];
