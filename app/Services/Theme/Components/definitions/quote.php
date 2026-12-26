<?php

use App\Services\Theme\Components\SharedFields;

return [
    'order' => 285, 'category' => 'content', 'performance' => 'light', 'accessibility' => ['keep_it_short'],
    'app' => ['version' => 1, 'engine' => 3],
    'preview' => 'quotes', 'label' => 'quote', 'pages' => ['home'], 'hint' => 'a_sentence_you_write_yourself_with_the_name_of_who_said_it',
    'needs' => ['every' => ['words', 'name']],
    'without' => ['motion_stagger', 'heading_style', 'image_ratio'],
    'picture' => ['size' => [400, 400], 'least' => [200, 200]],
    'schema' => [
        'words' => ['type' => 'textarea', 'label' => 'what_was_said', 'default' => '', 'hint' => 'only_what_the_person_really_said_customer_reviews_have_a_section_of_their_own'],
        'name' => ['type' => 'text', 'label' => 'who_said_it', 'default' => ''],
        'role' => ['type' => 'text', 'label' => 'who_they_are', 'default' => '', 'hint' => 'their_work_or_their_part_in_the_shop'],
        'image' => ['label' => 'portrait'] + SharedFields::PICTURE,
        'image_alt' => SharedFields::DESCRIPTION,
        'style' => ['type' => 'select', 'label' => 'display_style', 'default' => 'band', 'options' => ['band', 'plain']],
        'band_color' => ['type' => 'color', 'label' => 'panel_background', 'default' => null, 'hint' => 'the_words_stand_on_this_colour_and_choose_a_light_or_a_dark_ink_for_it', 'depends_on' => ['style' => ['band']]],
        'size' => ['type' => 'select', 'label' => 'text_size', 'default' => 'normal', 'options' => ['small', 'normal', 'large']],
    ],
];
