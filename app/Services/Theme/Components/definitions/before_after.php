<?php

return [
    'order' => 250, 'category' => 'content', 'performance' => 'medium', 'accessibility' => ['describe_pictures'],
    'app' => ['version' => 1, 'engine' => 1],
    'preview' => 'beforeafter', 'label' => 'before_and_after', 'pages' => ['home'],
    'blocks' => ['comparison'],
    'hint' => 'a_slider_the_customer_drags_to_compare_two_photos',
    'without' => ['image_ratio'],
    'schema' => [
        'eyebrow' => ['type' => 'text',   'label' => 'eyebrow', 'default' => ''],
        'title'   => ['type' => 'text',   'label' => 'title', 'default' => ''],
        'columns' => ['type' => 'number', 'label' => 'columns', 'default' => 2, 'min' => 1, 'max' => 8, 'responsive' => true],
        'height'  => ['type' => 'number', 'label' => 'height', 'default' => 360, 'min' => 120, 'max' => 900, 'step' => 10, 'responsive' => true],
    ],
];
