<?php

return [
    'order' => 190, 'category' => 'products', 'performance' => 'light', 'accessibility' => ['needs_heading'],
    'app' => ['version' => 1, 'engine' => 1],
    'preview' => 'showcase', 'label' => 'bundle_buy_the_set', 'pages' => ['home'],
    'hint' => 'pick_the_products_of_a_set_show_what_it_costs_and_add_them_all_with_one_button',
    'without' => ['motion_stagger'],
    'website_only' => ['discount' => 'the_app_shows_the_price_of_each_product_and_no_discount', 'button_text' => 'each_product_of_the_set_has_its_own_button_in_the_app'],
    'schema' => [
        'eyebrow'     => ['type' => 'text',    'label' => 'eyebrow', 'default' => ''],
        'title'       => ['type' => 'text',    'label' => 'title', 'default' => ''],
        'subtitle'    => ['type' => 'text',    'label' => 'subtitle', 'default' => ''],
        'product_ids' => ['type' => 'resource','label' => 'choose_products', 'default' => null,
                          'resource' => 'product', 'multiple' => true,
                          'hint' => 'pick_at_least_two_products_they_are_added_to_the_cart_together'],
        'discount'    => ['type' => 'number', 'label' => 'bundle_discount_percent', 'default' => 0, 'min' => 0, 'max' => 90,
                          'hint' => 'this_changes_only_the_price_written_here_the_basket_charges_each_product_at_its_own_price'],
        'button_text' => ['type' => 'text',    'label' => 'button_text', 'default' => ''],
    ],
];
