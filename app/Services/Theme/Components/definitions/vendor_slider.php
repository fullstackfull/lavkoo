<?php

// --- multi-vendor -----------------------------------------------------------------
// A marketplace's sellers are as much a browse entry as its categories: one section
// lists the shops, the other features a single shop with its products.
return [
    'order' => 260, 'category' => 'vendors', 'performance' => 'light', 'accessibility' => ['needs_heading'],
    'app' => ['version' => 1, 'engine' => 1],
    'preview' => 'vendors', 'label' => 'our_vendors', 'pages' => ['home'],
    'hint' => 'the_shops_selling_on_your_marketplace_with_their_rating_and_product_count',
    'schema' => [
        'eyebrow'   => ['type' => 'text',   'label' => 'eyebrow', 'default' => ''],
        'title'     => ['type' => 'text',   'label' => 'title', 'default' => ''],
        'shop_ids'  => ['type' => 'resource', 'label' => 'choose_vendors', 'default' => null,
                        'resource' => 'shop', 'multiple' => true,
                        'hint' => 'leave_empty_to_show_the_highest_rated_shops_automatically'],
        'style'     => ['type' => 'select', 'label' => 'display_style', 'default' => 'cards',
                        // storefront: the shop's own cover, its logo, an official
                        // badge where the platform owns the store, its rating and
                        // range, and a way in. logos: a bare discovery strip.
                        'options' => ['cards', 'storefront', 'rail', 'compact', 'logos']],
        'limit'     => ['type' => 'number', 'label' => 'max_items', 'default' => 8, 'min' => 1, 'max' => 24, 'depends_on' => ['shop_ids' => ['']]],
        'columns'   => ['type' => 'number', 'label' => 'columns', 'default' => 4, 'min' => 1, 'max' => 8, 'responsive' => true, 'depends_on' => ['style' => ['cards', 'compact']]],
        'stats'     => ['type' => 'boolean','label' => 'show_rating_and_product_count', 'default' => true, 'depends_on' => ['style' => ['cards', 'storefront', 'rail', 'compact']]],
        'view_all'  => ['type' => 'boolean','label' => 'view_all_button', 'default' => true],
    ],
];
