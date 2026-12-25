<?php

use App\Services\Theme\Components\SharedFields;

return [
    'order' => 320, 'category' => 'content', 'performance' => 'light', 'accessibility' => ['needs_heading'],
    'app' => ['version' => 1, 'engine' => 2],
    'picture' => [['when' => ['style' => ['card']], 'as' => 'tile', 'ratio' => '3:2'], 'tile'],
    'preview' => 'columns', 'label' => 'content_columns', 'pages' => ['home'], 'blocks' => ['column'], 'hint' => 'two_three_or_four_columns_of_words_and_pictures',
    'needs' => ['blocks' => ['title', 'body', 'image']],
    'schema' => [
        'title' => ['type' => 'text', 'label' => 'title', 'default' => ''],
        'style' => ['type' => 'select', 'label' => 'display_style', 'default' => 'plain', 'options' => ['plain', 'card', 'line']],
        'columns' => ['type' => 'number', 'label' => 'columns', 'default' => 3, 'min' => 1, 'max' => 4, 'responsive' => true],
        'gap' => SharedFields::GAP,
        'vertical' => ['type' => 'select', 'label' => 'vertical_position', 'default' => 'top', 'options' => ['top', 'middle', 'stretch']],
        ...SharedFields::PICTURES_OF_A_SECTION,
    ],
];
