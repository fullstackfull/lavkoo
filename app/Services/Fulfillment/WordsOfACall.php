<?php

namespace App\Services\Fulfillment;

/** What a call to a carrier was about, in words. The log keeps the name the code gives it; a page tells it to a person. */
final class WordsOfACall
{
    private const ABOUT = [
        'login' => 'we_signed_in', 'catalog_list' => 'we_asked_for_their_goods', 'my_products' => 'we_asked_for_our_goods_with_them', 'product_details' => 'we_asked_about_one_product',
        'qty_changed' => 'we_asked_whose_stock_changed', 'categories' => 'we_asked_for_their_categories', 'order_list' => 'we_asked_for_the_orders_with_them', 'order_details' => 'we_asked_how_a_parcel_is_doing',
        'create_order' => 'we_handed_over_an_order', 'fulfillment_product_list' => 'we_asked_for_our_goods_with_them', 'fulfillment_product_categories' => 'we_asked_for_their_categories',
        'fulfillment_order_list' => 'we_asked_for_the_orders_with_them', 'fulfillment_villages' => 'we_asked_for_their_cities', 'fulfillment_product_upsert' => 'we_told_them_about_our_goods',
        'fulfillment_order_create' => 'we_handed_over_an_order', 'lastmile_cities' => 'we_asked_for_their_cities', 'lastmile_package_status' => 'we_asked_how_a_parcel_is_doing',
        'lastmile_awb' => 'we_asked_for_a_label', 'lastmile_package_cancel' => 'we_called_a_parcel_back',
    ];

    /** An operation nobody has a word for keeps its own name. */
    public static function of(string $operation): string
    {
        return isset(self::ABOUT[$operation]) ? translate(self::ABOUT[$operation]) : $operation;
    }
}
