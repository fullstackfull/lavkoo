<?php

namespace App\Services\Marketplace;

use App\Models\Order;
use App\Models\ReturnShipment;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The goods on their way back to one shop, as its web panel shows and receives them: its own, and of the markets whoever is signed in works in. */
final class ReturnsOfAShop
{
    public function __construct(private readonly SellerMarketScope $markets)
    {
    }

    /** @return Collection<int, ReturnShipment> the returns of one order of the shop, the newest first; each carries the name of its product as `product_name` */
    public function ofAnOrder(int|string $sellerId, int|string $orderId): Collection
    {
        if (!Schema::hasTable('return_shipments')) {
            return collect();
        }

        $returns = $this->of(sellerId: $sellerId)->where('order_id', $orderId)->orderByDesc('id')->get();
        $names = DB::table('order_details')->where('order_id', $orderId)->pluck('product_details', 'product_id')
            ->map(static fn (?string $sold): ?string => json_decode((string) $sold, true)['name'] ?? null);

        return $returns->each(static fn (ReturnShipment $return) => $return->setAttribute('product_name', $names[$return->product_id] ?? null));
    }

    public function find(int|string $sellerId, int|string $id): ?ReturnShipment
    {
        return Schema::hasTable('return_shipments') ? $this->of(sellerId: $sellerId)->find($id) : null;
    }

    /**
     * One page of the returns of a shop, the newest first.
     *
     * @param  list<string>  $statuses  none for all of them
     * @param  list<int>  $ids  none for all of them
     */
    public function page(int|string $sellerId, array $statuses = [], array $ids = [], int $perPage = 25): LengthAwarePaginator
    {
        return !Schema::hasTable('return_shipments') ? new Paginator(items: [], total: 0, perPage: $perPage) : $this->of(sellerId: $sellerId)
            ->when($statuses !== [], static fn (Builder $returns): Builder => $returns->whereIn('status', $statuses))
            ->when($ids !== [], static fn (Builder $returns): Builder => $returns->whereKey($ids))
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /** How many are still on their way back, or null where nobody records them. */
    public function stillOpen(int|string $sellerId): ?int
    {
        return Schema::hasTable('return_shipments')
            ? $this->of(sellerId: $sellerId)->whereIn('status', [ReturnShipment::STATUS_AUTHORIZED, ReturnShipment::STATUS_IN_TRANSIT])->count()
            : null;
    }

    private function of(int|string $sellerId): Builder
    {
        // By the sale and not by the number of the seller alone: a sale of the platform itself carries a number of the same row of figures. By the model and not
        // by the table: that is what the panel holds to the markets of whoever is signed in.
        return $this->markets->narrowByOrder(ReturnShipment::where('seller_id', $sellerId)
            ->whereIn('order_id', Order::query()->where(['seller_is' => 'seller', 'seller_id' => $sellerId])->select('id')));
    }
}
