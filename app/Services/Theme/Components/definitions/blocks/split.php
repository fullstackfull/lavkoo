<?php

use App\Services\Theme\Components\SharedFields;

return [
    'order' => 30,
    'label' => 'split_panel', 'title_key' => 'title', 'image_key' => 'image',
    'schema' => [
        'banner_id'   => ['type' => 'banner', 'label' => 'linked_dashboard_banner', 'default' => null],
        'image'       => ['type' => 'image',  'label' => 'image', 'default' => '', 'versions' => true],
        'media_side'  => ['type' => 'select', 'label' => 'image_side', 'default' => 'start',
                          'options' => ['start', 'end']],
        'eyebrow'     => ['type' => 'text',   'label' => 'eyebrow', 'default' => ''],
        'title'       => ['type' => 'text',   'label' => 'title', 'default' => ''],
        'body'        => ['type' => 'textarea', 'label' => 'body_text', 'default' => ''],
        'link'        => ['type' => 'link',   'label' => 'link', 'default' => ''],
        'button_text' => ['type' => 'text',   'label' => 'button_text', 'default' => ''],
        'background'  => ['type' => 'color',  'label' => 'panel_background', 'default' => null],
        ...SharedFields::PICTURE_OF_A_CARD,
    ],
];
