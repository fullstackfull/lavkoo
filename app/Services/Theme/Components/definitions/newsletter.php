<?php

return [
    'order' => 370, 'category' => 'commerce', 'performance' => 'light', 'accessibility' => [],
    'app' => ['version' => 1, 'engine' => 3],
    'preview' => 'form', 'label' => 'newsletter', 'pages' => ['home', 'footer'], 'hint' => 'email_signup_panel',
    'without' => ['image_ratio', 'motion_stagger'],
    'schema' => [
        'title'    => ['type' => 'text', 'label' => 'title', 'default' => ''],
        'subtitle' => ['type' => 'text', 'label' => 'subtitle', 'default' => ''],
        'style'    => ['type' => 'select', 'label' => 'display_style', 'default' => 'panel',
                       'options' => ['panel', 'inline', 'split']],
    ],
];
