<?php

return [
    'order' => 100, 'category' => 'content', 'performance' => 'light', 'accessibility' => ['keep_it_short'],
    'app' => ['version' => 1, 'engine' => 1],
    'preview' => 'usp', 'label' => 'service_highlights', 'pages' => ['home'], 'blocks' => ['usp'], 'hint' => 'trust_badges_such_as_free_shipping_and_authentic_products',
    'without' => ['heading_style', 'image_ratio'],
    'schema' => [
        'columns' => ['type' => 'number', 'label' => 'columns', 'default' => 4, 'min' => 1, 'max' => 8, 'responsive' => true],
        'style'   => ['type' => 'select',  'label' => 'display_style', 'default' => 'boxed',
                      'options' => ['boxed', 'plain', 'dark']],
    ],
];
