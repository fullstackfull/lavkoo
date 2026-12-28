<?php

namespace App\Services\Dashboard;

use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\Product;
use App\Models\SellerWallet;
use Illuminate\Database\Eloquent\Collection;

/**
 * Who stands first since the shop was opened, for the hall of the dashboard. They are ordered by what can be counted (pieces, orders) and never by their sums of
 * money: the markets sell in different currencies, and a shop of one would always stand before a shop of another.
 */
final class TheFirstOfTheirKind
{
    /** @return Collection<int, Product> with `total_qty_sold` and `totalSoldAmount` of the lines that were delivered; a product of which every delivered line came back is left out */
    public function productsBySoldPieces(string $addedBy, int $many): Collection
    {
        $line = (new OrderDetail)->getTable();
        $sold = OrderDetail::query()
            ->join('products', 'products.id', '=', "$line.product_id")
            ->where("$line.delivery_status", 'delivered')
            ->where('products.added_by', $addedBy)
            ->when($addedBy === 'seller', static fn ($lines) => $lines->where('products.request_status', 1))
            ->groupBy("$line.product_id")
            ->havingRaw("SUM(CASE WHEN $line.refund_request IN (SELECT id FROM refund_statuses WHERE status = 'approved') THEN 0 ELSE 1 END) > 0")
            ->selectRaw("$line.product_id, SUM($line.qty) AS pieces, SUM($line.price * $line.qty) - SUM($line.discount) AS amount")
            ->orderByDesc('pieces')
            ->orderBy("$line.product_id")
            ->limit($many)
            ->toBase()
            ->get()
            ->keyBy('product_id');

        return Product::query()->whereIn('id', $sold->keys())->get()
            ->each(static fn (Product $product) => $product->forceFill(['total_qty_sold' => $sold[$product->id]->pieces, 'totalSoldAmount' => $sold[$product->id]->amount])->syncOriginal())
            ->sortBy(static fn (Product $product): int => $sold->keys()->search($product->id))
            ->values();
    }

    /** @return Collection<int, SellerWallet> of the shops that earned something, with `orders_count`; the list of the shops counts its orders the same way */
    public function shopsByTheirOrders(int $many): Collection
    {
        $wallet = (new SellerWallet)->getTable();

        return SellerWallet::query()
            ->with('seller.shop')
            ->whereHas('seller')
            ->where('total_earning', '>', 0)
            ->select("$wallet.*")
            ->selectSub(Order::query()->selectRaw('COUNT(*)')->where('seller_is', 'seller')->whereColumn('orders.seller_id', "$wallet.seller_id"), 'orders_count')
            ->orderByDesc('orders_count')
            ->orderBy("$wallet.id")
            ->limit($many)
            ->get();
    }
}
