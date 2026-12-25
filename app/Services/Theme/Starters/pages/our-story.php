<?php

// Neutral words to be replaced by the shop's own story. The numbers are counted by the shop itself.
return [
    'title' => ['ar' => 'قصتنا', 'en' => 'Our story'],
    'sections' => [
        ['split_banner', ['height' => 460], [
            ['split', ['image' => ['picture' => 'wide-ivory'], 'eyebrow' => ['ar' => 'قصتنا', 'en' => 'Our story'], 'title' => ['ar' => 'جمال منتقى... عناية أرقى.', 'en' => 'Curated Beauty. Elevated Care.'], 'body' => ['ar' => 'اكتب هنا كيف بدأ متجرك وما الذي تختاره لزبائنك ولماذا.', 'en' => 'Write here how your shop began, what you choose for your customers and why.']]],
        ]],
        ['stats_bar', ['title' => ['ar' => 'المتجر اليوم', 'en' => 'The shop today'], 'columns' => 3, 'style' => 'boxed'], [
            ['stat', ['source' => 'products', 'label' => ['ar' => 'منتج', 'en' => 'Products']]],
            ['stat', ['source' => 'brands', 'label' => ['ar' => 'علامة تجارية', 'en' => 'Brands'], 'icon' => 'authentic']],
            ['stat', ['source' => 'categories', 'label' => ['ar' => 'قسم', 'en' => 'Categories'], 'icon' => 'gift']],
        ]],
        ['image_gallery', ['style' => 'grid', 'columns' => 3, 'caption' => 'none'], [
            ['picture', ['image' => ['picture' => 'tall-ivory']]],
            ['picture', ['image' => ['picture' => 'tall-sage']]],
            ['picture', ['image' => ['picture' => 'tall-rose']]],
        ]],
        ['brand_slider', ['title' => ['ar' => 'علامات نعمل معها', 'en' => 'Brands we carry'], 'style' => 'grid', 'limit' => 12]],
    ],
];
