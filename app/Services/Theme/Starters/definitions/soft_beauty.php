<?php

// Round shapes and guidance: what to do first, then what to choose.
return [
    'home' => [
        ['hero_banner', ['hero_style' => 'split', 'height' => 540, 'height_mobile' => 480], [
            ['slide', ['image' => ['picture' => 'wide-rose'], 'eyebrow' => ['ar' => 'لطيفة كل يوم', 'en' => 'Gentle every day'], 'title' => ['ar' => 'لحظة لك وحدك', 'en' => 'A moment of your own'], 'subtitle' => ['ar' => 'عناية ناعمة ومكياج بألوان هادئة.', 'en' => 'Soft care and make-up in quiet colours.'], 'button_text' => ['ar' => 'اكتشف المكياج', 'en' => 'Discover make-up'], 'link' => ['to' => 'category', 'of' => 'makeup']]],
            ['slide', ['image' => ['picture' => 'wide-sage'], 'title' => ['ar' => 'بشرة مرتاحة', 'en' => 'Skin at ease'], 'button_text' => ['ar' => 'العناية بالبشرة', 'en' => 'Skin care'], 'link' => ['to' => 'category', 'of' => 'skin']]],
        ]],
        ['category_grid', ['style' => 'circles', 'limit' => 8, 'columns' => 8, 'alignment' => 'center']],
        '@routine' => ['section_motion' => 'zoom'],
        ['category_showcase', ['category_id' => ['category' => 'skin'], 'style' => 'rail', 'banner' => false]],
        '@collections' => ['style' => 'circles'],
        '@picks' => [],
        ['content_columns', ['style' => 'card', 'columns' => 2, 'vertical' => 'middle'], [
            ['column', ['image' => ['picture' => 'square-makeup'], 'title' => ['ar' => 'مكياج على راحتك', 'en' => 'Make-up at your own pace'], 'body' => ['ar' => 'ابدأ بلون واحد تحبه، ثم أضف ما يكمله.', 'en' => 'Begin with one colour you love, then add what completes it.'], 'button_text' => ['ar' => 'تسوّق المكياج', 'en' => 'Shop make-up'], 'link' => ['to' => 'category', 'of' => 'makeup']]],
            ['column', ['image' => ['picture' => 'square-hair'], 'title' => ['ar' => 'شعر تعتني به', 'en' => 'Hair you look after'], 'body' => ['ar' => 'غسول وبلسم وزيوت تناسب نوع شعرك.', 'en' => 'Shampoo, conditioner and oils for your hair type.'], 'button_text' => ['ar' => 'العناية بالشعر', 'en' => 'Hair care'], 'link' => ['to' => 'category', 'of' => 'hair']]],
        ]],
        ['testimonials', ['title' => ['ar' => 'من تقييمات المتسوقين', 'en' => 'From our customers’ reviews'], 'style' => 'cards']],
        ['brand_slider', ['style' => 'story', 'limit' => 10]],
        '@trust' => ['style' => 'plain'],
        '@newsletter' => ['style' => 'panel'],
    ],
    'header' => ['@announcement' => []],
    'pages' => [
        'skin-care-guide' => ['routine' => ['show_numbers' => true, 'section_motion' => 'fade']],
        'gifts' => ['interest_tiles' => ['style' => 'circles']],
        'offers' => ['coupon_strip' => ['style' => 'cards']],
        'our-story' => [],
        'help' => ['faq' => ['style' => 'cards']],
    ],
];
