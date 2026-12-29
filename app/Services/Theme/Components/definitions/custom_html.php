<?php

return [
    'order' => 360, 'category' => 'content', 'performance' => 'light', 'accessibility' => ['needs_heading'],
    'app' => ['version' => 1, 'engine' => 1],
    'preview' => 'text', 'label' => 'custom_content', 'pages' => ['home', 'footer'], 'hint' => 'your_own_text_block',
    'without' => ['heading_style', 'image_ratio', 'motion_stagger'],
    'website_only' => ['width' => 'the_app_keeps_words_off_the_edge_of_a_phone_so_full_is_not_drawn_there'],
    'schema' => ['content' => ['type' => 'richtext', 'label' => 'content', 'default' => '']],
];
