<?php

// Few things on a page, and room around each of them.
return [
    'home' => [
        ['hero_banner', ['hero_style' => 'editorial', 'height' => 620, 'height_mobile' => 500, 'autoplay' => false, 'ken_burns' => false], [
            ['slide', ['image' => ['picture' => 'wide-ivory'], 'title' => ['ar' => 'القليل... المنتقى بعناية.', 'en' => 'Less, chosen with care.'], 'subtitle' => ['ar' => 'أساسيات العناية والجمال في مساحة هادئة.', 'en' => 'The essentials of care and beauty, in a quiet place.'], 'button_text' => ['ar' => 'ابدأ من هنا', 'en' => 'Start here'], 'link' => ['to' => 'collection', 'of' => 'featured'], 'text_color' => '#053522', 'overlay' => 0]],
        ]],
        ['section_heading', ['title' => ['ar' => 'مساحة لما هو أساسي', 'en' => 'Room for the essentials'], 'subtitle' => ['ar' => 'مجموعة صغيرة نبدأ بها، وكل ما تبقى على بعد خطوة.', 'en' => 'A small selection to begin with, and everything else one step away.'], 'size' => 'display', 'alignment' => 'center', 'padding_bottom' => 0]],
        ['product_slider', ['source' => 'featured', 'style' => 'grid', 'limit' => 3, 'columns' => 3, 'view_all' => false]],
        '@story' => ['height' => 560],
        ['category_grid', ['style' => 'chips', 'limit' => 10, 'alignment' => 'center']],
        ['product_slider', ['title' => ['ar' => 'وصل حديثًا', 'en' => 'New arrivals'], 'source' => 'new_arrival', 'style' => 'spotlight', 'limit' => 5, 'heading_style' => 'editorial']],
        ['divider', ['style' => 'ornament', 'tone' => 'accent', 'length' => 30, 'alignment' => 'center']],
        ['brand_slider', ['style' => 'marquee', 'limit' => 12]],
        '@trust' => ['style' => 'plain'],
        '@newsletter' => ['style' => 'inline', 'alignment' => 'center'],
    ],
    'header' => [],
    'pages' => [
        'skin-care-guide' => ['routine' => ['style' => 'timeline'], 'banner_strip' => ['height' => 460], 'content_columns' => ['style' => 'line']],
        'our-story' => ['image_gallery' => ['style' => 'masonry'], 'stats_bar' => ['animate' => false]],
        'help' => ['faq' => ['style' => 'two_column']],
    ],
];
