<?php

// --- Offers & Deals: windows onto the Promotion screens the merchant already uses ---
return [
    'order' => 140, 'category' => 'products', 'performance' => 'light', 'accessibility' => [],
    'app' => ['version' => 1, 'engine' => 1],
    'preview' => 'split', 'label' => 'deal_of_the_day', 'pages' => ['home'],
    'hint' => 'the_single_product_you_set_as_todays_deal_with_a_countdown_to_midnight',
    'without' => ['motion_stagger'],
    'schema' => [
        'eyebrow'     => ['type' => 'text',   'label' => 'eyebrow', 'default' => ''],
        'title'       => ['type' => 'text',   'label' => 'title_leave_empty_for_the_deal_title', 'default' => ''],
        'style'       => ['type' => 'select', 'label' => 'display_style', 'default' => 'split',
                          'options' => ['split', 'banner', 'card']],
        'countdown'   => ['type' => 'boolean','label' => 'show_countdown', 'default' => true],
        'add_to_cart' => ['type' => 'boolean','label' => 'add_to_cart_button_on_each_card', 'default' => true],
    ],
];
