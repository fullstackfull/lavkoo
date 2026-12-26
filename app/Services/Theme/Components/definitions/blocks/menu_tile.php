<?php

use App\Services\Theme\Components\SharedFields;

return [
    'order' => 220,
    'label' => 'picture_beside_a_department', 'title_key' => 'title', 'image_key' => 'image',
    'schema' => [
        'category_id' => ['type' => 'resource', 'label' => 'choose_the_department', 'default' => null, 'resource' => 'category', 'hint' => 'up_to_three_pictures_stand_by_a_department_in_the_wide_menu'],
        'image' => SharedFields::PICTURE,
        'image_alt' => SharedFields::DESCRIPTION,
        'title' => ['type' => 'text', 'label' => 'title', 'default' => ''],
        'link' => ['hint' => 'empty_leads_to_the_department_itself'] + SharedFields::BUTTON['link'],
    ],
];
