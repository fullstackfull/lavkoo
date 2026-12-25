<?php

return [
    'order' => 150, 'category' => 'products', 'performance' => 'light', 'accessibility' => ['needs_heading'],
    'app' => ['version' => 1, 'engine' => 1],
    'preview' => 'rail', 'label' => 'featured_deal', 'pages' => ['home'],
    'hint' => 'products_of_the_running_featured_deal_campaign',
    'schema' => [
        'eyebrow'     => ['type' => 'text',   'label' => 'eyebrow', 'default' => ''],
        'title'       => ['type' => 'text',   'label' => 'title', 'default' => ''],
        'style'       => ['type' => 'select', 'label' => 'display_style', 'default' => 'rail',
                          'options' => ['rail', 'grid']],
        'limit'       => ['type' => 'number', 'label' => 'max_products', 'default' => 10, 'min' => 1, 'max' => 24],
        'columns'     => ['type' => 'number', 'label' => 'columns', 'default' => 5, 'min' => 1, 'max' => 8, 'responsive' => true, 'depends_on' => ['style' => ['grid']]],
        'add_to_cart' => ['type' => 'boolean','label' => 'add_to_cart_button_on_each_card', 'default' => true],
    ],
];
