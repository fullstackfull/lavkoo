<?php

use App\Services\Theme\Components\SharedFields;

return [
    'order' => 24, 'category' => 'hero', 'performance' => 'light', 'accessibility' => ['keep_it_short'],
    'app' => 'the_app_does_not_know_this_component_yet',
    'preview' => 'floating', 'label' => 'floating_strip', 'pages' => ['home'], 'hint' => 'a_short_offer_that_floats_over_the_page_and_can_be_closed',
    'needs' => ['settings' => ['text'], 'until' => 'ends_on'],
    'without' => ['padding_top', 'padding_bottom', 'width', 'alignment', 'heading_style', 'background', 'section_scheme', 'section_glass', 'image_ratio', 'frame', 'frame_radius', 'frame_border', 'frame_shadow',
        'section_motion', 'motion_direction', 'motion_intensity', 'motion_duration', 'motion_delay', 'motion_easing', 'motion_trigger', 'motion_repeat', 'motion_stagger'],
    'schema' => [
        'text' => ['type' => 'text', 'label' => 'text', 'default' => ''],
        'detail' => ['type' => 'text', 'label' => 'second_line', 'default' => ''],
        'image' => SharedFields::PICTURE,
        ...SharedFields::BUTTON,
        'ends_on' => ['type' => 'datetime', 'label' => 'ends_on', 'default' => null, 'hint' => 'in_the_time_of_the_shop'],
        'style' => ['type' => 'select', 'label' => 'display_style', 'default' => 'glass', 'options' => ['glass', 'solid', 'light']],
        'place' => ['type' => 'select', 'label' => 'content_position', 'default' => 'center', 'options' => ['start', 'center', 'end']],
        'after_seconds' => ['type' => 'number', 'label' => 'appears_after_seconds', 'default' => 3, 'min' => 0, 'max' => 60],
        'closed_for_days' => ['type' => 'number', 'label' => 'stays_closed_for_days', 'default' => 7, 'min' => 1, 'max' => 60, 'hint' => 'whoever_closes_it_does_not_see_it_again_until_then'],
    ],
];
