<?php

use App\Services\Theme\Components\SharedFields;

return [
    'order' => 80,
    'label' => 'story', 'title_key' => 'title', 'image_key' => 'image',
    'schema' => [
        'image'      => ['type' => 'image', 'label' => 'cover_image', 'default' => '', 'versions' => true],
        'video'      => ['type' => 'link',  'label' => 'video_url_mp4_optional', 'default' => ''],
        'image_alt'  => SharedFields::DESCRIPTION,
        'title'      => ['type' => 'text',  'label' => 'title', 'default' => ''],
        'link'       => ['type' => 'link',  'label' => 'link', 'default' => ''],
        'button_text'=> ['type' => 'text',  'label' => 'button_text', 'default' => ''],
    ],
];
