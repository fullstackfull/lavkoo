<?php

use App\Services\Theme\Components\SharedFields;

return [
    'order' => 365, 'category' => 'layout', 'performance' => 'light', 'accessibility' => ['needs_heading'],
    'app' => ['version' => 1, 'engine' => 2],
    'preview' => 'text', 'label' => 'section_heading', 'pages' => ['home'], 'hint' => 'a_title_of_its_own_above_the_sections_that_follow',
    'needs' => ['settings' => ['title', 'subtitle']],
    'without' => ['motion_stagger'],
    'schema' => [
        ...SharedFields::HEADING,
        'size' => ['type' => 'select', 'label' => 'size', 'default' => 'large', 'options' => ['medium', 'large', 'display']],
        'ornament' => ['type' => 'select', 'label' => 'ornament', 'default' => 'none', 'options' => ['none', 'line', 'dot']],
        ...SharedFields::BUTTON,
    ],
];
