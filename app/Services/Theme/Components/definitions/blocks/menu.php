<?php

return [
    'order' => 140,
    'label' => 'menu_column', 'title_key' => 'title',
    'schema' => [
        'title' => ['type' => 'text', 'label' => 'title', 'default' => ''],
        'links' => ['type' => 'textarea', 'label' => 'one_link_per_line_label_pipe_url', 'default' => ''],
    ],
];
