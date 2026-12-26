<?php

return [
    'order' => 120, 'category' => 'products', 'performance' => 'medium', 'accessibility' => ['needs_heading'],
    'app' => ['version' => 1, 'engine' => 1],
    'preview' => 'flash', 'label' => 'flash_deals', 'pages' => ['home'], 'hint' => 'gradient_strip_with_a_live_countdown_from_your_running_flash_deal',
    'schema' => [
        'title'     => ['type' => 'text',    'label' => 'title', 'default' => ''],
        'subtitle'  => ['type' => 'text',    'label' => 'subtitle', 'default' => ''],
        // Which deal to feature. Empty = whichever deal is running now, so the section
        // keeps working after a campaign ends without a theme edit.
        // Only one flash deal can be ACTIVE at a time (the dashboard deactivates the
        // rest), so picking a deal here is how a second section shows a different one.
        'deal_id'   => ['type' => 'resource', 'label' => 'choose_flash_deal', 'default' => null,
                        'resource' => 'flash_deal',
                        'hint' => 'only_one_deal_can_be_active_at_a_time_pick_a_deal_here_to_show_a_different_one'],
        'style'     => ['type' => 'select',  'label' => 'display_style', 'default' => 'strip',
                        'options' => ['strip', 'banner', 'grid']],
        'countdown' => ['type' => 'boolean', 'label' => 'show_countdown', 'default' => true],
        'products'  => ['type' => 'boolean', 'label' => 'show_the_deals_products', 'default' => true],
        'limit'     => ['type' => 'number', 'label' => 'max_products', 'default' => 10, 'min' => 1, 'max' => 24],
        'add_to_cart' => ['type' => 'boolean','label' => 'add_to_cart_button_on_each_card', 'default' => true],
    ],
];
