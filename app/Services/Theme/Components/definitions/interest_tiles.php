<?php

return [
    'order' => 200, 'category' => 'categories', 'performance' => 'light', 'accessibility' => ['describe_pictures', 'text_on_picture'],
    'app' => ['version' => 1, 'engine' => 1],
    'preview' => 'mosaic', 'label' => 'shop_by_interest', 'pages' => ['home'],
    'blocks' => ['interest'],
    'hint' => 'large_tiles_that_lead_to_a_ready_made_filtered_page_skin_type_concern_routine',
    'picture' => [['when' => ['style' => ['circles']], 'size' => [400, 400], 'least' => [200, 200]], ['when' => ['style' => ['rail']], 'as' => 'card'], 'tile'],
    'without' => ['image_ratio'],
    'schema' => [
        'eyebrow' => ['type' => 'text',   'label' => 'eyebrow', 'default' => ''],
        'title'   => ['type' => 'text',   'label' => 'title', 'default' => ''],
        'style'   => ['type' => 'select', 'label' => 'display_style', 'default' => 'tiles',
                      'options' => ['tiles', 'circles', 'rail']],
        'arrangement' => ['type' => 'select', 'label' => 'arrangement', 'default' => 'wrap', 'options' => ['wrap', 'rail', 'two_rows'],
                          'hint' => 'one_row_or_two_that_are_swiped_together_the_app_always_swipes', 'depends_on' => ['style' => ['circles']]],
        'columns' => ['type' => 'number', 'label' => 'columns', 'default' => 3, 'min' => 1, 'max' => 8, 'responsive' => true, 'depends_on' => ['style' => ['tiles']]],
        'gap'     => ['type' => 'number', 'label' => 'gap', 'default' => 16, 'min' => 0, 'max' => 64, 'step' => 2, 'depends_on' => ['style' => ['tiles']]],
        'height'  => ['type' => 'number', 'label' => 'tile_height', 'default' => 260, 'min' => 120, 'max' => 900, 'step' => 10, 'responsive' => true, 'depends_on' => ['style' => ['tiles', 'rail']]],
    ],
];
