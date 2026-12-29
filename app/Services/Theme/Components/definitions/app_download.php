<?php

// Get the app — with the QR the deep-link system can already generate, so the code on
// the poster and the code on the page are the same link.
return [
    'order' => 340, 'category' => 'content', 'performance' => 'light', 'accessibility' => [],
    'app' => ['version' => 1, 'engine' => 1],
    'preview' => 'split', 'label' => 'get_the_app', 'pages' => ['home', 'footer'],
    'hint' => 'app_store_buttons_and_a_qr_code_that_opens_the_app_or_the_store',
    'without' => ['image_ratio', 'motion_stagger'],
    'website_only' => ['qr' => 'whoever_is_in_the_app_has_nothing_to_scan'],
    'picture' => ['size' => [660, 960], 'least' => [330, 480], 'fit' => 'contain'],
    'schema' => [
        'eyebrow'   => ['type' => 'text',    'label' => 'eyebrow', 'default' => ''],
        'title'     => ['type' => 'text',    'label' => 'title', 'default' => ''],
        'subtitle'  => ['type' => 'text',    'label' => 'subtitle', 'default' => ''],
        'image'     => ['type' => 'image',   'label' => 'phone_image', 'default' => ''],
        'store_score' => ['type' => 'text', 'label' => 'store_score', 'default' => '', 'hint' => 'the_true_score_your_app_has_in_the_store_empty_shows_nothing'],
        'downloads'   => ['type' => 'text', 'label' => 'downloads', 'default' => '', 'hint' => 'the_true_figure_the_store_shows_for_your_app_empty_shows_nothing'],
        'qr'        => ['type' => 'boolean', 'label' => 'show_a_qr_code', 'default' => true],
        'style'     => ['type' => 'select',  'label' => 'display_style', 'default' => 'split',
                        'options' => ['split', 'strip']],
    ],
];
