<?php

return [
    'order' => 230, 'category' => 'content', 'performance' => 'light', 'accessibility' => ['needs_heading'],
    'app' => ['version' => 1, 'engine' => 1],
    'preview' => 'columns', 'label' => 'our_branches', 'pages' => ['home'],
    'blocks' => ['branch'],
    'hint' => 'addresses_opening_hours_and_a_map_link_for_each_branch',
    'without' => ['image_ratio'],
    'schema' => [
        'eyebrow' => ['type' => 'text',   'label' => 'eyebrow', 'default' => ''],
        'title'   => ['type' => 'text',   'label' => 'title', 'default' => ''],
        'style'   => ['type' => 'select', 'label' => 'display_style', 'default' => 'cards',
                      'options' => ['cards', 'list']],
        'columns' => ['type' => 'number', 'label' => 'columns', 'default' => 3, 'min' => 1, 'max' => 8, 'responsive' => true, 'depends_on' => ['style' => ['cards']]],
    ],
];
