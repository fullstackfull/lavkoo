<?php

use App\Services\Theme\Components\SharedFields;

return [
    'order' => 300, 'category' => 'content', 'performance' => 'medium', 'accessibility' => ['describe_pictures'],
    'app' => ['version' => 1, 'engine' => 2],
    'preview' => 'mosaic', 'label' => 'image_gallery', 'pages' => ['home'], 'blocks' => ['picture'], 'hint' => 'your_pictures_in_a_grid_a_wall_or_a_row',
    'needs' => ['blocks' => ['image']],
    'picture' => [['when' => ['style' => ['masonry']], 'as' => 'tile', 'ratio' => 'free'], 'tile'],
    'schema' => [
        'eyebrow' => ['type' => 'text', 'label' => 'eyebrow', 'default' => ''],
        'title' => ['type' => 'text', 'label' => 'title', 'default' => ''],
        'style' => ['type' => 'select', 'label' => 'display_style', 'default' => 'grid', 'options' => ['grid', 'masonry', 'rail']],
        'columns' => ['type' => 'number', 'label' => 'columns', 'default' => 4, 'min' => 1, 'max' => 6, 'responsive' => true],
        'gap' => SharedFields::GAP,
        'caption' => ['type' => 'select', 'label' => 'caption', 'default' => 'below', 'options' => ['below', 'over', 'none']],
        'corner' => ['type' => 'number', 'label' => 'corner_radius', 'default' => 18, 'min' => 0, 'max' => 60, 'step' => 2],
        ...SharedFields::PICTURES_OF_A_SECTION,
    ],
];
