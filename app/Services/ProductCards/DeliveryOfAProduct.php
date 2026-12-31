<?php

namespace App\Services\ProductCards;

use App\Models\Product;
use App\Models\ShippingMethod;
use App\Models\ShippingType;
use App\Utils\CartManager;

/** What bringing one piece of a product costs at the least, from the tables the basket reads. The basket asks again once it knows the address. */
final class DeliveryOfAProduct
{
    public static function costOf(Product $product): float
    {
        if ($product->product_type !== 'physical') {
            return 0.0;
        }

        $isTheShops = getWebConfig(name: 'shipping_method') === 'inhouse_shipping' || $product->added_by === 'admin';
        $type = ShippingType::query()->where('seller_id', $isTheShops ? 0 : $product->user_id)->first()?->shipping_type ?? 'order_wise';

        return $type === 'order_wise'
            ? (float) ShippingMethod::query()->where('status', 1)
                ->where($isTheShops ? ['creator_type' => 'admin'] : ['creator_type' => 'seller', 'creator_id' => $product->user_id])
                ->forStorefront()->min('cost')
            : (float) CartManager::get_shipping_cost_for_product_category_wise($product, 1);
    }
}
