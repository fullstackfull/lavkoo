<?php

use App\Services\Theme\Components\SharedFields;

return [
    'order' => 135, 'category' => 'commerce', 'performance' => 'light', 'accessibility' => ['needs_heading', 'keep_it_short'],
    'app' => ['version' => 1, 'engine' => 2],
    'preview' => 'countdown', 'label' => 'countdown', 'pages' => ['home'], 'hint' => 'counts_down_to_a_moment_you_choose',
    'needs' => ['settings' => ['ends_on'], 'until' => 'ends_on'],
    'without' => ['image_ratio', 'motion_stagger'],
    'schema' => [
        ...SharedFields::HEADING,
        'ends_on' => ['type' => 'datetime', 'label' => 'ends_on', 'default' => null, 'hint' => 'in_the_time_of_the_shop'],
        ...SharedFields::BUTTON,
        'style' => ['type' => 'select', 'label' => 'display_style', 'default' => 'strip', 'options' => ['strip', 'card', 'plain']],
        'show_seconds' => ['type' => 'boolean', 'label' => 'show_seconds', 'default' => true],
        'when_over' => ['type' => 'select', 'label' => 'when_the_time_is_over', 'default' => 'hide', 'options' => ['hide', 'message']],
        'over_text' => ['type' => 'text', 'label' => 'message_after_the_end', 'default' => '', 'depends_on' => ['when_over' => ['message']]],
    ],
];
