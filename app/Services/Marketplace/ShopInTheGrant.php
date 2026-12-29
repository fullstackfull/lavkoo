<?php

namespace App\Services\Marketplace;

use App\Models\Order;
use App\Models\Product;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;

/**
 * The orders and the products of one shop, in the markets its request was granted, and in the one it works in where it names one (K-09).
 *
 * The reports of a shop and the figures of its dashboard both start here, so neither can count an order or a product the other may not. A request that
 * nothing narrows, which is the vendor panel and every seller without a grant, is held to the shop alone.
 */
final class ShopInTheGrant
{
    public function __construct(
        private readonly SellerMarketScope $markets,
        private readonly int               $sellerId,
    )
    {
    }

    /**
     * @param Builder<Order> $orders
     * @return Builder<Order>
     */
    public function orders(Builder $orders): Builder
    {
        return $this->markets->narrowOrdersToTheWorkingMarket($orders->where([
            $orders->qualifyColumn('seller_is') => 'seller',
            $orders->qualifyColumn('seller_id') => $this->sellerId,
        ]));
    }

    /**
     * @param Builder<Product> $products
     * @return Builder<Product>
     */
    public function products(Builder $products): Builder
    {
        return $this->markets->narrowToTheWorkingMarket($products->where([
            $products->qualifyColumn('added_by') => 'seller',
            $products->qualifyColumn('user_id') => $this->sellerId,
        ]));
    }

    /**
     * The market whose money a zero is written in, or null for the one the platform started in: a shop of Kuwait and Bahrain that has sold nothing yet is not
     * told that it has sold nothing in riyals.
     */
    public function marketToExpect(): ?string
    {
        return $this->markets->workingMarket()
            ?? Arr::first(array_intersect(StorefrontResolver::fromConfig()->configuredCountries(), $this->markets->boundGrant() ?? []));
    }
}
