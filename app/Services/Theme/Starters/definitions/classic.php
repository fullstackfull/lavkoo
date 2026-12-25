<?php

// The flat, dense page the storefront had before: the banners of the shop, then shelf after shelf.
return [
    'home' => [
        ['store_banner', ['banner_type' => 'Main Banner', 'layout' => 'carousel', 'height' => 380]],
        ['category_grid', ['title' => ['ar' => 'الأقسام', 'en' => 'Categories'], 'style' => 'circles', 'limit' => 8, 'columns' => 8]],
        ['flash_deal', ['style' => 'strip']],
        ['product_slider', ['title' => ['ar' => 'منتجات مميزة', 'en' => 'Featured products'], 'source' => 'featured', 'style' => 'grid', 'limit' => 10, 'columns' => 5]],
        ['featured_deal', ['style' => 'rail']],
        ['deal_of_the_day', ['style' => 'split']],
        ['product_slider', ['title' => ['ar' => 'الأكثر مبيعًا', 'en' => 'Best sellers'], 'source' => 'best_selling', 'style' => 'rail', 'limit' => 12]],
        ['store_banner', ['banner_type' => 'Footer Banner', 'layout' => 'grid', 'columns' => 2, 'height' => 220]],
        ['product_slider', ['title' => ['ar' => 'وصل حديثًا', 'en' => 'New arrivals'], 'source' => 'new_arrival', 'style' => 'rail', 'limit' => 12]],
        ['category_showcase', ['category_id' => ['category' => 'skin'], 'style' => 'grid', 'limit' => 5]],
        ['category_showcase', ['category_id' => ['category' => 'hair'], 'style' => 'grid', 'limit' => 5]],
        ['brand_slider', ['title' => ['ar' => 'العلامات التجارية', 'en' => 'Brands'], 'style' => 'grid', 'limit' => 12]],
        ['product_slider', ['title' => ['ar' => 'الأعلى تقييمًا', 'en' => 'Top rated'], 'source' => 'top_rated', 'style' => 'list', 'limit' => 6]],
        '@trust' => ['style' => 'boxed'],
    ],
    'header' => [],
    'pages' => [
        'offers' => ['product_slider' => ['style' => 'grid'], 'coupon_strip' => ['style' => 'strip'], 'featured_deal' => ['style' => 'rail']],
        'help' => ['faq' => ['style' => 'panel']],
    ],
];
