<?php

// The order of care, in general words: no product is promised to do anything, and each step takes a product of the shop's when somebody chooses one.
return [
    'title' => ['ar' => 'دليل العناية بالبشرة', 'en' => 'Skin care guide'],
    'sections' => [
        ['banner_strip', ['overlay' => 58, 'image' => ['picture' => 'wide-sage'], 'eyebrow' => ['ar' => 'دليل العناية', 'en' => 'Care guide'], 'title' => ['ar' => 'عناية بسيطة، خطوة بعد خطوة', 'en' => 'Simple care, one step at a time'], 'height' => 380, 'parallax' => false]],
        ['routine', ['title' => ['ar' => 'روتين الصباح', 'en' => 'Morning routine'], 'style' => 'cards', 'columns' => 4], [
            ['step', ['title' => ['ar' => 'التنظيف', 'en' => 'Cleanse'], 'body' => ['ar' => 'ابدأ بغسول يناسب نوع بشرتك.', 'en' => 'Start with a cleanser that suits your skin type.']]],
            ['step', ['title' => ['ar' => 'التونر', 'en' => 'Tone'], 'body' => ['ar' => 'مرّره بلطف على بشرة نظيفة.', 'en' => 'Pass it gently over clean skin.']]],
            ['step', ['title' => ['ar' => 'الترطيب', 'en' => 'Moisturise'], 'body' => ['ar' => 'وزّع المرطب على الوجه والعنق.', 'en' => 'Spread your moisturiser over face and neck.']]],
            ['step', ['title' => ['ar' => 'واقي الشمس', 'en' => 'Sunscreen'], 'body' => ['ar' => 'اجعله آخر خطوة قبل الخروج.', 'en' => 'Make it the last step before you go out.']]],
        ]],
        ['category_showcase', ['category_id' => ['category' => 'skin'], 'style' => 'rail']],
        ['content_columns', ['title' => ['ar' => 'قبل أن تختار', 'en' => 'Before you choose'], 'style' => 'card', 'columns' => 3], [
            ['column', ['title' => ['ar' => 'اعرف نوع بشرتك', 'en' => 'Know your skin type'], 'body' => ['ar' => 'دهنية أو جافة أو مختلطة أو حساسة: نوع البشرة هو أول ما يحدد اختيارك.', 'en' => 'Oily, dry, combination or sensitive: your skin type is the first thing that guides a choice.']]],
            ['column', ['title' => ['ar' => 'جرّب على مساحة صغيرة', 'en' => 'Try a small area first'], 'body' => ['ar' => 'اختبر المنتج الجديد على جزء صغير من البشرة قبل استخدامه على الوجه.', 'en' => 'Test a new product on a small patch before using it on your face.']]],
            ['column', ['title' => ['ar' => 'اقرأ المكونات', 'en' => 'Read the ingredients'], 'body' => ['ar' => 'تجد مكونات كل منتج وطريقة استخدامه في صفحته متى وفرها البائع.', 'en' => 'Each product page lists its ingredients and directions where the seller provides them.']]],
        ]],
        ['recently_viewed', ['title' => ['ar' => 'شاهدتها مؤخرًا', 'en' => 'Recently viewed']]],
    ],
];
