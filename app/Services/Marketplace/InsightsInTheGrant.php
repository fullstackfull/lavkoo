<?php

namespace App\Services\Marketplace;

use App\Models\Product;
use App\Models\RefundRequest;
use App\Models\SellerInsight;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

/**
 * Which warnings of a shop a request held to some markets reads, may move along or may put away (k:206).
 *
 * A warning carries no market: what it is about does. One about an order, a return or a product belongs to the market of that row. Every other one counts
 * over the whole shop -- the orders in a state, a check of the books, the shop itself -- and is the work of whoever holds every market the shop does.
 */
final class InsightsInTheGrant
{
    public function __construct(private readonly SellerMarketScope $markets)
    {
    }

    /** Keeps the warnings about the granted markets, and the ones over the whole shop for whoever holds every market of it. */
    public function narrow(Builder $insights, int|string $sellerId): Builder
    {
        if ($this->markets->boundGrant() === null) {
            return $insights;
        }

        $ofOneRow = [
            'order' => $this->markets->grantedOrderIds(),
            'refund_request' => Schema::hasTable('refund_requests')
                ? $this->markets->narrowByOrder(RefundRequest::withoutGlobalScopes())->select('id')
                : null,
            'product' => $this->markets->narrowQuery(Product::ofSeller(sellerId: $sellerId))->select('id'),
        ];

        return $insights->where(function (Builder $insight) use ($ofOneRow, $sellerId): void {
            foreach (array_filter($ofOneRow) as $type => $granted) {
                $insight->orWhere(static fn (Builder $about): Builder => $about->where('entity_type', $type)->whereIn('entity_id', $granted));
            }

            if ($this->markets->holdsTheMarketsOfTheShop(sellerId: $sellerId)) {
                $insight->orWhereNotIn('entity_type', array_keys($ofOneRow));
            }
        });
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
