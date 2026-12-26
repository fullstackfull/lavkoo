<?php

return [
    'order' => 240,
    'label' => 'button', 'title_key' => 'title',
    'schema' => [
        'title' => ['type' => 'text', 'label' => 'button_text', 'default' => ''],
        'link' => ['type' => 'link', 'label' => 'link', 'default' => ''],
        'style' => ['type' => 'select', 'label' => 'display_style', 'default' => 'primary', 'options' => ['primary', 'outline', 'quiet', 'underlined']],
    ],
];
