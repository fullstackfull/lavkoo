<?php

namespace App\Services\Storefront;

use Illuminate\Container\Attributes\Singleton;

/**
 * Which markets one clearance sale runs in (B-16, a:234), for the screens that list the sales of the shops and set up the in-house one.
 *
 * A sale is listed through {@see listedFor()} and not by a scope of its model: the storefront keeps the whole table of sales in one shared
 * cache, and a list narrowed to one employee's markets must never be what fills it.
 */
#[Singleton]
final class ClearanceSaleMarkets extends PromotionMarkets
{
    protected function entityType(): string
    {
        return StorefrontVisibility::CLEARANCE_SALE;
    }
}
