<?php

namespace App\Services\Wholesale;

use App\Models\WholesaleGroup;
use App\Services\Marketplace\SellerMarketScope;
use Illuminate\Database\Eloquent\Builder;

/** What a seller is shown of the groups: those that buy where the seller sells, by their names and never who is in them. */
final readonly class WholesaleOfASeller
{
    public function __construct(private SellerMarketScope $markets, private WholesalePriceList $prices)
    {
    }

    /** @return Builder<WholesaleGroup> each with `own_prices_count`, how many prices the seller gave it */
    public function groups(int $sellerId): Builder
    {
        return $this->markets->narrowRowsOfAMarketOrTheDefault(WholesaleGroup::query()->where('is_active', true))
            ->select(['id', 'name', 'storefront_country', 'is_active'])
            ->withCount(['prices as own_prices_count' => static fn (Builder $prices) => $prices->where('seller_id', $sellerId)])
            ->orderBy('name');
    }
}
