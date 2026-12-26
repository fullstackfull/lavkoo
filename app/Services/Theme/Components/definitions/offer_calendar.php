<?php

use App\Services\Theme\Components\SharedFields;

return [
    'order' => 137, 'category' => 'commerce', 'performance' => 'light', 'accessibility' => ['needs_heading', 'keep_it_short'],
    'app' => ['version' => 1, 'engine' => 3],
    'picture' => ['as' => 'tile', 'ratio' => '3:2'],
    'preview' => 'columns', 'label' => 'offer_calendar', 'pages' => ['home'], 'blocks' => ['calendar_offer'], 'hint' => 'your_offers_with_their_dates_the_page_says_by_itself_what_is_on_and_what_is_coming',
    'needs' => ['blocks' => ['title', 'body', 'image']],
    'schema' => [
        ...SharedFields::HEADING,
        'show_over' => ['type' => 'boolean', 'label' => 'also_show_offers_that_are_over', 'default' => false],
        'sort_by' => ['type' => 'select', 'label' => 'order_of_the_offers', 'default' => 'date', 'options' => ['date', 'as_written']],
        'columns' => ['type' => 'number', 'label' => 'columns', 'default' => 3, 'min' => 1, 'max' => 4, 'responsive' => true, 'hint' => 'on_a_phone_they_are_a_row_that_is_swiped'],
        'gap' => SharedFields::GAP,
        ...SharedFields::PICTURES_OF_A_SECTION,
    ],
];
