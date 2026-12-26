<?php

use App\Services\Theme\Components\SharedFields;

return [
    'order' => 45, 'category' => 'products', 'performance' => 'medium', 'accessibility' => ['needs_heading', 'describe_pictures'],
    'app' => ['version' => 1, 'engine' => 3],
    'picture' => [
        ['when' => ['layout' => ['side']], 'as' => 'half', 'height' => 520, 'phone_height' => 400],
        ['when' => ['layout' => ['over']], 'as' => 'band', 'height' => 560, 'phone_height' => 440],
        ['as' => 'band', 'height' => 520, 'phone_height' => 400],
    ],
    'preview' => 'split', 'label' => 'editorial_collection', 'pages' => ['home'], 'hint' => 'a_large_picture_with_its_story_and_the_products_that_belong_to_it',
    'schema' => [
        ...SharedFields::HEADING,
        'image' => SharedFields::PICTURE,
        'image_alt' => SharedFields::DESCRIPTION,
        ...SharedFields::BUTTON,
        ...SharedFields::PRODUCTS_FROM,
        'layout' => ['type' => 'select', 'label' => 'display_style', 'default' => 'side', 'options' => ['side', 'over', 'wide']],
        'media_side' => ['type' => 'select', 'label' => 'picture_side', 'default' => 'start', 'options' => ['start', 'end'], 'depends_on' => ['layout' => ['side']]],
        'limit' => ['type' => 'number', 'label' => 'max_products', 'default' => 4, 'min' => 1, 'max' => 12],
        'columns' => ['type' => 'number', 'label' => 'columns', 'default' => 4, 'min' => 1, 'max' => 6, 'responsive' => true, 'depends_on' => ['layout' => ['over', 'wide']]],
        'add_to_cart' => ['type' => 'boolean', 'label' => 'add_to_cart_button_on_each_card', 'default' => true],
        ...SharedFields::PICTURES_OF_A_SECTION,
    ],
];
