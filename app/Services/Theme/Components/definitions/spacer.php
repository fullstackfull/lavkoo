<?php

return [
    'order' => 380, 'category' => 'layout', 'performance' => 'light', 'accessibility' => [],
    'app' => ['version' => 1, 'engine' => 1],
    'preview' => 'spacer', 'label' => 'spacer', 'pages' => ['home'], 'hint' => 'empty_vertical_space_between_sections',
    'without' => ['heading_style', 'image_ratio', 'section_motion', 'motion_direction', 'motion_intensity', 'motion_duration', 'motion_delay', 'motion_easing', 'motion_trigger', 'motion_repeat', 'motion_stagger'],
    'website_only' => array_fill_keys(['padding_top', 'padding_bottom', 'width', 'section_scheme', 'frame', 'frame_radius', 'frame_border', 'frame_shadow', 'section_glass'], 'the_app_leaves_only_the_height_that_was_chosen'),
    'schema' => ['height' => ['type' => 'number', 'label' => 'height', 'default' => 40, 'min' => 0, 'max' => 400, 'step' => 4, 'responsive' => true]],
];
