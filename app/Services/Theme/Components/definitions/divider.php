<?php

return [
    'order' => 375, 'category' => 'layout', 'performance' => 'light', 'accessibility' => [],
    'app' => ['version' => 1, 'engine' => 2],
    'preview' => 'spacer', 'label' => 'divider', 'pages' => ['home'], 'hint' => 'a_quiet_line_between_two_sections',
    'without' => ['heading_style', 'image_ratio', 'motion_stagger'],
    'schema' => [
        'style' => ['type' => 'select', 'label' => 'display_style', 'default' => 'line', 'options' => ['line', 'dashed', 'dots', 'ornament']],
        'thickness' => ['type' => 'number', 'label' => 'thickness', 'default' => 1, 'min' => 1, 'max' => 8],
        'length' => ['type' => 'number', 'label' => 'length_percent', 'default' => 100, 'min' => 10, 'max' => 100, 'step' => 5],
        'tone' => ['type' => 'select', 'label' => 'colour', 'default' => 'border', 'options' => ['border', 'accent', 'text']],
    ],
];
