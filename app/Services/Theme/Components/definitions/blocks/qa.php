<?php

return [
    'order' => 110,
    'label' => 'faq_item', 'title_key' => 'question',
    'schema' => [
        'subject'  => ['type' => 'text',     'label' => 'subject_of_the_question', 'default' => '', 'hint' => 'questions_of_one_subject_are_shown_together_when_it_is_pressed'],
        'question' => ['type' => 'text',     'label' => 'question', 'default' => ''],
        'answer'   => ['type' => 'textarea', 'label' => 'answer', 'default' => ''],
    ],
];
