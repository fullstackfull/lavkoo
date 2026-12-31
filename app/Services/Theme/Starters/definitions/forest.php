<?php

// Large scenes, full width, one after another.
return [
    'home' => [
        ['hero_banner', ['hero_style' => 'immersive', 'height' => 720, 'height_mobile' => 500, 'width' => 'full', 'padding_top' => 0], [
            ['slide', ['image' => ['picture' => 'wide-forest'], 'image_mobile' => ['photo' => 'fragrance', 'cut' => 'phone'], 'eyebrow' => ['ar' => 'لافكو فورست', 'en' => 'LAVKOO Forest'], 'title' => ['ar' => 'عمق الطبيعة في عنايتك', 'en' => 'The depth of nature in your care'], 'button_text' => ['ar' => 'ادخل عالمنا', 'en' => 'Step inside'], 'link' => ['to' => 'collection', 'of' => 'all'], 'align' => 'center', 'overlay' => 50]],
        ]],
        ['product_slider', ['title' => ['ar' => 'الأكثر مبيعًا', 'en' => 'Best sellers'], 'source' => 'best_selling', 'style' => 'carousel', 'limit' => 10]],
        ['banner_strip', ['overlay' => 64, 'image' => ['picture' => 'wide-sand'], 'eyebrow' => ['ar' => 'العطور', 'en' => 'Fragrance'], 'title' => ['ar' => 'أثر يبقى بعدك', 'en' => 'A trace that stays'], 'link' => ['to' => 'category', 'of' => 'fragrance'], 'button_text' => ['ar' => 'اكتشف العطور', 'en' => 'Discover fragrance'], 'width' => 'full', 'height' => 460]],
        ['category_showcase', ['category_id' => ['category' => 'fragrance'], 'style' => 'rail', 'banner' => false]],
        ['category_grid', ['title' => ['ar' => 'الأقسام', 'en' => 'Categories'], 'style' => 'circles', 'limit' => 8, 'columns' => 8]],
        '@collections' => ['height' => 380, 'columns' => 3, 'section_motion' => 'wipe'],
        ['featured_deal', ['style' => 'rail']],
        ['category_showcase', ['category_id' => ['category' => 'skin'], 'style' => 'grid', 'limit' => 8, 'columns' => 4]],
        ['brand_slider', ['title' => ['ar' => 'علاماتنا', 'en' => 'Our brands'], 'style' => 'story', 'limit' => 10]],
        '@trust' => ['style' => 'dark'],
        '@newsletter' => ['style' => 'split'],
    ],
    'header' => ['@announcement' => []],
    'pages' => [
        'offers' => ['flash_deal' => ['style' => 'strip'], 'deal_of_the_day' => ['style' => 'banner'], 'product_slider' => ['style' => 'carousel']],
        'gifts' => ['interest_tiles' => ['height' => 380], 'split_banner' => ['width' => 'full', 'height' => 560]],
        'our-story' => ['stats_bar' => ['style' => 'dark']],
        'help' => [],
    ],
];
