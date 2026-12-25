<?php

use App\Services\Theme\Components\SharedFields;

return [
    'order' => 200,
    'label' => 'step', 'title_key' => 'title', 'image_key' => 'image',
    'schema' => [
        'image' => SharedFields::PICTURE,
        'image_alt' => SharedFields::DESCRIPTION,
        'title' => ['type' => 'text', 'label' => 'title', 'default' => ''],
        'body' => ['type' => 'textarea', 'label' => 'body_text', 'default' => ''],
        'product_id' => ['type' => 'resource', 'label' => 'choose_product', 'default' => null, 'resource' => 'product'],
    ],
];
