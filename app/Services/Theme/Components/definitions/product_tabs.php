<?php

// --- new: sections that draw on what the shop already knows ------------------------
// One row, several sources, one line of tabs. A home page that wants "new", "best
// selling" and "top rated" needed three sections and three screens of height; this is
// the same products in one, and the merchant names the tabs.
return [
    'order' => 300, 'category' => 'products', 'performance' => 'heavy', 'accessibility' => ['keep_it_short'],
    'app' => ['version' => 1, 'engine' => 1],
    'preview' => 'rail', 'label' => 'product_tabs', 'pages' => ['home'],
    'blocks' => ['tab'],
    'hint' => 'one_row_of_products_with_tabs_across_the_top_each_tab_its_own_source',
    'schema' => [
        'eyebrow'     => ['type' => 'text',   'label' => 'eyebrow', 'default' => ''],
        'title'       => ['type' => 'text',   'label' => 'title', 'default' => ''],
        'style'       => ['type' => 'select', 'label' => 'display_style', 'default' => 'rail',
                          'options' => ['rail', 'grid']],
        'limit'       => ['type' => 'number', 'label' => 'max_products_per_tab', 'default' => 8, 'min' => 1, 'max' => 24],
        'columns'     => ['type' => 'number', 'label' => 'columns', 'default' => 5, 'min' => 1, 'max' => 8, 'responsive' => true, 'depends_on' => ['style' => ['grid']]],
        'add_to_cart' => ['type' => 'boolean','label' => 'add_to_cart_button_on_each_card', 'default' => true],
    ],
];
