<?php

use App\Services\Theme\Components\CommonFields;
use App\Services\Theme\Components\SharedFields;
use App\Services\Theme\ShopScreens;

return [
    'order' => 1, 'category' => 'layout', 'performance' => 'light', 'accessibility' => [],
    'app' => ['version' => 1, 'engine' => 3],
    'preview' => 'bar', 'label' => 'the_page_itself', 'pages' => [ShopScreens::ZONE], 'hint' => 'what_this_page_does_stays_in_its_place_and_cannot_be_removed',
    'without' => array_keys(CommonFields::schema()),
    'website_only' => array_fill_keys(['bought_together', 'related_products', 'heading_image', 'shopper_may_change_columns', 'tile_image'], 'the_app_draws_this_page_its_own_way_so_this_is_seen_on_the_website'),
    'schema' => [
        'side' => ['type' => 'select', 'label' => 'side_of_its_column', 'default' => 'theme', 'options' => ['theme', 'start', 'end'], 'hint' => 'filters_the_menu_of_the_account_or_the_pictures_of_a_product'],
        'columns' => ['type' => 'number', 'label' => 'products_in_a_row', 'default' => null, 'min' => 2, 'max' => 5],
        'page_width' => ['type' => 'select', 'label' => 'width', 'default' => 'theme', 'options' => ['theme', 'narrow', 'wide', 'full']],
        'bought_together' => ['type' => 'select', 'label' => 'bought_together_panel', 'default' => 'theme', 'options' => ['theme', 'pair'], 'hint' => 'the_panel_is_there_where_it_is_switched_on_for_the_shop_and_the_product_has_companions'],
        'related_products' => ['type' => 'select', 'label' => 'similar_products', 'default' => 'theme', 'options' => ['theme', 'compact']],
        'page_heading' => ['type' => 'select', 'label' => 'heading_style', 'default' => 'theme', 'options' => ['theme', 'center', 'plain', 'beside']],
        'heading_text' => ['type' => 'textarea', 'label' => 'two_lines_under_the_title', 'default' => '', 'depends_on' => ['page_heading' => ['beside']]],
        'heading_image' => ['label' => 'picture_beside_the_title', 'depends_on' => ['page_heading' => ['beside']], 'hint' => 'without_one_the_banner_of_the_department_or_the_brand_is_shown'] + SharedFields::PICTURE,
        'heading_image_alt' => ['depends_on' => ['page_heading' => ['beside']]] + SharedFields::DESCRIPTION,
        'heading_link' => ['type' => 'link', 'label' => 'link', 'default' => '', 'depends_on' => ['page_heading' => ['beside']]],
        'shopper_may_change_columns' => ['type' => 'boolean', 'label' => 'the_shopper_may_choose_how_many_stand_in_a_row', 'default' => false, 'hint' => 'three_or_four_on_a_computer_and_one_or_two_on_a_phone_and_their_browser_remembers_it'],
        'tile_image' => ['label' => 'campaign_among_the_products', 'hint' => 'a_tile_as_large_as_a_product_shown_once_on_each_page_of_the_list'] + SharedFields::PICTURE,
        'tile_image_alt' => SharedFields::DESCRIPTION,
        'tile_title' => ['type' => 'text', 'label' => 'title', 'default' => ''],
        'tile_text' => ['type' => 'text', 'label' => 'a_line_under_the_title', 'default' => ''],
        'tile_link' => ['type' => 'link', 'label' => 'link', 'default' => ''],
        'tile_color' => ['type' => 'color', 'label' => 'panel_background', 'default' => null, 'hint' => 'the_words_stand_on_this_colour_and_choose_a_light_or_a_dark_ink_for_it'],
        'tile_position' => ['type' => 'number', 'label' => 'place_among_the_products', 'default' => 4, 'min' => 1, 'max' => 20],
    ],
];
