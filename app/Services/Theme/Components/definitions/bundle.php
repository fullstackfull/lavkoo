<?php

return [
    'order' => 190, 'category' => 'products', 'performance' => 'light', 'accessibility' => ['needs_heading'],
    'app' => ['version' => 1, 'engine' => 1],
    'preview' => 'showcase', 'label' => 'bundle_buy_the_set', 'pages' => ['home'],
    'hint' => 'pick_the_products_of_a_set_show_what_it_costs_and_add_them_all_with_one_button',
    'without' => ['motion_stagger'],
    'website_only' => ['discount' => 'the_app_does_not_write_the_price_of_the_set_its_basket_takes_the_discount_off', 'button_text' => 'each_product_of_the_set_has_its_own_button_in_the_app'],
    'schema' => [
        'eyebrow'     => ['type' => 'text',    'label' => 'eyebrow', 'default' => ''],
        'title'       => ['type' => 'text',    'label' => 'title', 'default' => ''],
        'subtitle'    => ['type' => 'text',    'label' => 'subtitle', 'default' => ''],
        'product_ids' => ['type' => 'resource','label' => 'choose_products', 'default' => null,
                          'resource' => 'product', 'multiple' => true,
                          'hint' => 'pick_at_least_two_products_they_are_added_to_the_cart_together'],
        'discount'    => ['type' => 'number', 'label' => 'bundle_discount_percent', 'default' => 0, 'min' => 0, 'max' => 90,
                          'hint' => 'taken_off_the_shops_own_products_when_the_basket_holds_the_whole_set'],
        // A set from before the question was asked goes on taking its discount off the platform's own products alone; a new one is the platform's to pay for.
        'who_pays'    => ['type' => 'select', 'label' => 'who_pays_for_the_discount_on_products_of_sellers', 'default' => 'own_products', 'starts_as' => 'platform',
                          'options' => ['own_products', 'platform', 'shop', 'shared'], 'internal' => true,
                          'hint' => 'the_platform_pays_until_each_shop_agrees_in_its_own_panel'],
        'shop_share'  => ['type' => 'number', 'label' => 'percent_of_the_discount_the_shop_pays', 'default' => 50, 'min' => 1, 'max' => 99, 'internal' => true,
                          'depends_on' => ['who_pays' => ['shared']], 'hint' => 'the_platform_pays_the_rest'],
        'button_text' => ['type' => 'text',    'label' => 'button_text', 'default' => ''],
    ],
];
