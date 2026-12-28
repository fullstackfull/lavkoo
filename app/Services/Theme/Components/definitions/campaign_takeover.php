<?php

use App\Services\Theme\Components\SharedFields;

return [
    'order' => 22, 'category' => 'hero', 'performance' => 'medium', 'accessibility' => ['describe_pictures', 'text_on_picture'],
    'app' => ['version' => 1, 'engine' => 3],
    'picture' => ['size' => [1920, 1080], 'phone' => [1080, 1920]],
    'preview' => 'takeover', 'label' => 'campaign_takeover', 'pages' => ['home'], 'hint' => 'one_campaign_fills_the_screen_with_its_picture_its_words_and_its_clock',
    'needs' => ['settings' => ['title', 'image'], 'until' => 'ends_on'],
    'without' => ['image_ratio', 'motion_stagger'],
    'schema' => [
        ...SharedFields::HEADING,
        'image' => SharedFields::PICTURE,
        'image_alt' => SharedFields::DESCRIPTION,
        ...SharedFields::BUTTON,
        'second_link' => ['type' => 'link', 'label' => 'second_link', 'default' => ''],
        'second_button_text' => ['type' => 'text', 'label' => 'second_button_text', 'default' => ''],
        'ends_on' => ['type' => 'datetime', 'label' => 'ends_on', 'default' => null, 'hint' => 'in_the_time_of_the_shop'],
        'when_over' => ['type' => 'select', 'label' => 'when_the_time_is_over', 'default' => 'hide', 'options' => ['hide', 'keep']],
        'style' => ['type' => 'select', 'label' => 'display_style', 'default' => 'glass', 'options' => ['glass', 'open', 'panel']],
        'place' => ['type' => 'select', 'label' => 'content_position', 'default' => 'start', 'options' => ['start', 'center', 'end']],
        'screen_share' => ['type' => 'number', 'label' => 'share_of_the_screen_height', 'default' => 86, 'min' => 50, 'max' => 100, 'step' => 2],
        'overlay' => ['type' => 'number', 'label' => 'overlay_opacity', 'default' => 20, 'min' => 0, 'max' => 90, 'step' => 5],
        ...SharedFields::PICTURES_OF_A_SECTION,
    ],
];
