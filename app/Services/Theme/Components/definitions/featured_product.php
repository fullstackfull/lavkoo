<?php

return [
    'order' => 45, 'category' => 'products', 'performance' => 'light', 'accessibility' => [],
    'app' => ['version' => 1, 'engine' => 2],
    'preview' => 'split', 'label' => 'featured_product', 'pages' => ['home'], 'hint' => 'one_product_with_room_to_be_looked_at',
    'needs' => ['products' => 'product_id'],
    'without' => ['image_ratio', 'motion_stagger'],
    'schema' => [
        'product_id' => ['type' => 'resource', 'label' => 'choose_product', 'default' => null, 'resource' => 'product'],
        'eyebrow' => ['type' => 'text', 'label' => 'eyebrow', 'default' => ''],
        'text' => ['type' => 'textarea', 'label' => 'body_text', 'default' => ''],
        'media_side' => ['type' => 'select', 'label' => 'image_side', 'default' => 'start', 'options' => ['start', 'end']],
        'show_brand' => ['type' => 'boolean', 'label' => 'show_the_brand', 'default' => true],
        'show_rating' => ['type' => 'boolean', 'label' => 'show_the_rating', 'default' => true],
        'add_to_cart' => ['type' => 'boolean', 'label' => 'add_to_cart_button', 'default' => true],
    ],
];
