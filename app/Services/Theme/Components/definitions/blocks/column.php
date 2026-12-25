<?php

use App\Services\Theme\Components\SharedFields;

return [
    'order' => 220,
    'label' => 'column', 'title_key' => 'title', 'image_key' => 'image',
    'schema' => [
        'image' => SharedFields::PICTURE,
        'title' => ['type' => 'text', 'label' => 'title', 'default' => ''],
        'body' => ['type' => 'textarea', 'label' => 'body_text', 'default' => ''],
        ...SharedFields::BUTTON,
        ...SharedFields::PICTURE_OF_A_CARD,
    ],
];
