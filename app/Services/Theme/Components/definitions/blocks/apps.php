<?php

return [
    'order' => 180,
    'label' => 'app_links', 'title_key' => 'title', 'image_key' => 'image',
    'schema' => [
        'title'       => ['type' => 'text',  'label' => 'title', 'default' => ''],
        'image'       => ['type' => 'image', 'label' => 'image', 'default' => ''],
        'google_play' => ['type' => 'link',  'label' => 'google_play_url', 'default' => ''],
        'app_store'   => ['type' => 'link',  'label' => 'app_store_url', 'default' => ''],
    ],
];
