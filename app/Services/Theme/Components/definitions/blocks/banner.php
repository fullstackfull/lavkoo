<?php

use App\Services\Theme\Components\SharedFields;

return [
    'order' => 20,
    'label' => 'banner_tile', 'title_key' => 'title', 'image_key' => 'image',
    'schema' => [
        'banner_id'   => ['type' => 'banner', 'label' => 'linked_dashboard_banner', 'default' => null],
        'image'       => ['type' => 'image', 'label' => 'image', 'default' => '', 'versions' => true],
        // Extra frames for the SAME card: it crossfades through them in place, so
        // one slot carries a campaign's several visuals without several cards.
        'image_2'     => ['type' => 'image', 'label' => 'second_image_optional', 'default' => ''],
        'image_3'     => ['type' => 'image', 'label' => 'third_image_optional', 'default' => ''],
        'badge'       => ['type' => 'text',  'label' => 'badge', 'default' => ''],
        'title'       => ['type' => 'text',  'label' => 'title', 'default' => ''],
        'subtitle'    => ['type' => 'text',  'label' => 'subtitle', 'default' => ''],
        'link'        => ['type' => 'link',  'label' => 'link', 'default' => ''],
        'button_text' => ['type' => 'text',  'label' => 'button_text', 'default' => ''],
        ...SharedFields::PICTURE_OF_A_CARD,
    ],
];
