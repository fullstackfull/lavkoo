<?php

use App\Services\Theme\Components\SharedFields;

$isPictured = ['phone_departments' => ['side_and_pictures']];

return [
    'order' => 16, 'category' => 'layout', 'performance' => 'light', 'accessibility' => ['keep_it_short', 'describe_pictures'],
    'app' => 'the_app_draws_its_own_navigation_chrome',
    'preview' => 'columns', 'label' => 'main_menu', 'pages' => ['header'], 'blocks' => ['menu_link', 'menu_tile'], 'hint' => 'links_and_pictures_of_your_own_in_the_menu_of_the_website_and_how_its_departments_open',
    'without' => ['background'],
    'picture' => ['size' => [900, 360], 'least' => [450, 180]],
    'schema' => [
        'phone_departments' => ['type' => 'select', 'label' => 'departments_in_the_phone_menu', 'default' => 'as_a_list', 'options' => ['as_a_list', 'side_and_pictures'], 'hint' => 'the_pictures_are_those_of_your_departments_and_the_app_has_its_own_screen_for_them'],
        'image' => ['label' => 'campaign_picture_over_the_departments', 'depends_on' => $isPictured] + SharedFields::PICTURE,
        'image_alt' => ['depends_on' => $isPictured] + SharedFields::DESCRIPTION,
        'link' => ['depends_on' => $isPictured] + SharedFields::BUTTON['link'],
    ],
];
