<?php

namespace App\Services\CustomerMessages;

use App\Services\Storefront\OrderStorefrontSnapshot;
use App\Services\Storefront\StorefrontCatalog;
use Illuminate\Support\Facades\DB;

/** The country whose shop speaks: the one the order was sold in, or the one the product is sold in. Null while neither records one. */
final class MarketOfTheMessage
{
    public static function ofOrder(int $orderId): ?string
    {
        return app(OrderStorefrontSnapshot::class)->columnReady()
            ? self::code(DB::table('orders')->where('id', $orderId)->value(OrderStorefrontSnapshot::COLUMN))
            : null;
    }

    public static function ofProduct(int $productId): ?string
    {
        return StorefrontCatalog::columnReady()
            ? self::code(DB::table('products')->where('id', $productId)->value(StorefrontCatalog::COLUMN))
            : null;
    }

    private static function code(mixed $country): ?string
    {
        return strtoupper(trim((string) $country)) ?: null;
    }
}
