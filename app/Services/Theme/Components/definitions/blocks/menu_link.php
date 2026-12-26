<?php

use App\Services\Theme\Components\SharedFields;

return [
    'order' => 210,
    'label' => 'menu_link', 'title_key' => 'text',
    'schema' => [
        'text' => ['type' => 'text', 'label' => 'text', 'default' => ''],
        'link' => SharedFields::BUTTON['link'],
        'place' => ['type' => 'select', 'label' => 'where_the_link_stands', 'default' => 'in_the_bar', 'options' => ['in_the_bar', 'over_the_departments']],
        'tone' => ['type' => 'select', 'label' => 'colour', 'default' => 'like_the_others', 'options' => ['like_the_others', 'brand_colour', 'accent', 'highlight']],
        ...SharedFields::SEASON,
    ],
];
