<?php

use App\Services\Theme\Components\SharedFields;

return [
    'order' => 80,
    'label' => 'story', 'title_key' => 'title', 'image_key' => 'image',
    'schema' => [
        'image'      => ['type' => 'image', 'label' => 'cover_image', 'default' => '', 'versions' => true],
        'video'      => ['type' => 'video', 'label' => 'film_of_the_story', 'default' => '', 'any_address' => true, 'hint' => 'optional_it_opens_in_place_of_the_picture', 'film' => 'story_film'],
        'image_alt'  => SharedFields::DESCRIPTION,
        'title'      => ['type' => 'text',  'label' => 'title', 'default' => ''],
        'link'       => ['type' => 'link',  'label' => 'link', 'default' => ''],
        'button_text'=> ['type' => 'text',  'label' => 'button_text', 'default' => ''],
    ],
];
