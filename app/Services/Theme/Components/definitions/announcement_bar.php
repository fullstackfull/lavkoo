<?php

return [
    'order' => 10, 'category' => 'hero', 'performance' => 'light', 'accessibility' => ['keep_it_short'],
    'app' => ['version' => 1, 'engine' => 1],
    'preview' => 'bar', 'label' => 'announcement_bar', 'pages' => ['header'], 'hint' => 'a_thin_message_bar_above_the_header',
    'schema' => [
        'text'      => ['type' => 'text', 'label' => 'text', 'default' => ''],
        'link'      => ['type' => 'link', 'label' => 'link', 'default' => null],
        'dismissible' => ['type' => 'boolean', 'label' => 'dismissible', 'default' => true],
    ],
];
