<?php

return [
    'home' => [
        '@first_screen' => [],
        ['category_grid', ['title' => ['ar' => 'تسوّق حسب القسم', 'en' => 'Shop by category'], 'style' => 'tiles', 'limit' => 8, 'columns' => 4]],
        ['product_slider', ['eyebrow' => ['ar' => 'يختارها زبائننا', 'en' => 'Chosen by our customers'], 'title' => ['ar' => 'الأكثر مبيعًا', 'en' => 'Best sellers'], 'source' => 'best_selling', 'style' => 'rail', 'limit' => 10]],
        ['brand_slider', ['title' => ['ar' => 'علامات مختارة', 'en' => 'Featured brands'], 'style' => 'grid', 'limit' => 12]],
        ['flash_deal', ['style' => 'banner']],
        ['product_slider', ['title' => ['ar' => 'وصل حديثًا', 'en' => 'New arrivals'], 'source' => 'new_arrival', 'style' => 'grid', 'limit' => 8, 'columns' => 4]],
        '@collections' => ['section_motion' => 'rise'],
        ['category_showcase', ['category_id' => ['category' => 'skin'], 'style' => 'rail']],
        ['category_showcase', ['category_id' => ['category' => 'hair'], 'style' => 'rail', 'banner' => false]],
        '@story' => [],
        ['category_showcase', ['category_id' => ['category' => 'makeup'], 'style' => 'rail']],
        ['category_showcase', ['category_id' => ['category' => 'fragrance'], 'style' => 'rail', 'banner' => false]],
        ['category_showcase', ['category_id' => ['category' => 'body'], 'style' => 'grid', 'limit' => 4, 'columns' => 4, 'banner' => false]],
        ['coupon_strip', ['title' => ['ar' => 'قسائم سارية', 'en' => 'Coupons running now'], 'style' => 'tickets']],
        '@trust' => ['section_glass' => 'glass'],
        '@newsletter' => [],
    ],
    'header' => ['@announcement' => []],
    'pages' => [
        'offers' => [],
        'skin-care-guide' => ['banner_strip' => ['section_glass' => 'glass']],
        'gifts' => [],
        'our-story' => [],
        'help' => [],
    ],
];
