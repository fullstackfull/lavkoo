<?php

use App\Services\Theme\Components\SharedFields;

return [
    'order' => 80, 'category' => 'hero', 'performance' => 'light', 'accessibility' => ['text_on_picture'],
    'app' => ['version' => 1, 'engine' => 1],
    'preview' => 'strip', 'label' => 'banner_strip', 'pages' => ['home'], 'hint' => 'full_width_campaign_strip_with_parallax_background',
    'without' => ['image_ratio', 'motion_stagger'],
    'website_only' => ['parallax' => 'the_picture_stands_still_in_the_app'],
    'schema' => [
        'image'       => ['type' => 'image',   'label' => 'background_image', 'default' => '', 'versions' => true],
        'eyebrow'     => ['type' => 'text',    'label' => 'eyebrow', 'default' => ''],
        'title'       => ['type' => 'text',    'label' => 'title', 'default' => ''],
        'subtitle'    => ['type' => 'text',    'label' => 'subtitle', 'default' => ''],
        'link'        => ['type' => 'link',    'label' => 'link', 'default' => ''],
        'button_text' => ['type' => 'text',    'label' => 'button_text', 'default' => ''],
        'place'       => ['type' => 'select',  'label' => 'content_position', 'default' => 'center', 'options' => ['start', 'center', 'end']],
        'height'      => ['type' => 'number', 'label' => 'height', 'default' => 320, 'min' => 120, 'max' => 900, 'step' => 10, 'responsive' => true],
        'overlay'     => ['type' => 'number', 'label' => 'overlay_opacity', 'default' => 45, 'min' => 0, 'max' => 100, 'step' => 5],
        'text_color'  => ['type' => 'color',   'label' => 'text_color', 'default' => '#ffffff'],
        'parallax'    => ['type' => 'boolean', 'label' => 'parallax', 'default' => true],
        ...SharedFields::PICTURES_OF_A_SECTION,
    ],
];
