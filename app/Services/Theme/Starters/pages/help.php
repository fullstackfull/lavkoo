<?php

// Says where things are in this shop and promises nothing: periods, fees and conditions stay in the shop's own policies.
return [
    'title' => ['ar' => 'المساعدة', 'en' => 'Help'],
    'sections' => [
        ['section_heading', ['title' => ['ar' => 'كيف يمكننا مساعدتك؟', 'en' => 'How can we help?'], 'subtitle' => ['ar' => 'إجابات عن أكثر ما يسأل عنه المتسوقون.', 'en' => 'Answers to what shoppers ask most.'], 'alignment' => 'center', 'padding_bottom' => 8]],
        ['faq', ['style' => 'panel'], [
            ['qa', ['question' => ['ar' => 'كيف أتابع طلبي؟', 'en' => 'How do I follow my order?'], 'answer' => ['ar' => 'افتح «طلباتي» في حسابك لترى حالة كل طلب، أو استخدم صفحة تتبع الطلب برقم الطلب ورقم الجوال.', 'en' => 'Open “My orders” in your account to see where each order is, or use the order tracking page with your order number and phone number.']]],
            ['qa', ['question' => ['ar' => 'كم تكلفة التوصيل؟', 'en' => 'How much is delivery?'], 'answer' => ['ar' => 'تظهر لك خيارات التوصيل وتكلفتها في صفحة إتمام الطلب قبل الدفع.', 'en' => 'Delivery options and their cost are shown at checkout, before you pay.']]],
            ['qa', ['question' => ['ar' => 'ما طرق الدفع المتاحة؟', 'en' => 'Which payment methods can I use?'], 'answer' => ['ar' => 'تجد الطرق المتاحة في سوقك عند إتمام الطلب.', 'en' => 'The methods available in your market are listed at checkout.']]],
            ['qa', ['question' => ['ar' => 'كيف أطلب إرجاع منتج؟', 'en' => 'How do I ask for a return?'], 'answer' => ['ar' => 'افتح الطلب من حسابك واطلب الاسترجاع. الشروط والمدد مكتوبة في سياسة الاسترجاع.', 'en' => 'Open the order in your account and ask for a refund. The conditions and periods are written in the refund policy.']]],
        ]],
        ['button_group', ['arrangement' => 'row', 'alignment' => 'center', 'padding_top' => 0], [
            ['button', ['title' => ['ar' => 'تصفّح المنتجات', 'en' => 'Browse products'], 'link' => ['to' => 'collection', 'of' => 'all'], 'style' => 'primary']],
            ['button', ['title' => ['ar' => 'كل الأقسام', 'en' => 'All categories'], 'link' => ['to' => 'collection', 'of' => 'all_categories'], 'style' => 'outline']],
        ]],
    ],
];
