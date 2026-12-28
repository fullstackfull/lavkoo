<?php

use App\Services\Theme\Components\SharedFields;

return [
    'order' => 70, 'category' => 'hero', 'performance' => 'medium', 'accessibility' => ['describe_pictures', 'text_on_picture', 'moves_by_itself'],
    'app' => ['version' => 1, 'engine' => 1],
    'preview' => 'mosaic', 'label' => 'banner_mosaic', 'pages' => ['home'], 'blocks' => ['mosaic_tile'], 'hint' => 'asymmetric_grid_one_large_tile_beside_smaller_ones',
    'website_only' => ['layout_lock' => 'the_app_arranges_the_tiles_for_a_phone_even_when_this_is_on'],
    'picture' => 'mosaic',
    'without' => ['image_ratio'],
    'schema' => [
        'height' => ['type' => 'number', 'label' => 'row_height', 'default' => 240, 'min' => 100, 'max' => 600, 'step' => 10, 'responsive' => true],
        'gap'    => ['type' => 'number', 'label' => 'gap', 'default' => 16, 'min' => 0, 'max' => 64, 'step' => 2],
        // Locked = the composition never reflows: four columns on every screen, tiles
        // scaling with the container like one picture, instead of collapsing to two
        // columns on phones and stretching on wide monitors.
        'layout_lock' => ['type' => 'boolean', 'label' => 'lock_layout_on_all_screen_sizes', 'default' => false, 'depends_on' => ['display' => ['grid']]],
        // grid = the asymmetric wall above. swipe = ONE horizontally swipeable row —
        // small squares side by side that scroll, in the merchant's words. Squares
        // over a rectangle strip = a swipe section stacked above a grid/strip one.
        'display'     => ['type' => 'select', 'label' => 'display_mode', 'default' => 'grid',
                          'options' => ['grid', 'swipe']],
        'words_place' => ['type' => 'select', 'label' => 'words_of_the_pictures', 'default' => 'over', 'options' => ['over', 'below'], 'hint' => 'under_the_picture_they_take_the_colour_of_the_page'],
        // How long each frame of a multi-image tile holds before crossfading.
        'rotate_ms'   => ['type' => 'number', 'label' => 'image_rotate_interval_ms', 'default' => 4000, 'min' => 1500, 'max' => 15000, 'step' => 500, 'hint' => 'for_cards_with_more_than_one_picture'],
        ...SharedFields::PICTURES_OF_A_SECTION,
    ],
];
