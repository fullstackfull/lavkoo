<?php

return [
    'order' => 50,
    'label' => 'highlight', 'title_key' => 'title', 'image_key' => 'image',
    'picture' => ['size' => [96, 96], 'least' => [44, 44], 'fit' => 'contain'],
    'schema' => [
        'icon'     => ['type' => 'select', 'label' => 'icon', 'default' => 'shipping',
                       'options' => ['shipping', 'authentic', 'returns', 'support', 'gift', 'secure'], 'depends_on' => ['image' => ['']]],
        'image'    => ['type' => 'image',  'label' => 'custom_icon_image', 'default' => ''],
        'title'    => ['type' => 'text',   'label' => 'title', 'default' => ''],
        'subtitle' => ['type' => 'text',   'label' => 'subtitle', 'default' => ''],
        'link'     => ['type' => 'link',   'label' => 'link', 'default' => ''],
    ],
];
