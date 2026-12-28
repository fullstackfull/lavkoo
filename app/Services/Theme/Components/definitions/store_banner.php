<?php

use App\Services\Theme\Components\SharedFields;
use App\Services\Theme\SectionRegistry;

// The bridge to the dashboard's own Banners CRUD: whatever is published there for the
// chosen banner type renders here, in the layout the merchant picks. Adding a banner in
// Promotion -> Banners is therefore immediately visible on the themed home page.
return [
    'order' => 90, 'category' => 'hero', 'performance' => 'medium', 'accessibility' => ['text_on_picture', 'moves_by_itself'],
    'app' => ['version' => 1, 'engine' => 1],
    'preview' => 'hero', 'label' => 'banners_from_dashboard', 'pages' => ['home'], 'hint' => 'shows_banners_you_created_in_promotion_banners',
    'without' => ['image_ratio', 'motion_stagger'],
    'website_only' => ['width' => 'the_slideshow_reaches_both_edges_of_a_phone_whatever_is_chosen'],
    'schema' => [
        'banner_type' => ['type' => 'select', 'label' => 'banner_type', 'default' => 'Main Banner',
                          'options' => SectionRegistry::STORE_BANNER_TYPES],
        'layout'      => ['type' => 'select', 'label' => 'display_style', 'default' => 'carousel',
                          'options' => ['carousel', 'grid', 'mosaic', 'strip', 'split', 'swipe']],
        'title'       => ['type' => 'text',   'label' => 'title', 'default' => ''],
        'subtitle'    => ['type' => 'text',   'label' => 'subtitle', 'default' => ''],
        'limit'       => ['type' => 'number', 'label' => 'max_items', 'default' => 6, 'min' => 1, 'max' => 24, 'depends_on' => ['layout' => ['carousel', 'grid', 'mosaic', 'split', 'swipe']]],
        'columns'     => ['type' => 'number', 'label' => 'columns', 'default' => 3, 'min' => 1, 'max' => 8, 'responsive' => true, 'depends_on' => ['layout' => ['grid']]],
        'height'      => ['type' => 'number', 'label' => 'height', 'default' => 420, 'min' => 120, 'max' => 900, 'step' => 10, 'responsive' => true, 'depends_on' => ['layout' => ['carousel', 'mosaic', 'strip', 'split', 'swipe']]],
        'gap'         => ['type' => 'number', 'label' => 'gap', 'default' => 16, 'min' => 0, 'max' => 64, 'step' => 2, 'depends_on' => ['layout' => ['grid', 'mosaic', 'split', 'swipe']]],
        ...SharedFields::PICTURES_OF_A_SECTION,
    ],
];
