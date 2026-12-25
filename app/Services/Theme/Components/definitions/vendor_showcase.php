<?php

return [
    'order' => 270, 'category' => 'vendors', 'performance' => 'medium', 'accessibility' => ['needs_heading'],
    'app' => 'needs_a_by_id_shop_products_endpoint_the_api_only_serves_by_slug',
    'preview' => 'showcase', 'label' => 'vendor_showcase', 'pages' => ['home'],
    'hint' => 'one_shop_with_its_cover_rating_and_products',
    'schema' => [
        'shop_id'     => ['type' => 'resource', 'label' => 'choose_vendor', 'default' => null,
                          'resource' => 'shop'],
        'eyebrow'     => ['type' => 'text',   'label' => 'eyebrow', 'default' => ''],
        'title'       => ['type' => 'text',   'label' => 'title_leave_empty_for_the_shop_name', 'default' => ''],
        'cover'       => ['type' => 'boolean','label' => 'show_the_shop_cover', 'default' => true],
        'stats'       => ['type' => 'boolean','label' => 'show_rating_and_product_count', 'default' => true],
        'style'       => ['type' => 'select', 'label' => 'display_style', 'default' => 'rail',
                          'options' => ['rail', 'grid']],
        'limit'       => ['type' => 'number', 'label' => 'max_products', 'default' => 10, 'min' => 1, 'max' => 24],
        'columns'     => ['type' => 'number', 'label' => 'columns', 'default' => 5, 'min' => 1, 'max' => 8, 'responsive' => true, 'depends_on' => ['style' => ['grid']]],
        'view_all'    => ['type' => 'boolean','label' => 'visit_the_shop_button', 'default' => true],
        'add_to_cart' => ['type' => 'boolean','label' => 'add_to_cart_button_on_each_card', 'default' => true],
    ],
];
