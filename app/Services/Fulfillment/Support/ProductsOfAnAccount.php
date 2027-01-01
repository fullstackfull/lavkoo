<?php

namespace App\Services\Fulfillment\Support;

use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontCountry;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * The store's products an account of a carrier may speak about: the ones sold in a shop it serves.
 *
 * Catalogue, price and stock belong to ONE store on this platform. What a country's warehouse counts is the stock of that country's shops and of no
 * other, and the platform-wide account's warehouse is that of every shop whose country has no account of its own -- which is every shop, and
 * nothing to narrow, while a carrier has one account.
 */
final class ProductsOfAnAccount
{
    private const COUNTRY = 'products.' . StorefrontCatalog::COLUMN;

    /** The country of the shop a product is sold in: the default storefront's for a row that names none, or could not yet. */
    public static function marketOf(object $product): string
    {
        return self::marketNamed($product->{StorefrontCatalog::COLUMN} ?? null);
    }

    /** The same, where only the product's id is at hand. */
    public static function marketOfTheProduct(int $productId): string
    {
        return self::marketNamed(StorefrontCatalog::columnReady() ? DB::table('products')->where('id', $productId)->value(StorefrontCatalog::COLUMN) : null);
    }

    private static function marketNamed(mixed $country): string
    {
        $market = StorefrontCountry::of((string) $country);

        return $market !== '' ? $market : StorefrontResolver::fromConfig()->defaultCountry();
    }

    /** Narrows a query that reads the products table. */
    public static function narrow(EloquentBuilder|QueryBuilder $products, ProviderConfig $account): EloquentBuilder|QueryBuilder
    {
        if ($account->servesEveryShop()) {
            return $products;
        }
        if (!StorefrontCatalog::columnReady()) {
            // Before a product can name a country it is the default storefront's, which is the only shop there has been.
            return $account->servesTheShopOf(StorefrontResolver::fromConfig()->defaultCountry()) ? $products : $products->whereRaw('1 = 0');
        }

        if ($account->isFurther()) {
            return $products->whereIn(self::COUNTRY, $account->shopItSellsIn() === null ? [] : StorefrontCountry::storefrontsIn($account->shopItSellsIn()));
        }

        return $account->country === ''
            ? $products->whereNotIn(self::COUNTRY, array_merge(...array_map(StorefrontCountry::storefrontsIn(...), $account->countriesWithTheirOwnAccount)))
            : StorefrontCountry::onlyRowsOf(country: $account->country, rows: $products, column: self::COUNTRY);
    }
}
