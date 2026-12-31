<?php

namespace App\Services\Marketplace;

use App\Services\Platform\Policy;

/**
 * What the owner chose to follow from the standing of a seller ({@see SellerScorecardService}). As shipped nothing does.
 *
 * It holds a new product or an earning back for longer, or takes no new products. What is on sale stays on sale, and a shop is only ever closed by a person.
 */
final class WhatATierBrings
{
    public const NOTHING = 'new_products_as_usual';

    public const LOOKED_AT = 'every_new_product_is_looked_at_first';

    public const NONE = 'no_new_products';

    public const NEW_PRODUCTS = [self::NOTHING, self::LOOKED_AT, self::NONE];

    /** By tier: the rule about new products, and the one about the days an earning is held. */
    private const RULES = [
        SellerScorecardService::TIER_WATCH => ['seller_watch_new_products', 'seller_watch_holding_days'],
        SellerScorecardService::TIER_AT_RISK => ['seller_at_risk_new_products', 'seller_at_risk_holding_days'],
    ];

    public function __construct(private readonly SellerScorecardService $scorecards, private readonly Policy $policy)
    {
    }

    public function newProductsOf(int $sellerId): string
    {
        return $this->chosen(sellerId: $sellerId, which: 0) ?? self::NOTHING;
    }

    /** The days an earning of this seller is held at least. */
    public function holdingDaysOf(int $sellerId): int
    {
        return (int) $this->chosen(sellerId: $sellerId, which: 1);
    }

    private function chosen(int $sellerId, int $which): mixed
    {
        $byTier = array_filter(array_map(fn (array $rules): mixed => $this->policy->get($rules[$which]), self::RULES), static fn (mixed $value): bool => !in_array($value, [0, self::NOTHING], true));

        return $byTier === [] || $sellerId <= 0 ? null : ($byTier[$this->scorecards->scorecard($sellerId)['tier']] ?? null);
    }
}
