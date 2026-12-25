<?php

return [
    'order' => 120,
    'label' => 'product_tab', 'title_key' => 'label',
    'schema' => [
        'label'       => ['type' => 'text',   'label' => 'tab_label', 'default' => ''],
        'source'      => ['type' => 'source', 'label' => 'product_source', 'default' => 'new_arrival',
                          'options' => ['featured', 'best_selling', 'new_arrival', 'top_rated', 'category', 'brand', 'manual', 'collection']],
        'source_id'   => ['type' => 'resource', 'label' => 'choose_category_or_brand', 'default' => null,
                          'resource_from' => 'source', 'depends_on' => ['source' => ['category', 'brand']]],
        'product_ids' => ['type' => 'resource', 'label' => 'choose_products', 'default' => null,
                          'resource' => 'product', 'multiple' => true,
                          'depends_on' => ['source' => ['manual']]],
        'collection_id' => ['type' => 'resource', 'label' => 'choose_a_collection', 'default' => null,
                          'resource' => 'product_collection',
                          'depends_on' => ['source' => ['collection']]],
    ],
];
