<?php

use App\Services\Theme\Components\SharedFields;

return [
    'order' => 20, 'category' => 'hero', 'performance' => 'medium', 'accessibility' => ['describe_pictures', 'text_on_picture', 'moves_by_itself'],
    'app' => ['version' => 1, 'engine' => 1],
    'preview' => 'hero', 'label' => 'hero_banner', 'pages' => ['home'], 'blocks' => ['slide'], 'hint' => 'full_width_slideshow_add_a_slide_per_campaign',
    'without' => ['image_ratio', 'motion_stagger'],
    'picture' => [['when' => ['hero_style' => ['split']], 'as' => 'half'], 'band'],
    'schema' => [
        'hero_style' => ['type' => 'select', 'look' => true, 'label' => 'display_style', 'default' => 'theme', 'options' => ['theme', 'stage', 'editorial', 'immersive', 'split', 'centered', 'glass', 'fullscreen']],
        'autoplay'  => ['type' => 'boolean', 'label' => 'autoplay', 'default' => true],
        'interval'  => ['type' => 'number', 'label' => 'interval_ms', 'default' => 5000, 'min' => 2000, 'max' => 15000, 'step' => 500, 'depends_on' => ['autoplay' => [true]]],
        'height'    => ['type' => 'number', 'label' => 'height', 'default' => 420, 'min' => 120, 'max' => 900, 'step' => 10, 'responsive' => true],
        'ken_burns' => ['type' => 'boolean', 'label' => 'slow_zoom_animation', 'default' => true],
        ...SharedFields::PICTURES_OF_A_SECTION,
    ],
];
