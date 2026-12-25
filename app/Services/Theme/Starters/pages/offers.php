<?php

// Everything here appears by itself while the shop runs it, and is not drawn while it does not.
return [
    'title' => ['ar' => 'العروض', 'en' => 'Offers'],
    'sections' => [
        ['section_heading', ['eyebrow' => ['ar' => 'العروض', 'en' => 'Offers'], 'title' => ['ar' => 'عروض سارية الآن', 'en' => 'Offers running now'], 'subtitle' => ['ar' => 'تظهر هنا عروض المتجر أثناء سريانها، بأسعارها وشروطها.', 'en' => 'The offers of the shop appear here while they run, with their prices and terms.'], 'padding_bottom' => 8]],
        ['flash_deal', ['style' => 'banner']],
        ['deal_of_the_day', ['style' => 'split']],
        ['coupon_strip', ['style' => 'tickets']],
        ['featured_deal', ['style' => 'grid']],
        ['clearance_sale', ['title' => ['ar' => 'التصفيات', 'en' => 'Clearance'], 'style' => 'grid']],
        ['product_slider', ['title' => ['ar' => 'الأكثر مبيعًا', 'en' => 'Best sellers'], 'source' => 'best_selling', 'style' => 'rail']],
    ],
];
