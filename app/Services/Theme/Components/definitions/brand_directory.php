<?php

use App\Services\Theme\Components\SharedFields;

return [
    'order' => 112, 'category' => 'brands', 'performance' => 'light', 'accessibility' => ['needs_heading'],
    'app' => ['version' => 1, 'engine' => 3],
    'preview' => 'directory', 'label' => 'brand_directory', 'pages' => ['home'], 'hint' => 'every_brand_under_its_first_letter_with_the_letters_to_jump_by',
    'without' => ['image_ratio'],
    'schema' => [
        ...SharedFields::HEADING,
        'style' => ['type' => 'select', 'label' => 'display_style', 'default' => 'names', 'options' => ['names', 'logos']],
        'columns' => ['type' => 'number', 'label' => 'columns', 'default' => 4, 'min' => 1, 'max' => 6, 'responsive' => true],
        'letters' => ['type' => 'boolean', 'label' => 'letters_to_jump_by', 'default' => true],
        'with_search' => ['type' => 'boolean', 'label' => 'a_field_to_find_a_brand', 'default' => true],
        'limit' => ['type' => 'number', 'label' => 'max_items', 'default' => 200, 'min' => 10, 'max' => 400, 'step' => 10],
    ],
];
