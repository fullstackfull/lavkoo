<?php

// The pages of the beauty shop: a landing page for each department, for the brands, the collections and a campaign, and the guides and stories between them.
$department = static fn (string $kind, string $photo, array $title, array $words, array $sections = []): array => [
    'title' => $title,
    'sections' => [
        ['banner_strip', ['image' => ['photo' => $photo], 'mirror' => 'in_left_to_right', 'title' => $title, 'subtitle' => $words, 'height' => 440, 'height_mobile' => 480, 'overlay' => 0, 'place' => 'start', 'parallax' => false]],
        ['category_showcase', ['category_id' => ['category' => $kind], 'title' => $title, 'banner' => false, 'style' => 'grid', 'limit' => 10, 'columns' => 5]],
        ...$sections,
        ['brand_slider', ['title' => ['ar' => 'علامات القسم وأكثر', 'en' => 'Brands of this department and more'], 'style' => 'grid', 'limit' => 12]],
        ['recently_viewed', ['title' => ['ar' => 'شاهدتها مؤخرًا', 'en' => 'Recently viewed']]],
    ],
];
$opening = static fn (string $photo, array $title, array $words): array => ['banner_strip', [
    'image' => ['photo' => $photo], 'mirror' => 'in_left_to_right', 'eyebrow' => ['ar' => 'من مجلة الجمال', 'en' => 'From the beauty journal'], 'title' => $title, 'subtitle' => $words,
    'height' => 420, 'height_mobile' => 460, 'overlay' => 0, 'place' => 'start', 'parallax' => false,
]];
$heading = static fn (array $title, array $words): array => ['section_heading', ['title' => $title, 'subtitle' => $words, 'size' => 'display']];

return [
    'skin-care' => $department('skin', 'skincare', ['ar' => 'العناية بالبشرة', 'en' => 'Skin care'], ['ar' => 'منظفات وسيرومات ومرطبات وواقيات شمس.', 'en' => 'Cleansers, serums, moisturisers and sunscreen.'], [
        ['routine', ['eyebrow' => ['ar' => 'دليل العناية', 'en' => 'Care guide'], 'title' => ['ar' => 'رتّب خطواتك', 'en' => 'Put your steps in order'], 'style' => 'cards', 'columns' => 4, 'columns_mobile' => 2], [
            ['step', ['image' => ['photo' => 'personal', 'cut' => 'square'], 'title' => ['ar' => 'نظّف', 'en' => 'Cleanse'], 'body' => ['ar' => 'غسول يناسب نوع بشرتك.', 'en' => 'A cleanser that suits your skin type.']]],
            ['step', ['image' => ['photo' => 'skincare', 'cut' => 'square'], 'title' => ['ar' => 'اعتنِ', 'en' => 'Treat'], 'body' => ['ar' => 'سيروم واحد يكفي للبداية.', 'en' => 'One serum is enough to begin.']]],
            ['step', ['image' => ['photo' => 'routine', 'cut' => 'square'], 'title' => ['ar' => 'رطّب', 'en' => 'Moisturise'], 'body' => ['ar' => 'على الوجه والعنق.', 'en' => 'Over face and neck.']]],
            ['step', ['image' => ['photo' => 'sun', 'cut' => 'square'], 'title' => ['ar' => 'احمِ', 'en' => 'Protect'], 'body' => ['ar' => 'واقي شمس كل صباح.', 'en' => 'Sunscreen every morning.']]],
        ]],
    ]),
    'make-up' => $department('makeup', 'makeup', ['ar' => 'المكياج', 'en' => 'Make-up'], ['ar' => 'شفاه وعيون وبشرة، وأدوات تكمل الإطلالة.', 'en' => 'Lips, eyes and face, and the tools that finish the look.'], [
        ['split_banner', ['height' => 440], [
            ['split', ['image' => ['photo' => 'brushes', 'cut' => 'app'], 'eyebrow' => ['ar' => 'الأدوات', 'en' => 'Tools'], 'title' => ['ar' => 'فرشاة لكل خطوة', 'en' => 'A brush for each step'], 'body' => ['ar' => 'العريضة للبودرة، والمائلة لأحمر الخدود، والدقيقة للعيون. اغسلها بلطف واتركها تجف مستلقية.', 'en' => 'Wide for powder, angled for blush, fine for the eyes. Wash them gently and let them dry lying flat.']]],
        ]],
    ]),
    'hair-care' => $department('hair', 'haircare', ['ar' => 'العناية بالشعر', 'en' => 'Hair care'], ['ar' => 'غسول وبلسم وأقنعة وزيوت.', 'en' => 'Shampoo, conditioner, masks and oils.'], [
        ['content_columns', ['title' => ['ar' => 'اختر بحسب نوع شعرك', 'en' => 'Choose by hair type'], 'style' => 'line', 'columns' => 3], [
            ['column', ['title' => ['ar' => 'شعر جاف', 'en' => 'Dry hair'], 'body' => ['ar' => 'ابحث عن تركيبات غنية وزيوت خفيفة للأطراف.', 'en' => 'Look for rich formulas and light oils for the ends.']]],
            ['column', ['title' => ['ar' => 'شعر دهني', 'en' => 'Oily hair'], 'body' => ['ar' => 'غسول خفيف، وضع البلسم على الأطراف فقط.', 'en' => 'A light shampoo, with conditioner on the ends only.']]],
            ['column', ['title' => ['ar' => 'شعر مصبوغ', 'en' => 'Coloured hair'], 'body' => ['ar' => 'اختر ما كُتب على عبوته أنه مخصص للشعر المصبوغ.', 'en' => 'Choose what its label says is made for coloured hair.']]],
        ]],
    ]),
    'perfumes' => $department('fragrance', 'fragrance', ['ar' => 'العطور', 'en' => 'Fragrance'], ['ar' => 'عطور نسائية ورجالية ومشتركة.', 'en' => 'Fragrance for her, for him and to share.'], [
        ['interest_tiles', ['title' => ['ar' => 'العائلات العطرية', 'en' => 'Families of scent'], 'style' => 'tiles', 'columns' => 4, 'columns_mobile' => 2, 'height' => 300], [
            ['interest', ['image' => ['photo' => 'silk_rose', 'cut' => 'phone'], 'title' => ['ar' => 'زهرية', 'en' => 'Floral'], 'subtitle' => ['ar' => 'ورد وياسمين', 'en' => 'Rose and jasmine'], 'link' => ['to' => 'category', 'of' => 'fragrance']]],
            ['interest', ['image' => ['photo' => 'silk_sage', 'cut' => 'phone'], 'title' => ['ar' => 'منعشة', 'en' => 'Fresh'], 'subtitle' => ['ar' => 'حمضيات وأعشاب', 'en' => 'Citrus and herbs'], 'link' => ['to' => 'category', 'of' => 'fragrance']]],
            ['interest', ['image' => ['photo' => 'silk_forest', 'cut' => 'phone'], 'title' => ['ar' => 'خشبية', 'en' => 'Woody'], 'subtitle' => ['ar' => 'صندل وأرز', 'en' => 'Sandalwood and cedar'], 'link' => ['to' => 'category', 'of' => 'fragrance']]],
            ['interest', ['image' => ['photo' => 'silk', 'cut' => 'phone'], 'title' => ['ar' => 'شرقية', 'en' => 'Oriental'], 'subtitle' => ['ar' => 'عود وعنبر وفانيلا', 'en' => 'Oud, amber and vanilla'], 'link' => ['to' => 'category', 'of' => 'fragrance']]],
        ]],
    ]),
    'body-care' => $department('body', 'personal', ['ar' => 'العناية الشخصية', 'en' => 'Personal care'], ['ar' => 'استحمام وترطيب وعناية يومية بالجسم.', 'en' => 'Bath, moisture and everyday body care.']),
    'well-being' => $department('wellness', 'wellness', ['ar' => 'العافية', 'en' => 'Wellness'], ['ar' => 'ما يرافقك في وقت الراحة.', 'en' => 'Company for your time of rest.']),
    'brands-a-z' => [
        'title' => ['ar' => 'دليل العلامات', 'en' => 'Brand directory'],
        'sections' => [
            $heading(['ar' => 'كل علاماتنا', 'en' => 'All our brands'], ['ar' => 'ابحث باسم العلامة أو تصفّح حسب الحرف.', 'en' => 'Search by name or browse by letter.']),
            ['brand_slider', ['title' => ['ar' => 'مختارة', 'en' => 'Selected'], 'style' => 'marquee', 'limit' => 16]],
            ['brand_directory', ['style' => 'names', 'columns' => 4]],
        ],
    ],
    'brand-of-the-month' => [
        'title' => ['ar' => 'علامة الشهر', 'en' => 'Brand of the month'],
        'sections' => [
            ['brand_story', ['brand_id' => ['brand' => 'first'], 'image' => ['photo' => 'premium'], 'mirror' => 'in_left_to_right', 'eyebrow' => ['ar' => 'علامة الشهر', 'en' => 'Brand of the month'], 'subtitle' => ['ar' => 'اكتب هنا قصة العلامة وما يميزها، واستبدل الصورة بصورة من العلامة نفسها.', 'en' => 'Write the story of the brand here and what sets it apart, and replace the picture with one of the brand’s own.'], 'style' => 'over', 'height' => 520]],
            ['brand_showcase', ['brand_id' => ['brand' => 'first'], 'title' => ['ar' => 'من منتجات العلامة', 'en' => 'From this brand'], 'style' => 'grid', 'limit' => 10, 'columns' => 5]],
            ['brand_slider', ['title' => ['ar' => 'علامات أخرى', 'en' => 'More brands'], 'style' => 'marquee']],
        ],
    ],
    'collections' => [
        'title' => ['ar' => 'المجموعات', 'en' => 'Collections'],
        'sections' => [
            $heading(['ar' => 'مجموعات اخترناها لك', 'en' => 'Collections chosen for you'], ['ar' => 'ابدأ بما تحب، ودعنا نرتّب لك الباقي.', 'en' => 'Begin with what you love and let us arrange the rest.']),
            ['interest_tiles', ['style' => 'tiles', 'columns' => 3, 'height' => 360], [
                ['interest', ['image' => ['photo' => 'routine', 'cut' => 'phone'], 'title' => ['ar' => 'روتين كامل', 'en' => 'A whole routine'], 'link' => ['to' => 'department', 'of' => 'skin', 'page' => 'skin-care']]],
                ['interest', ['image' => ['photo' => 'season', 'cut' => 'phone'], 'title' => ['ar' => 'أمسيات الموسم', 'en' => 'Evenings of the season'], 'link' => ['to' => 'page', 'of' => 'season']]],
                ['interest', ['image' => ['photo' => 'gifts', 'cut' => 'phone'], 'title' => ['ar' => 'هدايا', 'en' => 'Gifts'], 'link' => ['to' => 'page', 'of' => 'gifts']]],
                ['interest', ['image' => ['photo' => 'sun', 'cut' => 'phone'], 'title' => ['ar' => 'عناية الصيف', 'en' => 'Summer care'], 'link' => ['to' => 'department', 'of' => 'skin', 'page' => 'skin-care']]],
                ['interest', ['image' => ['photo' => 'premium', 'cut' => 'phone'], 'title' => ['ar' => 'جمال راقٍ', 'en' => 'Premium beauty'], 'link' => ['to' => 'page', 'of' => 'brand-of-the-month']]],
                ['interest', ['image' => ['photo' => 'men', 'cut' => 'phone'], 'title' => ['ar' => 'عناية الرجل', 'en' => 'Care for men'], 'link' => ['to' => 'collection', 'of' => 'all']]],
            ]],
            ['price_tiles', ['title' => ['ar' => 'اختر حسب ميزانيتك', 'en' => 'Choose by budget'], 'columns' => 3], [
                ['price_band', ['label' => ['ar' => 'لمسات صغيرة', 'en' => 'Small touches'], 'min' => 0, 'max' => ['price_of' => 'a_third']]],
                ['price_band', ['label' => ['ar' => 'اختيارات متوسطة', 'en' => 'In between'], 'min' => ['price_of' => 'a_third'], 'max' => ['price_of' => 'two_thirds']]],
                ['price_band', ['label' => ['ar' => 'هدايا مميزة', 'en' => 'Special presents'], 'min' => ['price_of' => 'two_thirds'], 'max' => 0]],
            ]],
        ],
    ],
    'season' => [
        'title' => ['ar' => 'مختارات الموسم', 'en' => 'The season’s picks'],
        'sections' => [
            ['campaign_takeover', ['image' => ['photo' => 'season'], 'mirror' => 'in_left_to_right', 'title' => ['ar' => 'أمسيات تستحق الجمال', 'en' => 'Evenings worth dressing for'], 'subtitle' => ['ar' => 'عطر دافئ، وإطلالة هادئة، وهدية لمن تحب.', 'en' => 'A warm scent, a calm look and a present for someone you love.'], 'style' => 'open', 'screen_share' => 88, 'overlay' => 25]],
            ['ticker', ['size' => 'large', 'style' => 'plain', 'separator' => 'star'], [
                ['message', ['text' => ['ar' => 'عطور المساء', 'en' => 'Evening scents']]], ['message', ['text' => ['ar' => 'إطلالات هادئة', 'en' => 'Quiet looks']]], ['message', ['text' => ['ar' => 'هدايا للأحبة', 'en' => 'Presents for loved ones']]],
            ]],
            ['editorial_collection', ['image' => ['photo' => 'fragrance'], 'mirror' => 'in_left_to_right', 'title' => ['ar' => 'عطور المساء', 'en' => 'Evening scents'], 'source' => 'category', 'source_id' => ['category' => 'fragrance'], 'layout' => 'over', 'limit' => 4]],
            ['editorial_collection', ['image' => ['photo' => 'makeup', 'cut' => 'phone'], 'title' => ['ar' => 'إطلالة هادئة', 'en' => 'A quiet look'], 'source' => 'category', 'source_id' => ['category' => 'makeup'], 'layout' => 'side', 'limit' => 4]],
            ['coupon_strip', ['style' => 'tickets']],
            ['featured_deal', ['style' => 'grid']],
        ],
    ],
    'gifts' => [
        'title' => ['ar' => 'الهدايا', 'en' => 'Gifts'],
        'sections' => [
            ['banner_strip', ['image' => ['photo' => 'gifts'], 'mirror' => 'in_left_to_right', 'title' => ['ar' => 'هدية تعبّر عن اهتمامك', 'en' => 'A gift that shows you care'], 'subtitle' => ['ar' => 'عطور وعناية ومكياج، اختر ما يشبه من تحب.', 'en' => 'Fragrance, care and make-up: choose what is most like them.'], 'height' => 440, 'height_mobile' => 480, 'overlay' => 0, 'place' => 'start', 'parallax' => false]],
            ['interest_tiles', ['title' => ['ar' => 'لمن الهدية؟', 'en' => 'Who is it for?'], 'style' => 'tiles', 'columns' => 4, 'columns_mobile' => 2, 'height' => 300], [
                ['interest', ['image' => ['photo' => 'fragrance', 'cut' => 'phone'], 'title' => ['ar' => 'لمحبي العطور', 'en' => 'Fragrance lovers'], 'link' => ['to' => 'category', 'of' => 'fragrance']]],
                ['interest', ['image' => ['photo' => 'makeup', 'cut' => 'phone'], 'title' => ['ar' => 'لعشاق المكياج', 'en' => 'Make-up fans'], 'link' => ['to' => 'category', 'of' => 'makeup']]],
                ['interest', ['image' => ['photo' => 'personal', 'cut' => 'phone'], 'title' => ['ar' => 'للعناية والاسترخاء', 'en' => 'Care and calm'], 'link' => ['to' => 'category', 'of' => 'body']]],
                ['interest', ['image' => ['photo' => 'men', 'cut' => 'phone'], 'title' => ['ar' => 'له', 'en' => 'For him'], 'link' => ['to' => 'collection', 'of' => 'all']]],
            ]],
            ['product_slider', ['title' => ['ar' => 'الأكثر مبيعًا', 'en' => 'Best sellers'], 'source' => 'best_selling', 'style' => 'grid', 'limit' => 8, 'columns' => 4]],
        ],
    ],
    'offers' => ['deal_of_the_day' => ['style' => 'split'], 'clearance_sale' => ['style' => 'grid']],
    'skin-care-guide' => ['banner_strip' => ['image' => ['photo' => 'routine'], 'mirror' => 'in_left_to_right', 'overlay' => 0, 'place' => 'start', 'height' => 420]],
    'perfume-guide' => [
        'title' => ['ar' => 'دليل اختيار العطر', 'en' => 'Fragrance guide'],
        'sections' => [
            $opening('fragrance', ['ar' => 'كيف تختار عطرك؟', 'en' => 'How to choose a scent'], ['ar' => 'ابدأ بما تحب من الروائح حولك، ثم امنح العطر وقته قبل أن تقرر.', 'en' => 'Begin with the smells you love around you, then give a scent its time before you decide.']),
            ['content_columns', ['title' => ['ar' => 'العائلات العطرية ببساطة', 'en' => 'Families of scent made simple'], 'style' => 'line', 'columns' => 4], [
                ['column', ['title' => ['ar' => 'زهرية', 'en' => 'Floral'], 'body' => ['ar' => 'ورد وياسمين وزهر برتقال. ناعمة وسهلة في النهار.', 'en' => 'Rose, jasmine and orange blossom. Soft and easy by day.']]],
                ['column', ['title' => ['ar' => 'منعشة', 'en' => 'Fresh'], 'body' => ['ar' => 'حمضيات وأعشاب ونسمة بحر. خفيفة في الأيام الحارة.', 'en' => 'Citrus, herbs and sea air. Light on hot days.']]],
                ['column', ['title' => ['ar' => 'خشبية', 'en' => 'Woody'], 'body' => ['ar' => 'صندل وأرز وباتشولي. هادئة ومناسبة للعمل.', 'en' => 'Sandalwood, cedar and patchouli. Calm, and at home at work.']]],
                ['column', ['title' => ['ar' => 'شرقية', 'en' => 'Oriental'], 'body' => ['ar' => 'عود وعنبر وفانيلا. دافئة للمساء والمناسبات.', 'en' => 'Oud, amber and vanilla. Warm, for evenings and occasions.']]],
            ]],
            ['routine', ['title' => ['ar' => 'كيف تجرّب عطرًا؟', 'en' => 'How to try a scent'], 'style' => 'cards', 'columns' => 4, 'columns_mobile' => 2], [
                ['step', ['title' => ['ar' => 'رشّة واحدة', 'en' => 'One spray'], 'body' => ['ar' => 'على المعصم، من دون فرك.', 'en' => 'On the wrist, without rubbing.']]],
                ['step', ['title' => ['ar' => 'انتظر', 'en' => 'Wait'], 'body' => ['ar' => 'تتغير الرائحة بعد الدقائق الأولى، فلا تستعجل.', 'en' => 'The scent changes after the first minutes, so take your time.']]],
                ['step', ['title' => ['ar' => 'اثنان أو ثلاثة', 'en' => 'Two or three'], 'body' => ['ar' => 'يصعب التمييز بين الروائح إذا جرّبت أكثر من ذلك في المرة الواحدة.', 'en' => 'Any more at once and they are hard to tell apart.']]],
                ['step', ['title' => ['ar' => 'عِش معه يومًا', 'en' => 'Live with it for a day'], 'body' => ['ar' => 'اختر ما يعجبك في آخر اليوم أيضًا.', 'en' => 'Choose the one you still like at the end of the day.']]],
            ]],
            ['faq', ['eyebrow' => ['ar' => 'دليل العطور', 'en' => 'Fragrance guide'], 'title' => ['ar' => 'أسئلة عن العطور', 'en' => 'Questions about fragrance'], 'style' => 'two_column'], [
                ['qa', ['question' => ['ar' => 'ما الفرق بين ماء العطر وماء التواليت؟', 'en' => 'What is the difference between eau de parfum and eau de toilette?'], 'answer' => ['ar' => 'في ماء العطر عادةً نسبة أعلى من الزيوت العطرية، فتبدو رائحته أوضح. ماء التواليت أخف.', 'en' => 'Eau de parfum usually holds more scented oil, so it smells fuller. Eau de toilette is lighter.']]],
                ['qa', ['question' => ['ar' => 'أين أحفظ العطر؟', 'en' => 'Where do I keep it?'], 'answer' => ['ar' => 'في مكان بعيد عن الشمس والحرارة، والغطاء محكم.', 'en' => 'Away from sun and heat, with its cap on.']]],
            ]],
            ['category_showcase', ['category_id' => ['category' => 'fragrance'], 'title' => ['ar' => 'عطور من المتجر', 'en' => 'Fragrance from the shop'], 'banner' => false, 'style' => 'rail']],
        ],
    ],
    'brush-guide' => [
        'title' => ['ar' => 'دليل فرش المكياج', 'en' => 'Make-up brush guide'],
        'sections' => [
            $opening('brushes', ['ar' => 'فرش المكياج: أيها لماذا؟', 'en' => 'Which brush is for what'], ['ar' => 'خمس فرش تكفي للبداية، والباقي بحسب ما تحب.', 'en' => 'Five brushes are enough to begin. The rest is up to you.']),
            ['content_columns', ['title' => ['ar' => 'فرشاة لكل خطوة', 'en' => 'A brush for each step'], 'style' => 'line', 'columns' => 3], [
                ['column', ['title' => ['ar' => 'فرشاة كريم الأساس', 'en' => 'Foundation brush'], 'body' => ['ar' => 'شعيراتها كثيفة ومتراصة. ابدأ من وسط الوجه إلى الخارج.', 'en' => 'Dense and flat. Work from the middle of the face outwards.']]],
                ['column', ['title' => ['ar' => 'فرشاة البودرة', 'en' => 'Powder brush'], 'body' => ['ar' => 'عريضة وناعمة، تكفيها كمية قليلة.', 'en' => 'Wide and soft. A little powder goes a long way.']]],
                ['column', ['title' => ['ar' => 'فرشاة أحمر الخدود', 'en' => 'Blush brush'], 'body' => ['ar' => 'مائلة لتتبع عظمة الخد.', 'en' => 'Angled, to follow the cheekbone.']]],
                ['column', ['title' => ['ar' => 'فرشاة ظلال العيون', 'en' => 'Eyeshadow brush'], 'body' => ['ar' => 'مسطحة لوضع اللون على الجفن.', 'en' => 'Flat, to lay colour on the lid.']]],
                ['column', ['title' => ['ar' => 'فرشاة الدمج', 'en' => 'Blending brush'], 'body' => ['ar' => 'خفيفة ومستديرة، تنعّم الحدود بين الألوان.', 'en' => 'Light and round, to soften the edges between colours.']]],
            ]],
            ['routine', ['title' => ['ar' => 'كيف تنظف الفرش؟', 'en' => 'How to clean them'], 'style' => 'cards', 'columns' => 4, 'columns_mobile' => 2], [
                ['step', ['title' => ['ar' => 'بلّل الأطراف', 'en' => 'Wet the tips'], 'body' => ['ar' => 'بماء فاتر، والمقبض إلى الأعلى.', 'en' => 'With lukewarm water, the handle upwards.']]],
                ['step', ['title' => ['ar' => 'اغسلها بلطف', 'en' => 'Wash gently'], 'body' => ['ar' => 'بقليل من صابون لطيف في راحة اليد.', 'en' => 'With a little mild soap in your palm.']]],
                ['step', ['title' => ['ar' => 'اشطفها', 'en' => 'Rinse'], 'body' => ['ar' => 'حتى يصبح الماء صافيًا.', 'en' => 'Until the water runs clear.']]],
                ['step', ['title' => ['ar' => 'اتركها تجف', 'en' => 'Let them dry'], 'body' => ['ar' => 'مستلقية على منشفة، بعيدًا عن مجفف الشعر.', 'en' => 'Lying on a towel, away from the hair dryer.']]],
            ]],
            ['category_showcase', ['category_id' => ['category' => 'makeup'], 'title' => ['ar' => 'مكياج من المتجر', 'en' => 'Make-up from the shop'], 'banner' => false, 'style' => 'rail']],
        ],
    ],
    'our-story' => [
        'title' => ['ar' => 'قصتنا', 'en' => 'Our story'],
        'sections' => [
            ['split_banner', ['height' => 500], [
                ['split', ['image' => ['photo' => 'glasswall'], 'eyebrow' => ['ar' => 'قصتنا', 'en' => 'Our story'], 'title' => ['ar' => 'جمال منتقى... عناية أرقى.', 'en' => 'Curated Beauty. Elevated Care.'], 'body' => ['ar' => 'اكتب هنا كيف بدأ متجرك وما الذي تختاره لزبائنك ولماذا.', 'en' => 'Write here how your shop began, what you choose for your customers and why.']]],
            ]],
            ['stats_bar', ['title' => ['ar' => 'المتجر اليوم', 'en' => 'The shop today'], 'columns' => 3, 'style' => 'boxed'], [
                ['stat', ['source' => 'products', 'label' => ['ar' => 'منتج', 'en' => 'Products']]],
                ['stat', ['source' => 'brands', 'label' => ['ar' => 'علامة تجارية', 'en' => 'Brands'], 'icon' => 'authentic']],
                ['stat', ['source' => 'categories', 'label' => ['ar' => 'قسم', 'en' => 'Categories'], 'icon' => 'gift']],
            ]],
            ['image_gallery', ['style' => 'masonry', 'columns' => 3, 'caption' => 'none'], [
                ['picture', ['image' => ['photo' => 'skincare', 'cut' => 'phone']]], ['picture', ['image' => ['photo' => 'gifts', 'cut' => 'square']]], ['picture', ['image' => ['photo' => 'wellness', 'cut' => 'phone']]],
                ['picture', ['image' => ['photo' => 'brushes', 'cut' => 'square']]], ['picture', ['image' => ['photo' => 'fragrance', 'cut' => 'phone']]], ['picture', ['image' => ['photo' => 'routine', 'cut' => 'square']]],
            ]],
        ],
    ],
    'help' => ['faq' => ['style' => 'two_column']],
];
