<?php

use App\Services\Theme\Components\SharedFields;

return [
    'order' => 200,
    'label' => 'sign_on_products', 'title_key' => 'text', 'image_key' => 'image',
    'schema' => [
        'text' => ['type' => 'text', 'label' => 'text', 'default' => '', 'hint' => 'a_sign_only_informs_the_shop_must_really_honour_it'],
        'tone' => ['type' => 'select', 'label' => 'colour', 'default' => 'brand_colour', 'options' => ['brand_colour', 'accent', 'highlight', 'light']],
        'product_ids' => ['type' => 'resource', 'label' => 'choose_products', 'default' => null, 'resource' => 'product', 'multiple' => true, 'hint' => 'a_sign_shows_on_what_you_pick_here_and_on_nothing_else'],
        'brand_ids' => ['type' => 'resource', 'label' => 'choose_brands', 'default' => null, 'resource' => 'brand', 'multiple' => true, 'only_picked' => true],
        'category_ids' => ['type' => 'resource', 'label' => 'choose_categories', 'default' => null, 'resource' => 'category', 'multiple' => true, 'only_picked' => true],
        'image' => SharedFields::PICTURE,
        'image_alt' => SharedFields::DESCRIPTION,
        'body' => ['type' => 'textarea', 'label' => 'sign_terms', 'default' => ''],
        ...SharedFields::BUTTON,
        'starts_on' => ['type' => 'datetime', 'label' => 'starts_on', 'default' => null, 'hint' => 'in_the_time_of_the_shop'],
        'ends_on' => ['type' => 'datetime', 'label' => 'ends_on', 'default' => null, 'hint' => 'in_the_time_of_the_shop'],
    ],
];
