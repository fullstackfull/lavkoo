<?php

namespace App\Services\Marketplace;

use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * What the platform has ordered from its suppliers and not received yet. Counted in pieces, line by line: a line is read through its model, so an employee of some
 * countries is told of the pieces of their own products and of no other. No amount of money is worked out here.
 */
final class GoodsOnTheirWay
{
    private const MOST = 60;

    /**
     * The orders that are still expected, nearest day first and those without a day last.
     *
     * @param list<int>|null $supplierIds
     * @return Collection<int, array{order: PurchaseOrder, pieces: int, came: int, products: list<int>, late: bool}>
     */
    public function arrivals(?array $supplierIds = null): Collection
    {
        if (!Schema::hasTable('purchase_orders') || !Schema::hasTable('purchase_order_items')) {
            return collect();
        }

        return PurchaseOrder::ownedBy(null)->whereIn('status', [PurchaseOrder::STATUS_ORDERED, PurchaseOrder::STATUS_PARTIALLY_RECEIVED])
            ->when($supplierIds !== null, static fn ($orders) => $orders->whereIn('supplier_id', $supplierIds))
            ->with(['supplier', 'items'])->orderByRaw('expected_at is null')->orderBy('expected_at')->orderBy('id')->limit(self::MOST)->get()
            ->filter(static fn (PurchaseOrder $order): bool => $order->items->isNotEmpty())
            ->map(static fn (PurchaseOrder $order): array => [
                'order' => $order,
                'pieces' => (int) $order->items->sum(static fn (PurchaseOrderItem $line): int => $line->outstanding()),
                'came' => (int) $order->items->sum('qty_received'),
                'products' => $order->items->pluck('product_id')->filter()->unique()->values()->all(),
                'late' => $order->expected_at !== null && $order->expected_at->lt(Carbon::today()),
            ])->values();
    }

    /**
     * @param list<int> $supplierIds
     * @return array<int, array{orders: int, pieces: int, next: ?Carbon, late: bool, products: list<int>}>
     */
    public function ofSuppliers(array $supplierIds): array
    {
        return $this->arrivals(supplierIds: $supplierIds)->groupBy(static fn (array $arrival): int => (int) $arrival['order']->supplier_id)
            ->map(static fn (Collection $theirs): array => [
                'orders' => $theirs->count(),
                'pieces' => $theirs->sum('pieces'),
                'next' => $theirs->first()['order']->expected_at,
                'late' => $theirs->first()['late'],
                'products' => $theirs->pluck('products')->flatten()->unique()->values()->all(),
            ])->all();
    }
}
