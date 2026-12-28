<?php

use App\Services\Theme\Components\SharedFields;

return [
    'order' => 25, 'category' => 'hero', 'performance' => 'heavy', 'accessibility' => ['describe_pictures', 'text_on_picture', 'moves_by_itself'],
    'app' => ['version' => 1, 'engine' => 2],
    'preview' => 'hero', 'label' => 'video_banner', 'pages' => ['home'], 'hint' => 'a_film_across_the_page_with_words_over_it',
    'needs' => ['settings' => ['video', 'image']],
    'without' => ['image_ratio', 'motion_stagger'],
    'schema' => [
        'video' => ['type' => 'video', 'label' => 'video_file', 'default' => null, 'hint' => 'an_mp4_or_webm_file_without_sound_a_few_megabytes_at_most', 'film' => 'theme_film'],
        'image' => ['label' => 'still_picture', 'hint' => 'shown_while_the_film_loads_and_to_those_who_asked_for_less_movement'] + SharedFields::PICTURE,
        'image_alt' => SharedFields::DESCRIPTION,
        ...SharedFields::HEADING,
        ...SharedFields::BUTTON,
        'height' => ['type' => 'number', 'label' => 'height', 'default' => 520, 'min' => 200, 'max' => 900, 'step' => 10, 'responsive' => true],
        'content_position' => ['type' => 'select', 'label' => 'content_position', 'default' => 'start', 'options' => ['start', 'center', 'end']],
        'overlay' => ['type' => 'number', 'label' => 'overlay_opacity', 'default' => 65, 'min' => 0, 'max' => 90, 'step' => 5],
        'autoplay' => ['type' => 'boolean', 'label' => 'autoplay', 'default' => true],
        'loop' => ['type' => 'boolean', 'label' => 'start_again_when_it_ends', 'default' => true],
        ...SharedFields::PICTURES_OF_A_SECTION,
    ],
];
