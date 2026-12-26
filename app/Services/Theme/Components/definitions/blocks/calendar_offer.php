<?php

use App\Services\Theme\Components\SharedFields;

return [
    'order' => 137,
    'label' => 'offer_with_dates', 'title_key' => 'title', 'image_key' => 'image',
    'schema' => [
        'image' => SharedFields::PICTURE,
        'title' => ['type' => 'text', 'label' => 'title', 'default' => ''],
        'body' => ['type' => 'textarea', 'label' => 'body_text', 'default' => ''],
        'starts_on' => ['type' => 'datetime', 'label' => 'starts_on', 'default' => null, 'hint' => 'in_the_time_of_the_shop'],
        'ends_on' => ['type' => 'datetime', 'label' => 'ends_on', 'default' => null, 'hint' => 'in_the_time_of_the_shop'],
        ...SharedFields::BUTTON,
        'background' => ['type' => 'color', 'label' => 'panel_background', 'default' => null, 'hint' => 'the_words_stand_on_this_colour_and_choose_a_light_or_a_dark_ink_for_it'],
        ...SharedFields::PICTURE_OF_A_CARD,
    ],
];
