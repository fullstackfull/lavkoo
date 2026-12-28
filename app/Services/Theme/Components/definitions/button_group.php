<?php

use App\Services\Theme\Components\SharedFields;

return [
    'order' => 368, 'category' => 'layout', 'performance' => 'light', 'accessibility' => ['keep_it_short'],
    'app' => ['version' => 1, 'engine' => 2],
    'preview' => 'chips', 'label' => 'button_group', 'pages' => ['home'], 'blocks' => ['button'], 'hint' => 'one_button_or_several_beside_each_other',
    'needs' => ['blocks' => ['title']],
    'website_only' => ['width' => 'the_app_keeps_words_off_the_edge_of_a_phone_so_full_is_not_drawn_there'],
    'without' => ['heading_style', 'image_ratio'],
    'schema' => [
        'arrangement' => ['type' => 'select', 'label' => 'arrangement', 'default' => 'row', 'options' => ['row', 'stack', 'fill', 'swipe']],
        'size' => ['type' => 'select', 'label' => 'size', 'default' => 'medium', 'options' => ['small', 'medium', 'large']],
        'gap' => SharedFields::GAP,
    ],
];
