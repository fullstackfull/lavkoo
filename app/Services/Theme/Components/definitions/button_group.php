<?php

use App\Services\Theme\Components\SharedFields;

return [
    'order' => 368, 'category' => 'layout', 'performance' => 'light', 'accessibility' => ['keep_it_short'],
    'app' => ['version' => 1, 'engine' => 2],
    'preview' => 'chips', 'label' => 'button_group', 'pages' => ['home'], 'blocks' => ['button'], 'hint' => 'one_button_or_several_beside_each_other',
    'needs' => ['blocks' => ['title']],
    'schema' => [
        'arrangement' => ['type' => 'select', 'label' => 'arrangement', 'default' => 'row', 'options' => ['row', 'stack', 'fill']],
        'size' => ['type' => 'select', 'label' => 'size', 'default' => 'medium', 'options' => ['small', 'medium', 'large']],
        'gap' => SharedFields::GAP,
    ],
];
