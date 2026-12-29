<?php

// For the days a shop celebrates. It names no occasion, no date and no offer: those are the shop's to fill in, and what it runs appears by itself.
return [
    'home' => [
        ['hero_banner', ['hero_style' => 'immersive', 'height' => 600, 'height_mobile' => 520], [
            ['slide', ['image' => ['picture' => 'wide-sand'], 'eyebrow' => ['ar' => 'لأيامكم الجميلة', 'en' => 'For your beautiful days'], 'title' => ['ar' => 'فرحة تستحق أن تُهدى', 'en' => 'A joy worth giving'], 'button_text' => ['ar' => 'اختر هدية', 'en' => 'Choose a gift'], 'link' => ['to' => 'page', 'of' => 'gifts'], 'align' => 'center', 'overlay' => 60]],
        ]],
        ['flash_deal', ['style' => 'banner', 'countdown' => true]],
        ['banner_mosaic', ['height' => 260], [
            ['mosaic_tile', ['image' => ['picture' => 'tall-forest'], 'span' => 'large', 'title' => ['ar' => 'هدايا العطور', 'en' => 'Fragrance gifts'], 'link' => ['to' => 'category', 'of' => 'fragrance']]],
            ['mosaic_tile', ['image' => ['picture' => 'tall-rose'], 'span' => 'square', 'title' => ['ar' => 'إطلالة المناسبة', 'en' => 'The look of the day'], 'link' => ['to' => 'category', 'of' => 'makeup']]],
            ['mosaic_tile', ['image' => ['picture' => 'tall-sage'], 'span' => 'square', 'title' => ['ar' => 'استعداد هادئ', 'en' => 'A calm beginning'], 'link' => ['to' => 'category', 'of' => 'skin']]],
            ['mosaic_tile', ['image' => ['picture' => 'wide-ivory'], 'span' => 'wide', 'title' => ['ar' => 'كل الهدايا', 'en' => 'All gifts'], 'link' => ['to' => 'page', 'of' => 'gifts']]],
        ]],
        ['deal_of_the_day', ['style' => 'card']],
        ['product_slider', ['title' => ['ar' => 'الأكثر مبيعًا', 'en' => 'Best sellers'], 'source' => 'best_selling', 'style' => 'grid', 'limit' => 10, 'columns' => 5]],
        ['coupon_strip', ['title' => ['ar' => 'قسائم سارية', 'en' => 'Coupons running now'], 'style' => 'tickets']],
        ['clearance_sale', ['title' => ['ar' => 'التصفيات', 'en' => 'Clearance'], 'style' => 'rail']],
        ['category_grid', ['style' => 'cards', 'limit' => 6, 'columns' => 3]],
        ['category_showcase', ['category_id' => ['category' => 'fragrance'], 'style' => 'rail']],
        ['brand_slider', ['style' => 'marquee']],
        '@trust' => ['columns' => 2],
        '@newsletter' => ['style' => 'panel'],
    ],
    'header' => ['@announcement' => ['text' => ['ar' => 'اختر هديتك من صفحة الهدايا', 'en' => 'Find a present on the gifts page'], 'link' => ['to' => 'page', 'of' => 'gifts']]],
    'pages' => [
        'gifts' => ['interest_tiles' => ['style' => 'rail'], 'split_banner' => ['section_scheme' => 'brand']],
        'offers' => ['deal_of_the_day' => ['style' => 'card'], 'clearance_sale' => ['style' => 'rail']],
        'our-story' => [],
        'help' => [],
    ],
];
