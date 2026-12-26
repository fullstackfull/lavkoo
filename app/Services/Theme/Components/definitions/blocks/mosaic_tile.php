<?php

use App\Services\Theme\Components\SharedFields;

return [
    'order' => 40,
    'label' => 'mosaic_tile', 'title_key' => 'title', 'image_key' => 'image',
    'schema' => [
        'banner_id'   => ['type' => 'banner', 'label' => 'linked_dashboard_banner', 'default' => null],
        'image'       => ['type' => 'image',  'label' => 'image', 'default' => '', 'versions' => true],
        // The tile's shape. In the grid: small/square 1x1, wide 2x1, tall 1x2,
        // large 2x2, strip a full-width rectangle row. In swipe display the shape
        // sets the card's width against the row height instead.
        'span'        => ['type' => 'select', 'label' => 'tile_shape', 'default' => 'small',
                          'options' => ['small', 'square', 'wide', 'tall', 'large', 'strip']],
        'first_on_phone' => ['type' => 'boolean', 'label' => 'first_on_a_phone_over_its_whole_width', 'default' => false, 'hint' => 'on_wide_screens_it_keeps_its_place_and_its_shape'],
        // Extra frames for the SAME tile: it crossfades through them in place, so one
        // slot can carry a campaign's three visuals without three tiles.
        'image_2'     => ['type' => 'image',  'label' => 'second_image_optional', 'default' => ''],
        'image_3'     => ['type' => 'image',  'label' => 'third_image_optional', 'default' => ''],
        'eyebrow'     => ['type' => 'text',   'label' => 'eyebrow', 'default' => ''],
        'title'       => ['type' => 'text',   'label' => 'title', 'default' => ''],
        'link'        => ['type' => 'link',   'label' => 'link', 'default' => ''],
        'button_text' => ['type' => 'text',   'label' => 'button_text', 'default' => ''],
        'text_color'  => ['type' => 'color',  'label' => 'text_color', 'default' => '#ffffff'],
        'overlay'     => ['type' => 'number', 'label' => 'overlay_opacity', 'default' => 30, 'min' => 0, 'max' => 100, 'step' => 5],
        ...SharedFields::PICTURE_OF_A_CARD,
    ],
];
