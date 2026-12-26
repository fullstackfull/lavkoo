<?php

return [
    'order' => 90,
    'label' => 'branch', 'title_key' => 'title',
    'schema' => [
        'title'   => ['type' => 'text',     'label' => 'branch_name', 'default' => ''],
        'address' => ['type' => 'textarea', 'label' => 'address', 'default' => ''],
        'hours'   => ['type' => 'text',     'label' => 'opening_hours', 'default' => ''],
        'phone'   => ['type' => 'text',     'label' => 'phone', 'default' => '', 'plain' => true],
        'link'    => ['type' => 'link',     'label' => 'map_link', 'default' => ''],
    ],
];
