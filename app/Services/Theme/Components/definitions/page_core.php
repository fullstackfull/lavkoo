<?php

use App\Services\Theme\Components\CommonFields;
use App\Services\Theme\ShopScreens;

return [
    'order' => 1, 'category' => 'layout', 'performance' => 'light', 'accessibility' => [],
    'app' => ['version' => 1, 'engine' => 3],
    'preview' => 'bar', 'label' => 'the_page_itself', 'pages' => [ShopScreens::ZONE], 'hint' => 'what_this_page_does_stays_in_its_place_and_cannot_be_removed',
    'without' => array_keys(CommonFields::schema()),
    'schema' => [
        'side' => ['type' => 'select', 'label' => 'side_of_its_column', 'default' => 'theme', 'options' => ['theme', 'start', 'end'], 'hint' => 'filters_the_menu_of_the_account_or_the_pictures_of_a_product'],
        'columns' => ['type' => 'number', 'label' => 'products_in_a_row', 'default' => null, 'min' => 2, 'max' => 5],
        'page_width' => ['type' => 'select', 'label' => 'width', 'default' => 'theme', 'options' => ['theme', 'narrow', 'wide', 'full']],
        'bought_together' => ['type' => 'select', 'label' => 'bought_together_panel', 'default' => 'theme', 'options' => ['theme', 'pair'], 'hint' => 'the_panel_is_there_where_it_is_switched_on_for_the_shop_and_the_product_has_companions'],
        'related_products' => ['type' => 'select', 'label' => 'similar_products', 'default' => 'theme', 'options' => ['theme', 'compact']],
        'page_heading' => ['type' => 'select', 'label' => 'heading_style', 'default' => 'theme', 'options' => ['theme', 'center', 'plain']],
    ],
];
