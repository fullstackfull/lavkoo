<?php

return [
    'order' => 190,
    'label' => 'point_on_the_picture', 'title_key' => 'title',
    'schema' => [
        'product_id' => ['type' => 'resource', 'label' => 'choose_product', 'default' => null, 'resource' => 'product'],
        'point' => ['type' => 'focal', 'label' => 'where_it_is_in_the_picture', 'default' => null, 'image_from' => 'section'],
        'title' => ['type' => 'text', 'label' => 'name_in_this_list', 'default' => '', 'hint' => 'only_you_see_it'],
    ],
];
