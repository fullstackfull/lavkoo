<?php

use App\Services\Theme\Components\SharedFields;

return [
    'order' => 175, 'category' => 'products', 'performance' => 'medium', 'accessibility' => ['describe_pictures', 'needs_heading'],
    'app' => ['version' => 1, 'engine' => 2],
    'preview' => 'split', 'label' => 'shop_the_look', 'pages' => ['home'], 'blocks' => ['look_point'], 'hint' => 'one_picture_with_the_products_seen_in_it',
    'needs' => ['settings' => ['image'], 'blocks' => ['product_id'], 'picks' => 'product_id'],
    'picture' => ['as' => 'half', 'ratio' => '4:5'],
    'schema' => [
        'image' => SharedFields::PICTURE,
        'image_alt' => SharedFields::DESCRIPTION,
        ...SharedFields::HEADING,
        'media_side' => ['type' => 'select', 'label' => 'image_side', 'default' => 'start', 'options' => ['start', 'end']],
        'show_points' => ['type' => 'boolean', 'label' => 'show_the_points_on_the_picture', 'default' => true],
        'add_to_cart' => ['type' => 'boolean', 'label' => 'add_to_cart_button_on_each_card', 'default' => true],
        ...SharedFields::PICTURES_OF_A_SECTION,
    ],
];
