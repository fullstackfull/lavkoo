<?php

return [
    'order' => 345, 'category' => 'content', 'performance' => 'light', 'accessibility' => [],
    'app' => ['version' => 1, 'engine' => 2],
    'preview' => 'chips', 'label' => 'social_links', 'pages' => ['home'], 'hint' => 'the_accounts_of_the_shop_from_its_settings',
    'website_only' => ['width' => 'the_app_keeps_words_off_the_edge_of_a_phone_so_full_is_not_drawn_there'],
    'without' => ['image_ratio'],
    'schema' => [
        'title' => ['type' => 'text', 'label' => 'title', 'default' => ''],
        'style' => ['type' => 'select', 'label' => 'display_style', 'default' => 'icons', 'options' => ['icons', 'names', 'both']],
        'size' => ['type' => 'select', 'label' => 'size', 'default' => 'medium', 'options' => ['small', 'medium', 'large']],
    ],
];
