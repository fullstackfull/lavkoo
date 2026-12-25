<?php

use App\Services\Theme\Components\SharedFields;

return [
    'order' => 70,
    'label' => 'interest_tile', 'title_key' => 'title', 'image_key' => 'image',
    'schema' => [
        'image'      => ['type' => 'image',   'label' => 'image', 'default' => '', 'versions' => true],
        'image_alt'  => SharedFields::DESCRIPTION,
        'eyebrow'    => ['type' => 'text',    'label' => 'eyebrow', 'default' => ''],
        'title'      => ['type' => 'text',    'label' => 'title', 'default' => ''],
        'subtitle'   => ['type' => 'text',    'label' => 'subtitle', 'default' => ''],
        'link'       => ['type' => 'link',    'label' => 'link', 'default' => ''],
        'text_color' => ['type' => 'color',   'label' => 'text_color', 'default' => '#ffffff'],
        'overlay'    => ['type' => 'number', 'label' => 'overlay_opacity', 'default' => 35, 'min' => 0, 'max' => 100, 'step' => 5],
    ],
];
