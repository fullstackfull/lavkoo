<?php

// Sections that several ready-made themes begin with, each in clothes of its own there, and that the library of the studio offers one by one.
return [
    'announcement' => [
        'title' => ['ar' => 'شريط إعلان', 'en' => 'Announcement'],
        'section' => ['announcement_bar', ['text' => ['ar' => 'عناية وجمال من علامات تعرفها، في مكان واحد', 'en' => 'Beauty and care from brands you know, in one place'], 'link' => ['to' => 'collection', 'of' => 'all_brands']]],
    ],
    'first_screen' => [
        'title' => ['ar' => 'واجهة بشريحتين', 'en' => 'First screen with two slides'],
        'section' => ['hero_banner', ['height' => 560, 'height_mobile' => 480, 'mirror' => 'in_left_to_right'], [
            ['slide', ['image' => ['picture' => 'wide-forest'], 'title' => ['ar' => 'جمال منتقى... عناية أرقى.', 'en' => 'Curated Beauty. Elevated Care.'], 'subtitle' => ['ar' => 'عناية ومكياج وعطور من علامات مختارة.', 'en' => 'Care, make-up and fragrance from selected brands.'], 'button_text' => ['ar' => 'تسوّق الآن', 'en' => 'Shop now'], 'link' => ['to' => 'collection', 'of' => 'all']]],
            ['slide', ['image' => ['picture' => 'wide-sage'], 'eyebrow' => ['ar' => 'العناية بالبشرة', 'en' => 'Skin care'], 'title' => ['ar' => 'روتين هادئ يبدأ من هنا', 'en' => 'A calm routine starts here'], 'button_text' => ['ar' => 'اكتشف العناية بالبشرة', 'en' => 'Discover skin care'], 'link' => ['to' => 'category', 'of' => 'skin']]],
        ]],
    ],
    'collections' => [
        'title' => ['ar' => 'مجموعات الجمال', 'en' => 'Beauty collections'],
        'section' => ['interest_tiles', ['eyebrow' => ['ar' => 'مجموعات الجمال', 'en' => 'Beauty collections'], 'title' => ['ar' => 'اختر ما يهمك اليوم', 'en' => 'Choose what matters today'], 'style' => 'tiles', 'columns' => 3], [
            ['interest', ['image' => ['picture' => 'tall-sage'], 'title' => ['ar' => 'عناية يومية', 'en' => 'Everyday care'], 'link' => ['to' => 'category', 'of' => 'skin']]],
            ['interest', ['image' => ['picture' => 'tall-rose'], 'title' => ['ar' => 'إطلالة المساء', 'en' => 'An evening look'], 'link' => ['to' => 'category', 'of' => 'makeup']]],
            ['interest', ['image' => ['picture' => 'tall-sand'], 'title' => ['ar' => 'عطور تبقى في الذاكرة', 'en' => 'Fragrance to remember'], 'link' => ['to' => 'category', 'of' => 'fragrance']]],
        ]],
    ],
    'story' => [
        'title' => ['ar' => 'لافتة قصصية', 'en' => 'Editorial banner'],
        'section' => ['split_banner', ['height' => 460], [
            ['split', ['image' => ['picture' => 'wide-ivory'], 'eyebrow' => ['ar' => 'من لافكو', 'en' => 'From LAVKOO'], 'title' => ['ar' => 'خذ وقتك مع ما تحب', 'en' => 'Take your time with what you love'], 'body' => ['ar' => 'نجمع لك العناية والمكياج والعطور في مكان واحد، لتختار بهدوء ما يناسبك.', 'en' => 'Care, make-up and fragrance in one place, so you can choose what suits you calmly.'], 'button_text' => ['ar' => 'اقرأ قصتنا', 'en' => 'Read our story'], 'link' => ['to' => 'page', 'of' => 'our-story']]],
        ]],
    ],
    'routine' => [
        'title' => ['ar' => 'خطوات العناية', 'en' => 'Steps of care'],
        'section' => ['routine', ['eyebrow' => ['ar' => 'دليل العناية', 'en' => 'Care guide'], 'title' => ['ar' => 'ثلاث خطوات كل مساء', 'en' => 'Three steps every evening'], 'style' => 'cards', 'columns' => 3], [
            ['step', ['title' => ['ar' => 'نظّف', 'en' => 'Cleanse'], 'body' => ['ar' => 'أزل المكياج وواقي الشمس بلطف.', 'en' => 'Take off make-up and sunscreen gently.']]],
            ['step', ['title' => ['ar' => 'اعتنِ', 'en' => 'Treat'], 'body' => ['ar' => 'اختر ما يناسب حاجة بشرتك.', 'en' => 'Choose what your skin needs.']]],
            ['step', ['title' => ['ar' => 'رطّب', 'en' => 'Moisturise'], 'body' => ['ar' => 'اختم بمرطب يناسب نوع بشرتك.', 'en' => 'Finish with a moisturiser that suits your skin type.']]],
        ]],
    ],
    'picks' => [
        'title' => ['ar' => 'تبويبات المنتجات', 'en' => 'Product tabs'],
        'section' => ['product_tabs', ['title' => ['ar' => 'اختيارات المتجر', 'en' => 'Picked for you'], 'style' => 'rail'], [
            ['tab', ['label' => ['ar' => 'وصل حديثًا', 'en' => 'New in'], 'source' => 'new_arrival']],
            ['tab', ['label' => ['ar' => 'الأكثر مبيعًا', 'en' => 'Best sellers'], 'source' => 'best_selling']],
            ['tab', ['label' => ['ar' => 'مختارات', 'en' => 'Featured'], 'source' => 'featured']],
        ]],
    ],
    'trust' => [
        'title' => ['ar' => 'مزايا التسوق', 'en' => 'Shopping with us'],
        'section' => ['usp_strip', ['columns' => 4, 'style' => 'boxed'], [
            ['usp', ['icon' => 'shipping', 'title' => ['ar' => 'توصيل إلى عنوانك', 'en' => 'Delivered to you'], 'subtitle' => ['ar' => 'ترى الخيارات والتكلفة قبل الدفع', 'en' => 'See the options and cost before you pay']]],
            ['usp', ['icon' => 'secure', 'title' => ['ar' => 'دفع آمن', 'en' => 'Secure payment'], 'subtitle' => ['ar' => 'تختار طريقة الدفع عند إتمام الطلب', 'en' => 'Choose how to pay at checkout']]],
            ['usp', ['icon' => 'returns', 'title' => ['ar' => 'إرجاع واضح', 'en' => 'Clear returns'], 'subtitle' => ['ar' => 'الشروط مكتوبة في سياسة الإرجاع', 'en' => 'The conditions are in the refund policy']]],
            ['usp', ['icon' => 'support', 'title' => ['ar' => 'نحن هنا للمساعدة', 'en' => 'Here to help'], 'subtitle' => ['ar' => 'راسلنا متى احتجت إلينا', 'en' => 'Write to us whenever you need us']]],
        ]],
    ],
    'newsletter' => [
        'title' => ['ar' => 'النشرة البريدية', 'en' => 'Newsletter'],
        'section' => ['newsletter', ['title' => ['ar' => 'جديدنا في بريدك', 'en' => 'What is new, in your inbox'], 'subtitle' => ['ar' => 'اشترك ليصلك جديد المتجر وعروضه.', 'en' => 'Subscribe for new arrivals and offers.'], 'style' => 'panel']],
    ],
];
