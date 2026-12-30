<?php

use App\Services\Profiles\ProfileSections;
use App\Services\Profiles\ProfileSettingRegistry;

return [
    'order' => 274, 'category' => 'vendors', 'performance' => 'medium', 'accessibility' => ['needs_heading'],
    'app' => 'the_app_does_not_show_the_people_of_the_shop_yet',
    'preview' => 'showcase', 'label' => 'one_person_or_shop', 'pages' => ['home'],
    'hint' => 'one_of_them_large_with_the_products_they_recommend',
    'schema' => [
        'profile_id' => ['type' => 'resource', 'label' => 'whom_to_show', 'default' => null, 'resource' => 'profile'],
        'eyebrow'    => ['type' => 'text',   'label' => 'eyebrow', 'default' => ''],
        'title'      => ['type' => 'text',   'label' => 'title', 'default' => ''],
        'card'       => ['type' => 'select', 'label' => 'design_of_the_card', 'default' => ProfileSections::AS_SET, 'options' => [ProfileSections::AS_SET, ...ProfileSettingRegistry::CARDS]],
        'limit'      => ['type' => 'number', 'label' => 'max_products', 'default' => 4, 'min' => 0, 'max' => 12],
    ],
];
