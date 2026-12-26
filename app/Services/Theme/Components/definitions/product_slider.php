<?php

use App\Services\Theme\Components\SharedFields;
use App\Services\Theme\PageSubject;

return [
    'order' => 40, 'category' => 'products', 'performance' => 'medium', 'accessibility' => ['needs_heading', 'moves_by_itself'],
    'app' => ['version' => 1, 'engine' => 1],
    'preview' => 'rail', 'label' => 'product_slider', 'pages' => ['home'], 'hint' => 'a_row_of_products_choose_the_source_new_best_selling_category',
    'website_only' => ['arrows' => 'a_row_is_swiped_on_a_phone_so_it_has_no_arrows'],
    'schema' => [
        'eyebrow'     => ['type' => 'text',   'label' => 'eyebrow', 'default' => ''],
        'title'       => ['type' => 'text',   'label' => 'title', 'default' => ''],
        'subtitle'    => ['type' => 'text',   'label' => 'subtitle', 'default' => ''],
        'source'      => ['type' => 'source', 'label' => 'product_source', 'default' => 'featured',
                          'options' => ['featured', 'best_selling', 'trending', 'new_arrival', 'top_rated', 'category', 'brand', 'manual', 'collection'],
                          'hint' => 'trending_is_what_visitors_opened_most_this_week_and_best_sellers_stand_in_while_there_are_too_few'],
        'subject_from' => ['label' => 'which_department_or_brand', 'on_pages' => PageSubject::OF_EITHER, 'hint' => 'on_every_page_its_own_and_nothing_where_there_is_none', 'depends_on' => ['source' => ['category', 'brand']]] + SharedFields::BRAND_OF_THE_PAGE,
        // Which category / brand, picked by name. The picker follows the source above:
        // choose "category" and it lists categories, "brand" and it lists brands.
        'source_id'   => ['type' => 'resource', 'label' => 'choose_category_or_brand', 'default' => null,
                          'resource_from' => 'source', 'depends_on' => ['source' => ['category', 'brand'], 'subject_from' => ['chosen']]],
        // Source "manual" means: exactly these products, in this order.
        'product_ids' => ['type' => 'resource', 'label' => 'choose_products', 'default' => null,
                          'resource' => 'product', 'multiple' => true,
                          'depends_on' => ['source' => ['manual']]],
        // Source "collection" means: whatever this dynamic collection currently ranks.
        'collection_id' => ['type' => 'resource', 'label' => 'choose_a_collection', 'default' => null,
                          'resource' => 'product_collection',
                          'depends_on' => ['source' => ['collection']]],
        'style'       => ['type' => 'select', 'label' => 'display_style', 'default' => 'rail',
                          'options' => ['rail', 'grid', 'carousel', 'spotlight', 'list']],
        'limit'       => ['type' => 'number', 'label' => 'max_products', 'default' => 10, 'min' => 1, 'max' => 24],
        'columns'     => ['type' => 'number', 'label' => 'columns', 'default' => 5, 'min' => 1, 'max' => 8, 'responsive' => true, 'depends_on' => ['style' => ['grid']]],
        'autoplay'    => ['type' => 'boolean','label' => 'autoplay', 'default' => false, 'depends_on' => ['style' => ['rail', 'carousel']]],
        'interval'    => ['type' => 'number', 'label' => 'interval_ms', 'default' => 4000, 'min' => 2000, 'max' => 15000, 'step' => 500, 'depends_on' => ['style' => ['rail', 'carousel'], 'autoplay' => [true]]],
        'arrows'      => ['type' => 'boolean','label' => 'navigation_arrows', 'default' => true, 'depends_on' => ['style' => ['rail', 'carousel']]],
        'pagination'  => ['type' => 'boolean','label' => 'pagination_dots', 'default' => false, 'depends_on' => ['style' => ['rail', 'carousel']]],
        'view_all'    => ['type' => 'boolean','label' => 'view_all_button', 'default' => true],
        'add_to_cart' => ['type' => 'boolean','label' => 'add_to_cart_button_on_each_card', 'default' => true, 'depends_on' => ['style' => ['rail', 'grid', 'carousel', 'spotlight']]],
    ],
];
