<?php

use App\Services\Theme\Components\SharedFields;

// The facts the catalogue holds about a few products, side by side. It keeps no list for a customer: which products stand here is chosen in the editor.
return [
    'order' => 312, 'category' => 'products', 'performance' => 'light', 'accessibility' => ['needs_heading'],
    'app' => 'the_app_does_not_know_this_component_yet',
    'preview' => 'compare', 'label' => 'compare_products', 'pages' => ['home'], 'hint' => 'two_to_four_products_you_choose_with_their_facts_side_by_side',
    'needs' => ['products' => 'product_ids'],
    'schema' => [
        ...SharedFields::HEADING,
        'product_ids' => ['type' => 'resource', 'label' => 'choose_products', 'default' => null, 'resource' => 'product', 'multiple' => true, 'hint' => 'the_first_four_are_shown'],
        'show_brand' => ['type' => 'boolean', 'label' => 'show_the_brand', 'default' => true],
        'show_category' => ['type' => 'boolean', 'label' => 'show_the_category', 'default' => true],
        'show_rating' => ['type' => 'boolean', 'label' => 'show_the_rating', 'default' => true],
        'show_stock' => ['type' => 'boolean', 'label' => 'show_whether_it_is_available', 'default' => true],
        'add_to_cart' => ['type' => 'boolean', 'label' => 'add_to_cart_button_on_each_card', 'default' => true],
    ],
];
