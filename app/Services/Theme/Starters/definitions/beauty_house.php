<?php

// A whole beauty shop. It wears LAVKOO Signature Glass and brings its own home page, pages and arrangement of the pages the shop has. No offer, price, review or
// date is written here: what the shop runs appears by itself, and what it does not run is not drawn.
return [
    'look' => 'signature_glass',
    'label' => 'lavkoo_beauty_house',
    'hint' => 'a_whole_beauty_shop_with_its_home_its_departments_and_every_page_arranged',
    'home' => [
        ['hero_banner', ['hero_style' => 'glass', 'height' => 600, 'height_mobile' => 560, 'interval' => 7000, 'mirror' => 'in_left_to_right'], [
            ['slide', ['image' => ['photo' => 'skincare'], 'overlay' => 0, 'eyebrow' => ['ar' => 'العناية بالبشرة', 'en' => 'Skin care'], 'title' => ['ar' => 'جمال منتقى... عناية أرقى.', 'en' => 'Curated Beauty. Elevated Care.'], 'subtitle' => ['ar' => 'مستحضرات عناية ومكياج وعطور اخترناها لك من علامات تعرفها.', 'en' => 'Care, make-up and fragrance, chosen from brands you know.'], 'button_text' => ['ar' => 'اكتشف العناية بالبشرة', 'en' => 'Discover skin care'], 'link' => ['to' => 'department', 'of' => 'skin', 'page' => 'skin-care']]],
            ['slide', ['image' => ['photo' => 'fragrance'], 'overlay' => 15, 'eyebrow' => ['ar' => 'العطور', 'en' => 'Fragrance'], 'title' => ['ar' => 'عطر يشبهك', 'en' => 'A scent like you'], 'subtitle' => ['ar' => 'من النفحات الهادئة إلى الشرقية الدافئة.', 'en' => 'From quiet notes to warm oriental ones.'], 'button_text' => ['ar' => 'اختر عطرك', 'en' => 'Find your scent'], 'link' => ['to' => 'department', 'of' => 'fragrance', 'page' => 'perfumes']]],
            ['slide', ['image' => ['photo' => 'makeup'], 'overlay' => 0, 'eyebrow' => ['ar' => 'المكياج', 'en' => 'Make-up'], 'title' => ['ar' => 'لون لكل مزاج', 'en' => 'A colour for every mood'], 'subtitle' => ['ar' => 'أحمر شفاه وبودرة وفرش لإطلالة الصباح والمساء.', 'en' => 'Lipstick, powder and brushes for morning and evening.'], 'button_text' => ['ar' => 'تسوّق المكياج', 'en' => 'Shop make-up'], 'link' => ['to' => 'department', 'of' => 'makeup', 'page' => 'make-up']]],
        ]],
        ['category_grid', ['eyebrow' => ['ar' => 'أقسام المتجر', 'en' => 'Our departments'], 'title' => ['ar' => 'تسوّق حسب القسم', 'en' => 'Shop by department'], 'style' => 'rail', 'limit' => 12, 'columns' => 8]],
        ['flash_deal', ['style' => 'banner']],
        ['brand_slider', ['title' => ['ar' => 'علامات مختارة', 'en' => 'Selected brands'], 'style' => 'marquee', 'limit' => 16]],
        ['promotional_banner', ['style' => 'tiles', 'columns' => 3, 'ratio' => 'square', 'gap' => 20], [
            ['banner', ['image' => ['photo' => 'sun', 'cut' => 'square'], 'title' => ['ar' => 'وصل حديثًا', 'en' => 'Just arrived'], 'subtitle' => ['ar' => 'أحدث ما انضم إلى المتجر', 'en' => 'The newest things in the shop'], 'button_text' => ['ar' => 'شاهد الجديد', 'en' => 'See what is new'], 'link' => ['to' => 'collection', 'of' => 'latest']]],
            ['banner', ['image' => ['photo' => 'gifts', 'cut' => 'square'], 'title' => ['ar' => 'هدايا بلمسة خاصة', 'en' => 'Gifts with a personal touch'], 'subtitle' => ['ar' => 'أفكار لكل من تحب', 'en' => 'Ideas for everyone you love'], 'button_text' => ['ar' => 'دليل الهدايا', 'en' => 'Gift guide'], 'link' => ['to' => 'page', 'of' => 'gifts']]],
            ['banner', ['image' => ['photo' => 'premium', 'cut' => 'square'], 'title' => ['ar' => 'العروض السارية', 'en' => 'Offers running now'], 'subtitle' => ['ar' => 'كل العروض في صفحة واحدة', 'en' => 'Every offer on one page'], 'button_text' => ['ar' => 'اطّلع عليها', 'en' => 'Take a look'], 'link' => ['to' => 'page', 'of' => 'offers']]],
        ]],
        ['product_slider', ['title' => ['ar' => 'الأكثر مبيعًا', 'en' => 'Best sellers'], 'source' => 'best_selling', 'style' => 'rail', 'limit' => 10, 'columns' => 5]],
        ['editorial_collection', ['image' => ['photo' => 'routine', 'cut' => 'phone'], 'eyebrow' => ['ar' => 'العناية بالبشرة', 'en' => 'Skin care'], 'title' => ['ar' => 'بشرة مرتاحة كل يوم', 'en' => 'Skin at ease, every day'], 'subtitle' => ['ar' => 'منظفات وسيرومات ومرطبات تختار منها ما يناسب بشرتك.', 'en' => 'Cleansers, serums and moisturisers to suit your skin.'], 'button_text' => ['ar' => 'كل منتجات البشرة', 'en' => 'All skin care'], 'link' => ['to' => 'department', 'of' => 'skin', 'page' => 'skin-care'], 'source' => 'category', 'source_id' => ['category' => 'skin'], 'layout' => 'side', 'limit' => 4, 'columns' => 2]],
        ['routine', ['eyebrow' => ['ar' => 'دليل العناية', 'en' => 'Care guide'], 'title' => ['ar' => 'روتين بسيط في أربع خطوات', 'en' => 'A simple routine in four steps'], 'style' => 'cards', 'columns' => 4, 'columns_mobile' => 2], [
            ['step', ['image' => ['photo' => 'personal', 'cut' => 'square'], 'title' => ['ar' => 'نظّف', 'en' => 'Cleanse'], 'body' => ['ar' => 'غسول لطيف صباحًا ومساءً.', 'en' => 'A gentle cleanser, morning and evening.']]],
            ['step', ['image' => ['photo' => 'skincare', 'cut' => 'square'], 'title' => ['ar' => 'اعتنِ', 'en' => 'Treat'], 'body' => ['ar' => 'سيروم تختاره حسب حاجة بشرتك.', 'en' => 'A serum chosen for what your skin needs.']]],
            ['step', ['image' => ['photo' => 'routine', 'cut' => 'square'], 'title' => ['ar' => 'رطّب', 'en' => 'Moisturise'], 'body' => ['ar' => 'مرطب خفيف نهارًا وأغنى ليلًا.', 'en' => 'Light by day, richer by night.']]],
            ['step', ['image' => ['photo' => 'sun', 'cut' => 'square'], 'title' => ['ar' => 'احمِ', 'en' => 'Protect'], 'body' => ['ar' => 'واقي شمس قبل الخروج.', 'en' => 'Sunscreen before you go out.']]],
        ]],
        ['editorial_collection', ['image' => ['photo' => 'makeup'], 'mirror' => 'in_left_to_right', 'eyebrow' => ['ar' => 'المكياج', 'en' => 'Make-up'], 'title' => ['ar' => 'ألوان ترافقك من الصباح إلى المساء', 'en' => 'Colours from morning to evening'], 'button_text' => ['ar' => 'كل المكياج', 'en' => 'All make-up'], 'link' => ['to' => 'department', 'of' => 'makeup', 'page' => 'make-up'], 'source' => 'category', 'source_id' => ['category' => 'makeup'], 'layout' => 'wide', 'limit' => 5, 'columns' => 5]],
        ['editorial_collection', ['image' => ['photo' => 'haircare', 'cut' => 'phone'], 'eyebrow' => ['ar' => 'العناية بالشعر', 'en' => 'Hair care'], 'title' => ['ar' => 'شعر تعتني به كما تحب', 'en' => 'Hair cared for your way'], 'subtitle' => ['ar' => 'غسول وبلسم وزيوت لأنواع الشعر المختلفة.', 'en' => 'Shampoo, conditioner and oils for every hair type.'], 'button_text' => ['ar' => 'كل منتجات الشعر', 'en' => 'All hair care'], 'link' => ['to' => 'department', 'of' => 'hair', 'page' => 'hair-care'], 'source' => 'category', 'source_id' => ['category' => 'hair'], 'layout' => 'side', 'media_side' => 'end', 'limit' => 4, 'columns' => 2]],
        ['editorial_collection', ['image' => ['photo' => 'fragrance'], 'mirror' => 'in_left_to_right', 'eyebrow' => ['ar' => 'العطور', 'en' => 'Fragrance'], 'title' => ['ar' => 'عطور تبقى في الذاكرة', 'en' => 'Fragrance to remember'], 'subtitle' => ['ar' => 'اختر العائلة العطرية التي تعبّر عنك.', 'en' => 'Choose the family of scents that says who you are.'], 'button_text' => ['ar' => 'كل العطور', 'en' => 'All fragrance'], 'link' => ['to' => 'department', 'of' => 'fragrance', 'page' => 'perfumes'], 'source' => 'category', 'source_id' => ['category' => 'fragrance'], 'layout' => 'over', 'limit' => 4, 'columns' => 4]],
        ['split_banner', ['height' => 460], [
            ['split', ['image' => ['photo' => 'premium', 'cut' => 'app'], 'eyebrow' => ['ar' => 'جمال راقٍ', 'en' => 'Premium beauty'], 'title' => ['ar' => 'لمن يهتم بأدق التفاصيل', 'en' => 'For those who care about every detail'], 'body' => ['ar' => 'تصفّح العلامات حسب الحرف، واختر ما يناسب ذوقك.', 'en' => 'Browse the brands by letter and choose what suits your taste.'], 'button_text' => ['ar' => 'دليل العلامات', 'en' => 'Brand directory'], 'link' => ['to' => 'page', 'of' => 'brands-a-z']]],
        ]],
        ['promotional_banner', ['style' => 'tiles', 'columns' => 3, 'ratio' => 'portrait', 'gap' => 20], [
            ['banner', ['image' => ['photo' => 'personal', 'cut' => 'phone'], 'title' => ['ar' => 'العناية الشخصية', 'en' => 'Personal care'], 'subtitle' => ['ar' => 'لحظات هادئة للجسم', 'en' => 'Quiet moments for the body'], 'button_text' => ['ar' => 'تسوّق', 'en' => 'Shop'], 'link' => ['to' => 'department', 'of' => 'body', 'page' => 'body-care']]],
            ['banner', ['image' => ['photo' => 'wellness', 'cut' => 'phone'], 'title' => ['ar' => 'العافية', 'en' => 'Wellness'], 'subtitle' => ['ar' => 'وقت مستقطع في يومك', 'en' => 'A pause in your day'], 'button_text' => ['ar' => 'تسوّق', 'en' => 'Shop'], 'link' => ['to' => 'department', 'of' => 'wellness', 'page' => 'well-being']]],
            ['banner', ['image' => ['photo' => 'men', 'cut' => 'phone'], 'title' => ['ar' => 'عناية الرجل', 'en' => 'Care for men'], 'subtitle' => ['ar' => 'اختيارات عملية وأنيقة', 'en' => 'Practical, elegant choices'], 'button_text' => ['ar' => 'تسوّق', 'en' => 'Shop'], 'link' => ['to' => 'collection', 'of' => 'all']]],
        ]],
        ['product_tabs', ['title' => ['ar' => 'اكتشف المزيد', 'en' => 'Discover more'], 'style' => 'grid', 'limit' => 8, 'columns' => 4], [
            ['tab', ['label' => ['ar' => 'وصل حديثًا', 'en' => 'New in'], 'source' => 'new_arrival']],
            ['tab', ['label' => ['ar' => 'الأعلى تقييمًا', 'en' => 'Top rated'], 'source' => 'top_rated']],
            ['tab', ['label' => ['ar' => 'مختارات المتجر', 'en' => 'Picked by the shop'], 'source' => 'featured']],
        ]],
        ['campaign_takeover', ['image' => ['photo' => 'season'], 'mirror' => 'in_left_to_right', 'eyebrow' => ['ar' => 'مختارات الموسم', 'en' => 'The season’s picks'], 'title' => ['ar' => 'أمسيات تستحق الجمال', 'en' => 'Evenings worth dressing for'], 'subtitle' => ['ar' => 'عطور دافئة وإطلالات مسائية وهدايا للأحبة.', 'en' => 'Warm scents, evening looks and presents for those you love.'], 'button_text' => ['ar' => 'اكتشف المجموعة', 'en' => 'See the collection'], 'link' => ['to' => 'page', 'of' => 'season'], 'style' => 'glass', 'screen_share' => 76, 'overlay' => 10]],
        ['banner_mosaic', ['height' => 260, 'gap' => 16], [
            ['mosaic_tile', ['image' => ['photo' => 'gifts', 'cut' => 'app'], 'span' => 'large', 'eyebrow' => ['ar' => 'الهدايا', 'en' => 'Gifts'], 'title' => ['ar' => 'هدية تعبّر عن اهتمامك', 'en' => 'A gift that shows you care'], 'link' => ['to' => 'page', 'of' => 'gifts']]],
            ['mosaic_tile', ['image' => ['photo' => 'fragrance', 'cut' => 'square'], 'span' => 'square', 'title' => ['ar' => 'لمحبي العطور', 'en' => 'Fragrance lovers'], 'link' => ['to' => 'department', 'of' => 'fragrance', 'page' => 'perfumes']]],
            ['mosaic_tile', ['image' => ['photo' => 'brushes', 'cut' => 'square'], 'span' => 'square', 'title' => ['ar' => 'لعشاق المكياج', 'en' => 'Make-up fans'], 'link' => ['to' => 'department', 'of' => 'makeup', 'page' => 'make-up']]],
            ['mosaic_tile', ['image' => ['photo' => 'wellness', 'cut' => 'app'], 'span' => 'wide', 'title' => ['ar' => 'لوقت من الهدوء', 'en' => 'For a quiet hour'], 'link' => ['to' => 'department', 'of' => 'body', 'page' => 'body-care']]],
        ]],
        ['content_columns', ['title' => ['ar' => 'من مجلة الجمال', 'en' => 'From the beauty journal'], 'style' => 'card', 'columns' => 3], [
            ['column', ['image' => ['photo' => 'routine', 'cut' => 'app'], 'title' => ['ar' => 'كيف تبني روتين بشرتك؟', 'en' => 'How to build a skin routine'], 'body' => ['ar' => 'ترتيب الخطوات صباحًا ومساءً، وما تراعيه قبل الشراء.', 'en' => 'The order of the steps, morning and evening, and what to look at before you buy.'], 'button_text' => ['ar' => 'اقرأ الدليل', 'en' => 'Read the guide'], 'link' => ['to' => 'page', 'of' => 'skin-care-guide']]],
            ['column', ['image' => ['photo' => 'fragrance', 'cut' => 'app'], 'title' => ['ar' => 'كيف تختار عطرك؟', 'en' => 'How to choose a scent'], 'body' => ['ar' => 'العائلات العطرية ببساطة، ومتى يناسبك كل منها.', 'en' => 'Families of scent made simple, and when each one suits you.'], 'button_text' => ['ar' => 'اقرأ الدليل', 'en' => 'Read the guide'], 'link' => ['to' => 'department', 'of' => 'fragrance', 'page' => 'perfumes']]],
            ['column', ['image' => ['photo' => 'brushes', 'cut' => 'app'], 'title' => ['ar' => 'فرش المكياج: أيها لماذا؟', 'en' => 'Which brush is for what'], 'body' => ['ar' => 'فرشاة لكل خطوة، وكيف تحافظ على نظافتها.', 'en' => 'A brush for each step, and how to keep them clean.'], 'button_text' => ['ar' => 'اقرأ الدليل', 'en' => 'Read the guide'], 'link' => ['to' => 'department', 'of' => 'makeup', 'page' => 'make-up']]],
        ]],
        ['testimonials', ['title' => ['ar' => 'من تقييمات المتسوقين', 'en' => 'From our customers’ reviews'], 'style' => 'cards']],
        '@trust' => ['style' => 'plain'],
        '@newsletter' => ['style' => 'split'],
    ],
    'header' => ['@announcement' => ['link' => ['to' => 'page', 'of' => 'brands-a-z']]],
    'pages' => require __DIR__ . '/beauty_house/pages.php',
    'screens' => require __DIR__ . '/beauty_house/screens.php',
];
