<?php

return [
    'order' => 245,
    'label' => 'area',
    'website_only' => ['share' => 'the_app_draws_every_area_as_one_card', 'padding' => 'the_app_draws_every_area_as_one_card', 'alignment' => 'the_app_draws_every_area_as_one_card', 'vertical' => 'the_app_draws_every_area_as_one_card'],
    'schema' => [
        'share' => ['type' => 'number', 'label' => 'share_of_the_width', 'default' => 1, 'min' => 1, 'max' => 3, 'hint' => 'an_area_of_two_is_twice_as_wide_as_an_area_of_one'],
        'background' => ['type' => 'color', 'label' => 'background', 'default' => null, 'hint' => 'the_words_stand_on_this_colour_and_choose_a_light_or_a_dark_ink_for_it'],
        'padding' => ['type' => 'number', 'label' => 'space_inside', 'default' => 0, 'min' => 0, 'max' => 64, 'step' => 4],
        'alignment' => ['type' => 'select', 'label' => 'alignment', 'default' => 'section', 'options' => ['section', 'start', 'center', 'end']],
        'vertical' => ['type' => 'select', 'label' => 'vertical_position', 'default' => 'top', 'options' => ['top', 'middle', 'bottom']],
    ],
];
