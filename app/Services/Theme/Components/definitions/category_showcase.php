<?php

use App\Services\Theme\Components\SharedFields;

// One chosen category, presented as its own storefront block: its page banner on top,
// its sub-categories as entry chips, then its products — the "show me this category
// with its banner" arrangement, composable anywhere on the home page.
return [
    'order' => 130, 'category' => 'products', 'performance' => 'medium', 'accessibility' => ['needs_heading'],
    'app' => ['version' => 1, 'engine' => 1],
    'preview' => 'showcase', 'label' => 'category_showcase', 'pages' => ['home'],
    'hint' => 'one_category_with_its_banner_its_sub_categories_and_its_products',
    'schema' => [
        'subject_from' => SharedFields::DEPARTMENT_OF_THE_PAGE,
        'category_id'  => ['type' => 'resource', 'label' => 'choose_category', 'default' => null,
                           'resource' => 'category', 'depends_on' => ['subject_from' => ['chosen']]],
        'eyebrow'      => ['type' => 'text',   'label' => 'eyebrow', 'default' => ''],
        'title'        => ['type' => 'text',   'label' => 'title_leave_empty_for_the_category_name', 'default' => ''],
        'banner'       => ['type' => 'boolean','label' => 'show_the_category_banner', 'default' => true],
        'sub_categories' => ['type' => 'boolean', 'label' => 'show_sub_category_chips', 'default' => true],
        'style'        => ['type' => 'select', 'label' => 'display_style', 'default' => 'rail',
                           'options' => ['rail', 'grid']],
        'limit'        => ['type' => 'number', 'label' => 'max_products', 'default' => 10, 'min' => 1, 'max' => 24],
        'columns'      => ['type' => 'number', 'label' => 'columns', 'default' => 5, 'min' => 1, 'max' => 8, 'responsive' => true, 'depends_on' => ['style' => ['grid']]],
        'view_all'     => ['type' => 'boolean','label' => 'view_all_button', 'default' => true],
        'add_to_cart'  => ['type' => 'boolean','label' => 'add_to_cart_button_on_each_card', 'default' => true],
    ],
];
