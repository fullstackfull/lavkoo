<?php

use App\Services\Theme\Components\SharedFields;

// --- banner presentations beyond the plain rectangle -------------------------------
return [
    'order' => 60, 'category' => 'hero', 'performance' => 'light', 'accessibility' => ['describe_pictures'],
    'app' => ['version' => 1, 'engine' => 1],
    'preview' => 'split', 'label' => 'split_banner', 'pages' => ['home'], 'blocks' => ['split'], 'hint' => 'image_on_one_side_text_on_the_other_editorial_look',
    'without' => ['image_ratio', 'motion_stagger'],
    'picture' => 'half',
    'schema' => [
        'height' => ['type' => 'number', 'label' => 'media_height', 'default' => 460, 'min' => 120, 'max' => 900, 'step' => 10, 'responsive' => true],
        'gap'    => ['type' => 'number', 'label' => 'gap', 'default' => 0, 'min' => 0, 'max' => 64, 'step' => 2],
        ...SharedFields::PICTURES_OF_A_SECTION,
    ],
];
