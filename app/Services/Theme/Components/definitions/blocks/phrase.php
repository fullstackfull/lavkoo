<?php

return [
    'order' => 157,
    'label' => 'phrase_to_search_for', 'title_key' => 'text',
    'schema' => [
        'text' => ['type' => 'text', 'label' => 'text', 'default' => ''],
        'link' => ['type' => 'link', 'label' => 'link', 'default' => '', 'hint' => 'without_a_link_it_searches_for_itself'],
    ],
];
