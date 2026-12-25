<?php

return [
    'order' => 160,
    'label' => 'contact_column', 'title_key' => 'title',
    'schema' => [
        'title'   => ['type' => 'text', 'label' => 'title', 'default' => ''],
        'address' => ['type' => 'textarea', 'label' => 'address', 'default' => ''],
        'phone'   => ['type' => 'text', 'label' => 'phone', 'default' => '', 'plain' => true],
        'email'   => ['type' => 'text', 'label' => 'email', 'default' => '', 'plain' => true],
    ],
];
