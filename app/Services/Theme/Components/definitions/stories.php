<?php

return [
    'order' => 210, 'category' => 'content', 'performance' => 'heavy', 'accessibility' => ['describe_pictures'],
    'app' => ['version' => 1, 'engine' => 1],
    'preview' => 'stories', 'label' => 'stories', 'pages' => ['home'],
    'blocks' => ['story'],
    'hint' => 'vertical_story_cards_that_open_full_screen_and_link_to_a_product',
    'picture' => ['size' => [1080, 1920], 'least' => [540, 960], 'safe' => [90, 70]],
    'without' => ['image_ratio'],
    'schema' => [
        'eyebrow' => ['type' => 'text',   'label' => 'eyebrow', 'default' => ''],
        'title'   => ['type' => 'text',   'label' => 'title', 'default' => ''],
        'style'   => ['type' => 'select', 'label' => 'display_style', 'default' => 'bubbles',
                      'options' => ['bubbles', 'cards']],
    ],
];
