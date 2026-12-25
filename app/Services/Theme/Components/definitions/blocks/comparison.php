<?php

return [
    'order' => 100,
    'label' => 'before_after_pair', 'title_key' => 'title', 'image_key' => 'image',
    'schema' => [
        'image'  => ['type' => 'image', 'label' => 'before_image', 'default' => ''],
        'after'  => ['type' => 'image', 'label' => 'after_image', 'default' => ''],
        'title'  => ['type' => 'text',  'label' => 'title', 'default' => ''],
        'caption'=> ['type' => 'text',  'label' => 'caption', 'default' => ''],
    ],
];
