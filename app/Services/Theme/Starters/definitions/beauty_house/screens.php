<?php

// What stands around the pages the shop already has. Each keeps its own work in the locked row `page_core`; paying is left with nothing that leads away from it.
$band = static fn (string $photo, array $title, array $words): array => ['banner_strip', [
    'image' => ['photo' => $photo], 'mirror' => 'in_left_to_right', 'title' => $title, 'subtitle' => $words, 'height' => 260, 'height_mobile' => 260, 'overlay' => 0, 'place' => 'start', 'parallax' => false,
]];
$seen = ['recently_viewed', ['title' => ['ar' => 'شاهدتها مؤخرًا', 'en' => 'Recently viewed']]];
$best = ['product_slider', ['title' => ['ar' => 'الأكثر مبيعًا', 'en' => 'Best sellers'], 'source' => 'best_selling', 'style' => 'rail', 'limit' => 10]];

return [
    'shop-products' => [$band('glasswall', ['ar' => 'كل المنتجات', 'en' => 'All products'], ['ar' => 'استخدم التصفية لتصل إلى ما يناسبك أسرع.', 'en' => 'Use the filters to reach what suits you sooner.']), ['page_core', ['page_heading' => 'plain', 'columns' => 4]], $seen],
    'shop-category' => [['page_core', ['columns' => 4]], ['brand_slider', ['title' => ['ar' => 'تسوّق حسب العلامة', 'en' => 'Shop by brand'], 'style' => 'marquee']], $seen],
    'shop-categories' => [$band('silk_sage', ['ar' => 'الأقسام', 'en' => 'Departments'], ['ar' => 'كل ما في المتجر، مرتّبًا.', 'en' => 'Everything in the shop, in order.']), ['page_core', ['page_heading' => 'plain']], $best],
    'shop-brands' => [$band('premium', ['ar' => 'العلامات', 'en' => 'Brands'], ['ar' => 'علامات اخترناها لجودتها.', 'en' => 'Brands chosen for their quality.']), ['page_core', ['page_heading' => 'plain']]],
    'shop-brand' => [['page_core', ['columns' => 4]], ['brand_slider', ['title' => ['ar' => 'علامات أخرى', 'en' => 'More brands'], 'style' => 'marquee']]],
    'shop-offers' => [$band('silk_rose', ['ar' => 'العروض', 'en' => 'Offers'], ['ar' => 'كل عرض هنا ساري الآن بشروطه المكتوبة.', 'en' => 'Every offer here is running now, with its written terms.']), ['page_core', ['page_heading' => 'plain', 'columns' => 4]], ['coupon_strip', ['style' => 'tickets']]],
    'shop-search' => [['page_core', ['columns' => 4]], ['trending_searches', ['title' => ['ar' => 'يبحث عنه المتسوقون', 'en' => 'What people look for'], 'style' => 'chips']], $best],
    'shop-product' => [['page_core', []], '@trust' => ['style' => 'plain'], $seen],
    'shop-vendors' => [$band('silk', ['ar' => 'المتاجر', 'en' => 'Shops'], ['ar' => 'بائعون يعرضون منتجاتهم لدينا.', 'en' => 'Sellers who offer their products here.']), ['page_core', ['page_heading' => 'plain']]],
    'shop-vendor' => [['page_core', ['columns' => 4]], $seen],
    'shop-cart' => [['page_core', []], '@trust' => ['style' => 'plain'], $best],
    'shop-checkout' => [['page_core', []], '@trust' => ['style' => 'plain']],
    'shop-account' => [['page_core', []], $seen],
    'shop-wishlist' => [['page_core', []], $best],
    'shop-orders' => [['page_core', []], ['faq', ['title' => ['ar' => 'أسئلة عن الطلبات', 'en' => 'Questions about orders'], 'style' => 'panel'], [
        ['qa', ['question' => ['ar' => 'أين أتابع طلبي؟', 'en' => 'Where do I follow my order?'], 'answer' => ['ar' => 'افتح الطلب من هذه الصفحة لترى حالته وكل ما سُجّل عليه.', 'en' => 'Open the order from this page to see where it stands and everything recorded on it.']]],
        ['qa', ['question' => ['ar' => 'كيف أطلب إرجاع منتج؟', 'en' => 'How do I ask to return a product?'], 'answer' => ['ar' => 'من تفاصيل الطلب متى كان المنتج قابلًا للإرجاع بحسب سياسة الاسترجاع.', 'en' => 'From the details of the order, when the refund policy allows that product to be returned.']]],
    ]]],
    'shop-wallet' => [['page_core', []]],
    'shop-loyalty' => [['page_core', []], $best],
    'shop-contact' => [$band('silk_sage', ['ar' => 'نحن هنا', 'en' => 'We are here'], ['ar' => 'اكتب لنا وسنرد عليك.', 'en' => 'Write to us and we will answer.']), ['page_core', []]],
    'shop-content' => [['page_core', []]],
];
