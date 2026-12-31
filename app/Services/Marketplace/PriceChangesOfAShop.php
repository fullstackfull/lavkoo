<?php

namespace App\Services\Marketplace;

use App\Models\Product;
use App\Models\ProductPriceChange;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

/** Who changed which price of a shop, the newest first: the same for the seller's app and for the web. */
final readonly class PriceChangesOfAShop
{
    public function __construct(private SellerMarketScope $markets)
    {
    }

    /** No migration of this repository creates the table, and a shop without it has no history rather than an empty one. */
    public function isRecorded(): bool
    {
        return Schema::hasTable('product_price_changes');
    }

    /**
     * Scoped through the products and not on the denormalised seller_id: that column is written by the recorder, and a row that predates it or was written by something
     * else must not become a way to read another shop's history. And narrowed to the granted markets, which the shop alone does not do (K-09).
     */
    public function page(int|string $sellerId, ?int $productId, ?string $source, int $perPage): LengthAwarePaginator
    {
        return ProductPriceChange::query()
            ->whereIn('product_id', $this->markets->narrowQuery(
                Product::withoutGlobalScope('translate')->where(['added_by' => 'seller', 'user_id' => $sellerId])
            )->select('id'))
            ->when($productId, static fn (Builder $changes): Builder => $changes->where('product_id', $productId))
            ->when($source, static fn (Builder $changes): Builder => $changes->where('source', $source))
            ->orderByDesc('id')
            ->paginate($perPage);
    }
}
