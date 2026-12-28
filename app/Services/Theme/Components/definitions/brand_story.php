<?php

use App\Services\Theme\Components\SharedFields;

return [
    'order' => 205, 'category' => 'brands', 'performance' => 'light', 'accessibility' => ['describe_pictures', 'needs_heading'],
    'app' => ['version' => 1, 'engine' => 2],
    'preview' => 'split', 'label' => 'brand_story', 'pages' => ['home'], 'hint' => 'a_brand_in_its_own_words_and_the_way_to_its_products',
    'needs' => ['settings' => ['title', 'subtitle']],
    'without' => ['image_ratio', 'motion_stagger'],
    'picture' => [['when' => ['style' => ['side']], 'as' => 'half'], 'band'],
    'schema' => [
        'subject_from' => SharedFields::BRAND_OF_THE_PAGE,
        'brand_id' => ['type' => 'resource', 'label' => 'choose_brand', 'default' => null, 'resource' => 'brand', 'depends_on' => ['subject_from' => ['chosen']]],
        'image' => SharedFields::PICTURE,
        'image_alt' => SharedFields::DESCRIPTION,
        ...SharedFields::HEADING,
        'button_text' => ['type' => 'text', 'label' => 'button_text', 'default' => ''],
        'style' => ['type' => 'select', 'label' => 'display_style', 'default' => 'side', 'options' => ['side', 'over']],
        'media_side' => ['type' => 'select', 'label' => 'image_side', 'default' => 'start', 'options' => ['start', 'end']],
        'height' => ['type' => 'number', 'label' => 'media_height', 'default' => 420, 'min' => 160, 'max' => 800, 'step' => 10, 'responsive' => true],
        'logo' => ['type' => 'boolean', 'label' => 'show_the_logo', 'default' => true],
        ...SharedFields::PICTURES_OF_A_SECTION,
    ],
];
