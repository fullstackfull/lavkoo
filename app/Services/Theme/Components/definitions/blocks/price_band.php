<?php

return [
    'order' => 130,
    'label' => 'price_band', 'title_key' => 'label',
    'schema' => [
        'label' => ['type' => 'text',   'label' => 'label_leave_empty_to_build_it_from_the_range', 'default' => ''],
        'min'   => ['type' => 'number', 'label' => 'from', 'default' => 0, 'min' => 0, 'max' => 1000000000],
        'max'   => ['type' => 'number', 'label' => 'to_leave_empty_for_no_ceiling', 'default' => 0, 'min' => 0, 'max' => 1000000000],
        'image' => ['type' => 'image',  'label' => 'background_image', 'default' => ''],
    ],
];
