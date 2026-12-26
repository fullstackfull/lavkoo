<?php

use App\Services\Theme\Components\SharedFields;

return [
    'order' => 176, 'category' => 'products', 'performance' => 'light', 'accessibility' => ['needs_heading'],
    'app' => ['version' => 1, 'engine' => 2],
    'preview' => 'steps', 'label' => 'routine', 'pages' => ['home'], 'blocks' => ['step'], 'hint' => 'a_beauty_routine_step_by_step_each_with_its_product',
    'needs' => ['blocks' => ['title'], 'looks_up' => 'product_id'],
    'picture' => [['when' => ['style' => ['timeline']], 'as' => 'card'], 'tile'],
    'schema' => [
        ...SharedFields::HEADING,
        'style' => ['type' => 'select', 'label' => 'display_style', 'default' => 'cards', 'options' => ['cards', 'timeline']],
        'columns' => ['type' => 'number', 'label' => 'columns', 'default' => 3, 'min' => 1, 'max' => 5, 'responsive' => true, 'depends_on' => ['style' => ['cards']]],
        'gap' => SharedFields::GAP,
        'show_numbers' => ['type' => 'boolean', 'label' => 'number_the_steps', 'default' => true],
        'add_to_cart' => ['type' => 'boolean', 'label' => 'add_to_cart_button_on_each_card', 'default' => false],
    ],
];
