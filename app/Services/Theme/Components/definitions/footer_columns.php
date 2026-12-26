<?php

return [
    'order' => 390, 'category' => 'layout', 'performance' => 'light', 'accessibility' => ['keep_it_short'],
    'app' => 'the_app_draws_its_own_navigation_chrome',
    'preview' => 'columns', 'label' => 'footer_columns', 'pages' => ['footer'], 'blocks' => ['menu', 'text', 'contact', 'social', 'apps'], 'hint' => 'link_and_contact_columns_in_the_footer',
    'schema' => ['columns' => ['type' => 'number', 'label' => 'columns', 'default' => 4, 'min' => 1, 'max' => 6, 'responsive' => true]],
];
