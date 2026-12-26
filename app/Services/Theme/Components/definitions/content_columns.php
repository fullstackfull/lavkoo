<?php

use App\Services\Theme\Components\SharedFields;

return [
    'order' => 320, 'category' => 'content', 'performance' => 'light', 'accessibility' => ['needs_heading'],
    'app' => ['version' => 1, 'engine' => 2],
    'picture' => [['when' => ['style' => ['card']], 'as' => 'tile', 'ratio' => '3:2'], ['when' => ['arrangement' => ['rail']], 'as' => 'tile', 'ratio' => '3:2'], 'tile'],
    'preview' => 'columns', 'label' => 'content_columns', 'pages' => ['home'], 'blocks' => ['column'], 'hint' => 'columns_or_a_strip_of_cards_with_words_pictures_and_a_colour_each',
    'needs' => ['blocks' => ['title', 'body', 'image']],
    'schema' => [
        'title' => ['type' => 'text', 'label' => 'title', 'default' => ''],
        'style' => ['type' => 'select', 'label' => 'display_style', 'default' => 'plain', 'options' => ['plain', 'card', 'line']],
        'arrangement' => ['type' => 'select', 'label' => 'arrangement', 'default' => 'grid', 'options' => ['grid', 'rail'], 'hint' => 'in_a_strip_the_number_of_columns_is_how_many_cards_are_seen_at_once'],
        'columns' => ['type' => 'number', 'label' => 'columns', 'default' => 3, 'min' => 1, 'max' => 4, 'responsive' => true],
        'gap' => SharedFields::GAP,
        'vertical' => ['type' => 'select', 'label' => 'vertical_position', 'default' => 'top', 'options' => ['top', 'middle', 'stretch'], 'depends_on' => ['arrangement' => ['grid']]],
        ...SharedFields::PICTURES_OF_A_SECTION,
    ],
];
