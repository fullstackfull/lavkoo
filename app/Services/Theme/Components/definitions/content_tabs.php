<?php

return [
    'order' => 330, 'category' => 'content', 'performance' => 'light', 'accessibility' => ['needs_heading'],
    'app' => ['version' => 1, 'engine' => 2],
    'preview' => 'tabs', 'label' => 'content_tabs', 'pages' => ['home'], 'blocks' => ['panel'], 'hint' => 'several_texts_in_the_space_of_one',
    'needs' => ['blocks' => ['title']],
    'website_only' => ['width' => 'the_app_keeps_words_off_the_edge_of_a_phone_so_full_is_not_drawn_there'],
    'without' => ['image_ratio'],
    'schema' => [
        'title' => ['type' => 'text', 'label' => 'title', 'default' => ''],
        'style' => ['type' => 'select', 'label' => 'display_style', 'default' => 'line', 'options' => ['line', 'pills', 'side']],
    ],
];
