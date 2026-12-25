<?php

return [
    'order' => 170,
    'label' => 'social_links', 'title_key' => 'title',
    'schema' => [
        'title'     => ['type' => 'text', 'label' => 'title', 'default' => ''],
        'facebook'  => ['type' => 'link', 'label' => 'facebook', 'default' => ''],
        'instagram' => ['type' => 'link', 'label' => 'instagram', 'default' => ''],
        'tiktok'    => ['type' => 'link', 'label' => 'tiktok', 'default' => ''],
        'youtube'   => ['type' => 'link', 'label' => 'youtube', 'default' => ''],
        'x'         => ['type' => 'link', 'label' => 'x_twitter', 'default' => ''],
    ],
];
