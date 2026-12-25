<?php

use App\Services\Theme\Components\SharedFields;

return [
    'order' => 310, 'category' => 'content', 'performance' => 'light', 'accessibility' => ['needs_heading'],
    'app' => ['version' => 1, 'engine' => 2],
    'preview' => 'text', 'label' => 'rich_text', 'pages' => ['home'], 'hint' => 'headings_paragraphs_lists_and_links',
    'needs' => ['settings' => ['content']],
    'without' => ['motion_stagger'],
    'schema' => [
        'content' => ['type' => 'richtext', 'label' => 'content', 'default' => ''],
        'text_columns' => ['type' => 'select', 'label' => 'text_columns', 'default' => 'one', 'options' => ['one', 'two']],
        'text_size' => ['type' => 'select', 'label' => 'text_size', 'default' => 'normal', 'options' => ['small', 'normal', 'large']],
        ...SharedFields::BUTTON,
    ],
];
