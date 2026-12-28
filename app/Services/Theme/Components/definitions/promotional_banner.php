<?php

use App\Services\Theme\Components\SharedFields;

return [
    'order' => 50, 'category' => 'hero', 'performance' => 'medium', 'accessibility' => ['describe_pictures', 'text_on_picture'],
    'app' => ['version' => 1, 'engine' => 1],
    'preview' => 'tiles', 'label' => 'promotional_banner', 'pages' => ['home'], 'blocks' => ['banner'], 'hint' => 'equal_banner_tiles_side_by_side',
    'website_only' => ['style' => 'rail_looks_the_same_as_grid_in_the_app_which_shows_the_tiles_in_a_swiped_row_already', 'ratio' => 'the_app_keeps_the_pictures_of_a_row_at_one_height_so_auto_is_not_drawn_there'],
    'picture' => [['when' => ['style' => ['rail', 'swipe']], 'as' => 'card'], 'tile'],
    'without' => ['heading_style'],
    'schema' => [
        'style'    => ['type' => 'select',  'label' => 'display_style', 'default' => 'tiles',
                       'options' => ['tiles', 'rail', 'overlap', 'swipe']],
        'columns'  => ['type' => 'number', 'label' => 'columns', 'default' => 2, 'min' => 1, 'max' => 8, 'responsive' => true, 'depends_on' => ['style' => ['tiles', 'overlap']]],
        'gap'      => ['type' => 'number', 'label' => 'gap', 'default' => 24, 'min' => 0, 'max' => 64, 'step' => 2, 'depends_on' => ['style' => ['tiles', 'overlap', 'swipe']]],
        'ratio'    => ['type' => 'select',  'label' => 'image_ratio', 'default' => 'wide',
                       'options' => ['wide', 'square', 'portrait', 'auto'], 'depends_on' => ['style' => ['tiles', 'rail', 'overlap']]],
        'overlay'  => ['type' => 'boolean', 'label' => 'show_text_overlay', 'default' => true],
        'height'    => ['type' => 'number', 'label' => 'swipe_row_height', 'default' => 240, 'min' => 120, 'max' => 900, 'step' => 10,
                        'depends_on' => ['style' => ['swipe']]],
        'rotate_ms' => ['type' => 'number', 'label' => 'image_rotate_interval_ms', 'default' => 4000, 'min' => 1500, 'max' => 15000, 'step' => 500, 'hint' => 'for_cards_with_more_than_one_picture'],
        ...SharedFields::PICTURES_OF_A_SECTION,
    ],
];
