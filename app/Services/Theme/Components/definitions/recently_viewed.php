<?php

// The products this visitor looked at, from their own events and nobody else's.
return [
    'order' => 330, 'category' => 'products', 'performance' => 'light', 'accessibility' => ['needs_heading'],
    'app' => 'backed_by_the_web_visitor_cookie_no_app_equivalent',
    'preview' => 'rail', 'label' => 'Recently_Viewed', 'pages' => ['home'],
    'hint' => 'the_products_this_visitor_looked_at_shown_back_to_them',
    'schema' => [
        'eyebrow'     => ['type' => 'text',   'label' => 'eyebrow', 'default' => ''],
        'title'       => ['type' => 'text',   'label' => 'title', 'default' => ''],
        'limit'       => ['type' => 'number', 'label' => 'max_products', 'default' => 8, 'min' => 1, 'max' => 24],
        'columns'     => ['type' => 'number', 'label' => 'columns', 'default' => 5, 'min' => 1, 'max' => 8, 'responsive' => true, 'depends_on' => ['style' => ['grid']]],
        'style'       => ['type' => 'select', 'label' => 'display_style', 'default' => 'rail',
                          'options' => ['rail', 'grid']],
        'add_to_cart' => ['type' => 'boolean','label' => 'add_to_cart_button_on_each_card', 'default' => true],
    ],
];
