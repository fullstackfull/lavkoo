<?php

namespace App\Services\Marketplace;

use App\Models\Product;
use App\Models\RefundRequest;
use App\Models\SellerInsight;

/**
 * Whether a request held to some markets may move a warning of the shop along, or put it away (k:206).
 *
 * A warning carries no market: what it is about does. One about an order, a return or a product belongs to the market of that row. Every other one counts
 * over the whole shop -- the orders in a state, a check of the books, the shop itself -- and is the work of whoever holds every market the shop does.
 */
final class InsightsInTheGrant
{
    public function __construct(private readonly SellerMarketScope $markets)
    {
    }

    /** A warning that is not there is answered by the caller, in the words it always used. */
    public function mayChange(int|string $sellerId, int|string $insightId): bool
    {
        if ($this->markets->boundGrant() === null) {
            return true;
        }

        $insight = SellerInsight::forSeller($sellerId)->find($insightId);

        return $insight === null || match ($insight->entity_type) {
            'order' => $this->markets->mayReadOrder(orderId: (int) $insight->entity_id),
            'refund_request' => $this->markets->narrowByOrder(RefundRequest::query()->whereKey($insight->entity_id))->exists(),
            'product' => $this->markets->narrowQuery(Product::ofSeller(sellerId: $sellerId)->whereKey($insight->entity_id))->exists(),
            default => $this->markets->holdsTheMarketsOfTheShop(sellerId: $sellerId),
        };
    }
}
