<?php

namespace App\Services\Marketplace\Buying;

use App\Contracts\Repositories\BuyingRepositoryInterface;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Services\Fulfillment\Support\CurrencyCode;
use App\Services\Marketplace\PurchaseOrderService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Writes the lines somebody chose as orders to the suppliers, one draft for each. It places nothing and sends nothing.
 *
 * A line whose need somebody else has met since the list was opened is left out: the goods are locked first and what is on its way is read after that, so of
 * two who press at the same time the second finds the draft of the first.
 */
final readonly class DraftsForSuppliers
{
    private const TRIES = 3;

    public function __construct(private BuyingRepositoryInterface $buying, private WhatToOrder $whatToOrder, private PurchaseOrderService $orders)
    {
    }

    /**
     * @param list<array{product_id: int, variant: string, quantity: int, cost: ?float, money: ?string, supplier_id: int, held: int}> $lines a cost counts only in the `money` of its supplier; `held` is what was on its way or drafted when the list was opened
     * @return array{orders: Collection<int, PurchaseOrder>, left_out: int}
     */
    public function write(array $lines, int|string|null $by): array
    {
        return retry(self::TRIES, fn (): array => DB::transaction(fn (): array => $this->writeOnce(lines: $lines, by: $by), self::TRIES), 50, static fn ($failure): bool => $failure instanceof UniqueConstraintViolationException);
    }

    /** @return array{orders: Collection<int, PurchaseOrder>, left_out: int} */
    private function writeOnce(array $lines, int|string|null $by): array
    {
        $productIds = collect($lines)->pluck('product_id')->unique()->sort()->values()->all();
        $locked = $this->buying->goodsOf(sellerId: null)->whereIn('products.id', $productIds)->orderBy('products.id')->lockForUpdate()->get(['products.id', 'products.code', 'products.variation'])->keyBy('id');
        $suppliers = Supplier::ownedBy(null)->where('status', Supplier::STATUS_ACTIVE)->whereIn('id', array_column($lines, 'supplier_id'))->get()->keyBy('id');
        $held = $this->whatToOrder->kinds(onlyThese: $locked->keys()->all())->keyBy(static fn (Kind $kind): string => $kind->key());

        $stillNeeded = collect($lines)->filter(static fn (array $line): bool => $locked->has($line['product_id'])
            && $suppliers->has($line['supplier_id'])
            && isset($held[$line['product_id'] . '|' . $line['variant']])
            && $held[$line['product_id'] . '|' . $line['variant']]->held() <= $line['held']);
        $money = $this->moneyOf(suppliers: $suppliers);

        $orders = $stillNeeded->groupBy('supplier_id')->map(fn (Collection $theirs, int $supplierId): PurchaseOrder => $this->orders->create(
            supplierId: $supplierId,
            sellerId: null,
            attributes: ['currency' => $money[$supplierId], 'expected_at' => null],
            items: $theirs->map(static fn (array $line): array => [
                'product_id' => $line['product_id'],
                'variant' => $line['variant'],
                'sku' => $held[$line['product_id'] . '|' . $line['variant']]->sku,
                'qty_ordered' => $line['quantity'],
                'unit_cost' => ($line['money'] ?? null) === $money[$supplierId] ? $line['cost'] ?? 0 : 0,
            ])->values()->all(),
            createdBy: $by,
        ))->values();

        return ['orders' => $orders, 'left_out' => count($lines) - $stillNeeded->count()];
    }

    /**
     * The money each supplier is ordered from in: the one written down for it, or that of its latest order.
     *
     * @param Collection<int, Supplier> $suppliers
     * @return array<int, ?string>
     */
    public function moneyOf(Collection $suppliers): array
    {
        $latest = $this->buying->moneyOfSuppliers(supplierIds: $suppliers->keys()->all());

        return $suppliers->map(static fn (Supplier $supplier): ?string => CurrencyCode::canonical($supplier->currency) ?? CurrencyCode::canonical($latest[$supplier->id] ?? null))->all();
    }
}
