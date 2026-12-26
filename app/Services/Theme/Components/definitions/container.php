<?php

use App\Services\Theme\Components\SharedFields;

return [
    'order' => 322, 'category' => 'layout', 'performance' => 'light', 'accessibility' => ['needs_heading', 'describe_pictures'],
    'app' => ['version' => 1, 'engine' => 2, 'as' => 'content_columns'],
    'picture' => 'half',
    'preview' => 'split', 'label' => 'container', 'pages' => ['home'], 'blocks' => ['area', 'text', 'picture', 'usp', 'button'], 'block_labels' => ['text' => 'heading_and_words', 'usp' => 'line_of_a_list'], 'starts_with' => ['area', 'area'],
    'hint' => 'two_to_four_areas_side_by_side_each_with_words_pictures_buttons_and_a_short_list',
    'needs' => ['blocks' => ['title', 'content', 'image']],
    'website_only' => ['style' => 'the_app_draws_every_area_as_one_card'],
    'schema' => [
        ...SharedFields::HEADING,
        'style' => ['type' => 'select', 'label' => 'display_style', 'default' => 'plain', 'options' => ['plain', 'card']],
        'on_a_phone' => ['type' => 'select', 'label' => 'on_a_phone', 'default' => 'stack', 'options' => ['stack', 'two']],
        'gap' => SharedFields::GAP,
        ...SharedFields::PICTURES_OF_A_SECTION,
    ],
];
