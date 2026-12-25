<?php

return [
    'order' => 330, 'category' => 'content', 'performance' => 'light', 'accessibility' => ['needs_heading'],
    'app' => ['version' => 1, 'engine' => 2],
    'preview' => 'tabs', 'label' => 'content_tabs', 'pages' => ['home'], 'blocks' => ['panel'], 'hint' => 'several_texts_in_the_space_of_one',
    'needs' => ['blocks' => ['title']],
    'schema' => [
        'title' => ['type' => 'text', 'label' => 'title', 'default' => ''],
        'style' => ['type' => 'select', 'label' => 'display_style', 'default' => 'line', 'options' => ['line', 'pills', 'side']],
    ],
];
