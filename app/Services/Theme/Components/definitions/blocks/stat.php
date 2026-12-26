<?php

return [
    'order' => 60,
    'label' => 'stat', 'title_key' => 'label',
    'schema' => [
        'source' => ['type' => 'select', 'label' => 'value_source', 'default' => 'products',
                     'options' => ['products', 'brands', 'categories', 'customers', 'orders', 'custom']],
        'value'  => ['type' => 'text',   'label' => 'custom_value', 'default' => '',
                     'depends_on' => ['source' => ['custom']]],
        'label'  => ['type' => 'text',   'label' => 'label', 'default' => ''],
        'suffix' => ['type' => 'text',   'label' => 'suffix_for_example_plus', 'default' => ''],
        'icon'   => ['type' => 'select', 'label' => 'icon', 'default' => 'shipping',
                     'options' => ['shipping', 'authentic', 'returns', 'support', 'gift', 'secure']],
    ],
];
