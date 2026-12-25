<?php

return [
    'order' => 110,
    'label' => 'faq_item', 'title_key' => 'question',
    'schema' => [
        'question' => ['type' => 'text',     'label' => 'question', 'default' => ''],
        'answer'   => ['type' => 'textarea', 'label' => 'answer', 'default' => ''],
    ],
];
