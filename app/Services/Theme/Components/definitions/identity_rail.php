<?php

use App\Services\Profiles\ProfileSections;
use App\Services\Profiles\ProfileSettingRegistry;

// The people and shops with a public page. A shop that has not turned them on shows nothing here, and leaves no gap.
return [
    'order' => 272, 'category' => 'vendors', 'performance' => 'light', 'accessibility' => ['needs_heading'],
    'app' => 'the_app_does_not_show_the_people_of_the_shop_yet',
    'preview' => 'vendors', 'label' => 'people_and_shops', 'pages' => ['home'],
    'hint' => 'cards_of_the_people_and_shops_each_leading_to_its_own_page',
    'schema' => [
        'eyebrow'     => ['type' => 'text',   'label' => 'eyebrow', 'default' => ''],
        'title'       => ['type' => 'text',   'label' => 'title', 'default' => ''],
        'of_type'     => ['type' => 'select', 'label' => 'which_people', 'default' => ProfileSections::EVERYONE,
                          'options' => [ProfileSections::EVERYONE, 'profile_vendor', 'profile_store', 'profile_influencer', 'profile_content_creator', 'profile_beauty_expert', 'profile_brand', 'profile_brand_ambassador', 'profile_affiliate', 'profile_custom']],
        'profile_ids' => ['type' => 'resource', 'label' => 'choose_them_yourself', 'default' => null, 'resource' => 'profile', 'multiple' => true,
                          'hint' => 'leave_empty_to_show_them_in_the_order_of_the_list'],
        'style'       => ['type' => 'select', 'label' => 'display_style', 'default' => 'rail', 'options' => ['rail', 'grid']],
        'card'        => ['type' => 'select', 'label' => 'design_of_the_card', 'default' => ProfileSections::AS_SET, 'options' => [ProfileSections::AS_SET, ...ProfileSettingRegistry::CARDS]],
        'limit'       => ['type' => 'number', 'label' => 'max_items', 'default' => 10, 'min' => 1, 'max' => 24, 'depends_on' => ['profile_ids' => ['']]],
        'columns'     => ['type' => 'number', 'label' => 'columns', 'default' => 4, 'min' => 1, 'max' => 6, 'responsive' => true, 'depends_on' => ['style' => ['grid']]],
        'view_all'    => ['type' => 'boolean', 'label' => 'view_all_button', 'default' => true],
    ],
];
