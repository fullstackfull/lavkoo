<?php

use App\Services\Theme\Components\SharedFields;

return [
    'order' => 45, 'category' => 'products', 'performance' => 'medium', 'accessibility' => ['needs_heading', 'describe_pictures'],
    'app' => 'the_app_does_not_know_this_component_yet',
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
