<?php

return [
    'order' => 220, 'category' => 'content', 'performance' => 'light', 'accessibility' => ['needs_heading'],
    'app' => 'the_blog_module_exposes_no_public_api',
    'preview' => 'tiles', 'label' => 'from_the_blog', 'pages' => ['home'],
    'hint' => 'the_newest_published_posts_from_your_blog',
    'schema' => [
        'eyebrow'  => ['type' => 'text',   'label' => 'eyebrow', 'default' => ''],
        'title'    => ['type' => 'text',   'label' => 'title', 'default' => ''],
        'style'    => ['type' => 'select', 'label' => 'display_style', 'default' => 'cards',
                       'options' => ['cards', 'list', 'featured']],
        'limit'    => ['type' => 'number', 'label' => 'max_items', 'default' => 3, 'min' => 1, 'max' => 12],
        'columns'  => ['type' => 'number', 'label' => 'columns', 'default' => 3, 'min' => 1, 'max' => 8, 'responsive' => true, 'depends_on' => ['style' => ['cards']]],
        'view_all' => ['type' => 'boolean','label' => 'view_all_button', 'default' => true],
    ],
];
