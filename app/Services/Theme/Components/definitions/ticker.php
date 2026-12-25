<?php

return [
    'order' => 12, 'category' => 'content', 'performance' => 'light', 'accessibility' => ['moves_by_itself', 'keep_it_short'],
    'app' => 'the_app_does_not_know_this_component_yet',
    'preview' => 'marquee', 'label' => 'running_messages', 'pages' => ['home', 'header'], 'blocks' => ['message'], 'hint' => 'short_messages_that_run_across_the_page_and_stop_under_the_pointer',
    'needs' => ['blocks' => ['text']],
    'without' => ['heading_style', 'image_ratio', 'motion_stagger'],
    'schema' => [
        'style' => ['type' => 'select', 'label' => 'display_style', 'default' => 'solid', 'options' => ['solid', 'light', 'plain']],
        'size' => ['type' => 'select', 'label' => 'text_size', 'default' => 'small', 'options' => ['small', 'medium', 'large']],
        'separator' => ['type' => 'select', 'label' => 'between_messages', 'default' => 'dot', 'options' => ['dot', 'line', 'star', 'none']],
        'seconds' => ['type' => 'number', 'label' => 'seconds_for_one_round', 'default' => 40, 'min' => 10, 'max' => 120, 'step' => 5],
        'reverse' => ['type' => 'boolean', 'label' => 'runs_the_other_way', 'default' => false],
    ],
];
