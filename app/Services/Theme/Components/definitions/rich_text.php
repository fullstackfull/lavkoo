<?php

use App\Services\Theme\Components\SharedFields;

return [
    'order' => 310, 'category' => 'content', 'performance' => 'light', 'accessibility' => ['needs_heading'],
    'app' => ['version' => 1, 'engine' => 2],
    'preview' => 'text', 'label' => 'rich_text', 'pages' => ['home'], 'hint' => 'headings_paragraphs_lists_and_links',
    'needs' => ['settings' => ['content']],
    'without' => ['heading_style', 'image_ratio', 'motion_stagger'],
    'website_only' => ['text_columns' => 'the_app_keeps_the_text_in_one_column', 'width' => 'the_app_keeps_words_off_the_edge_of_a_phone_so_full_is_not_drawn_there'],
    'schema' => [
        'content' => ['type' => 'richtext', 'label' => 'content', 'default' => ''],
        'text_columns' => ['type' => 'select', 'label' => 'text_columns', 'default' => 'one', 'options' => ['one', 'two']],
        'text_size' => ['type' => 'select', 'label' => 'text_size', 'default' => 'normal', 'options' => ['small', 'normal', 'large']],
        'fold_after' => ['type' => 'number', 'label' => 'fold_after', 'default' => 0, 'min' => 0, 'max' => 30, 'hint' => 'lines_that_are_seen_before_a_read_more_button_none_shows_all_of_it'],
        ...SharedFields::BUTTON,
    ],
];
