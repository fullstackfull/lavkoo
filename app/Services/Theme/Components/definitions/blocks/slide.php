<?php

use App\Services\Theme\Components\SharedFields;

return [
    'order' => 10,
    'label' => 'hero_slide', 'title_key' => 'title', 'image_key' => 'image',
    'website_only' => ['text_color' => 'the_app_writes_on_a_pane_in_the_ink_that_reads_best_on_it'],
    'schema' => [
        'banner_id'    => ['type' => 'banner', 'label' => 'linked_dashboard_banner', 'default' => null],
        'image'        => ['type' => 'image',  'label' => 'image', 'default' => '', 'versions' => true],
        // Extra frames for the SAME slide, crossfading in place.
        'image_2'      => ['type' => 'image',  'label' => 'second_image_optional', 'default' => ''],
        'image_3'      => ['type' => 'image',  'label' => 'third_image_optional', 'default' => ''],
        'eyebrow'      => ['type' => 'text',   'label' => 'eyebrow', 'default' => ''],
        'title'        => ['type' => 'text',   'label' => 'title', 'default' => ''],
        'subtitle'     => ['type' => 'textarea', 'label' => 'subtitle', 'default' => ''],
        'link'         => ['type' => 'link',   'label' => 'link', 'default' => ''],
        'button_text'  => ['type' => 'text',   'label' => 'button_text', 'default' => ''],
        'second_link'        => ['type' => 'link', 'label' => 'second_link', 'default' => ''],
        'second_button_text' => ['type' => 'text', 'label' => 'second_button_text', 'default' => ''],
        'align'        => ['type' => 'select', 'label' => 'content_position', 'default' => 'start',
                           'options' => ['start', 'center', 'end']],
        'text_color'   => ['type' => 'color',  'label' => 'text_color', 'default' => '#ffffff', 'hint' => 'on_the_website_it_counts_where_the_words_stand_on_the_picture_immersive_or_fullscreen'],
        'overlay'      => ['type' => 'number', 'label' => 'overlay_opacity', 'default' => 35, 'min' => 0, 'max' => 100, 'step' => 5, 'hint' => 'on_the_website_it_counts_where_the_words_stand_on_the_picture_immersive_or_fullscreen'],
        ...SharedFields::PICTURE_OF_A_CARD,
    ],
];
