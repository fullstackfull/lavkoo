<?php

use App\Services\Theme\Components\SharedFields;

// The brand equivalent of category_showcase: one brand, its logo, its products.
return [
    'order' => 310, 'category' => 'products', 'performance' => 'medium', 'accessibility' => ['needs_heading'],
    'app' => ['version' => 1, 'engine' => 1],
    'preview' => 'showcase', 'label' => 'brand_showcase', 'pages' => ['home'],
    'hint' => 'one_brand_with_its_logo_and_its_products',
    'schema' => [
        'subject_from' => SharedFields::BRAND_OF_THE_PAGE,
        'brand_id'    => ['type' => 'resource', 'label' => 'choose_brand', 'default' => null,
                          'resource' => 'brand', 'depends_on' => ['subject_from' => ['chosen']]],
        'eyebrow'     => ['type' => 'text',   'label' => 'eyebrow', 'default' => ''],
        'title'       => ['type' => 'text',   'label' => 'title_leave_empty_for_the_brand_name', 'default' => ''],
        'logo'        => ['type' => 'boolean','label' => 'show_the_brand_logo', 'default' => true],
        'style'       => ['type' => 'select', 'label' => 'display_style', 'default' => 'rail',
                          'options' => ['rail', 'grid']],
        'limit'       => ['type' => 'number', 'label' => 'max_products', 'default' => 10, 'min' => 1, 'max' => 24],
        'columns'     => ['type' => 'number', 'label' => 'columns', 'default' => 5, 'min' => 1, 'max' => 8, 'responsive' => true, 'depends_on' => ['style' => ['grid']]],
        'view_all'    => ['type' => 'boolean','label' => 'view_all_button', 'default' => true],
        'add_to_cart' => ['type' => 'boolean','label' => 'add_to_cart_button_on_each_card', 'default' => true],
    ],
];
