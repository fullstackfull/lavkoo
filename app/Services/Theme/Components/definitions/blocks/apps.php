<?php

return [
    'order' => 180,
    'label' => 'app_links', 'title_key' => 'title', 'image_key' => 'image',
    'picture' => ['size' => [660, 960], 'least' => [330, 480], 'fit' => 'contain'],
    'schema' => [
        'title'       => ['type' => 'text',  'label' => 'title', 'default' => ''],
        'image'       => ['type' => 'image', 'label' => 'image', 'default' => ''],
        'google_play' => ['type' => 'link',  'label' => 'google_play_url', 'default' => ''],
        'app_store'   => ['type' => 'link',  'label' => 'app_store_url', 'default' => ''],
    ],
];
