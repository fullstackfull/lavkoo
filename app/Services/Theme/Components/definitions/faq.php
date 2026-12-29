<?php

return [
    'order' => 290, 'category' => 'content', 'performance' => 'light', 'accessibility' => ['needs_heading'],
    'app' => ['version' => 1, 'engine' => 1],
    'preview' => 'faq', 'label' => 'faq', 'pages' => ['home'], 'blocks' => ['qa'], 'hint' => 'questions_and_answers_with_a_help_panel',
    'without' => ['image_ratio'],
    'schema' => [
        'eyebrow'     => ['type' => 'text', 'label' => 'eyebrow', 'default' => ''],
        'title'       => ['type' => 'text', 'label' => 'title', 'default' => ''],
        'subtitle'    => ['type' => 'text', 'label' => 'subtitle', 'default' => ''],
        'style'       => ['type' => 'select', 'label' => 'display_style', 'default' => 'panel',
                          'options' => ['panel', 'two_column', 'cards']],
        'with_search' => ['type' => 'boolean', 'label' => 'with_a_search_field', 'default' => false],
        'button_text' => ['type' => 'text', 'label' => 'button_text', 'default' => ''],
        'link'        => ['type' => 'link', 'label' => 'link', 'default' => ''],
    ],
];
