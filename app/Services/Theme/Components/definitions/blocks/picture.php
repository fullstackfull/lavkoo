<?php

use App\Services\Theme\Components\SharedFields;

return [
    'order' => 210,
    'label' => 'picture', 'title_key' => 'title', 'image_key' => 'image',
    'schema' => [
        'image' => SharedFields::PICTURE,
        'title' => ['type' => 'text', 'label' => 'caption', 'default' => ''],
        'link' => ['type' => 'link', 'label' => 'link', 'default' => ''],
        ...SharedFields::PICTURE_OF_A_CARD,
    ],
];
