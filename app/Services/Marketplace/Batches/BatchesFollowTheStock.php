<?php

namespace App\Services\Marketplace\Batches;

use App\Exceptions\InsufficientStockException;
use App\Models\BatchMovement;
use App\Models\ProductBatch;
use App\Models\Warehouse;
use App\Services\Platform\Policy;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Carbon;

/**
 * Keeps the batches of a product at what its shelf holds, once a shop switched it on: together they are always its own stock, and each warehouse holds the batches that
 * stand in it.
 *
 * The product's figures stay the ones that are sold from. Whoever moves them says so in one place, and there, in the same transaction and under the lock of the
 * same row, the batches are moved to match: what is missing leaves the batch that expires first, what came back goes to the batches the order took it from, what
 * arrived starts a batch or joins its own. What nobody said a batch for stands in one without a number and without a day.
 */
class BatchesFollowTheStock
{
    public const SWITCH = 'batches_follow_the_sales';
    public const EXPIRED_LEAVE = 'expired_batches_leave_the_shelf';
    public const SHORTEST_EXPIRY = 'the_shortest_expiry_is_shown_to_customers';

    private const READY = 'batches.follow.is_ready';

    public function isOn(): bool
    {
        return app(Policy::class)->get(self::SWITCH) && self::isReady();
    }

    /** Asked once, as long as the answer is yes. */
    public static function isReady(): bool
    {
        if (!app()->bound(self::READY) && Schema::hasTable('batch_movements') && Schema::hasTable('warehouse_stock') && Schema::hasColumn('product_batches', 'variant')) {
            app()->instance(self::READY, true);
        }

        return app()->bound(self::READY);
    }

    /** The nearest day on which units of the product that may be sold expire, where the shop shows it to its customers. */
    public function shortestExpiryToShow(int|string $productId): ?Carbon
    {
        if (!app(Policy::class)->get(self::SHORTEST_EXPIRY) || !$this->isOn()) {
            return null;
        }

        return ProductBatch::withoutGlobalScopes()->active()->where('product_id', $productId)->whereDate('expiry_date', '>=', today())->oldest('expiry_date')->first()?->expiry_date;
    }

    /**
     * @param int|null $before what the shelf held before, where the caller knows: its batches held as many, which spares the lock of everything around them
     * @throws InsufficientStockException when a sale would need units that expired or were called back, and it may still be refused
     */
    public function follow(int|string $productId, ?StockCause $cause = null, ?int $before = null): void
    {
        if (!$this->isOn()) {
            return;
        }

        DB::transaction(fn () => $this->bringTogether(productId: (int) $productId, cause: $cause ?? StockCause::count(), before: $before));
    }

    /**
     * Writes a number and a day on units that stand on the shelf without them.
     *
     * @return array{ok: bool, reason?: string, batch?: ProductBatch}
     */
    public function name(int|string $productId, int $units, StockCause $said): array
    {
        return DB::transaction(function () use ($productId, $units, $said): array {
            $shelf = $this->bringTogether(productId: (int) $productId, cause: StockCause::count());
            if ($shelf === null) {
                return ['ok' => false, 'reason' => 'product_not_found'];
            }
            $unnamed = $shelf->batches->filter(static fn (ProductBatch $batch): bool => $batch->isUnnamed() && $batch->quantity > 0 && in_array($batch->variant, [$said->variant, ''], true));
            if ($units < 1 || $units > $unnamed->sum('quantity')) {
                return ['ok' => false, 'reason' => 'that_many_units_do_not_stand_without_a_batch'];
            }

            $here = $said->warehouseId ?? $shelf->mainWarehouseId;
            $inOrder = $unnamed->sortBy(static fn (ProductBatch $batch): array => [$batch->warehouse_id === $here ? 0 : 1, $batch->id]);
            $named = $shelf->batchOf(variant: $said->variant, number: $said->batchNumber, expiry: $said->expiryDate, warehouseId: $here);
            $shelf->move(from: $inOrder, to: static fn (): ProductBatch => $named, units: $units, cause: BatchMovement::NAMING);
            $shelf->countTheWarehouses();

            return ['ok' => true, 'batch' => $named];
        });
    }

    /** @return array{ok: bool, reason?: string, from_quantity?: int, to_quantity?: int} */
    public function transfer(int|string $productId, int $fromWarehouseId, int $toWarehouseId, int $units): array
    {
        return DB::transaction(function () use ($productId, $fromWarehouseId, $toWarehouseId, $units): array {
            $shelf = $this->bringTogether(productId: (int) $productId, cause: StockCause::count());
            $there = $shelf?->batches->where('warehouse_id', $fromWarehouseId);
            if ($there === null || $units > $there->sum('quantity')) {
                return ['ok' => false, 'reason' => 'source_warehouse_does_not_hold_that_many'];
            }

            $shelf->move(from: ShelfOfAProduct::soonestFirst($there), to: static fn (ProductBatch $batch): ProductBatch => $shelf->sameIn(batch: $batch, warehouseId: $toWarehouseId), units: $units, cause: BatchMovement::TRANSFER);
            $held = $shelf->countTheWarehouses();

            return ['ok' => true, 'from_quantity' => $held[$fromWarehouseId] ?? 0, 'to_quantity' => $held[$toWarehouseId] ?? 0];
        });
    }

    /**
     * The products whose batches are not what their shelf holds: all of them on the day it is switched on, and none on any other.
     *
     * @return list<int>
     */
    public function apart(int $most): array
    {
        $held = DB::table('product_batches')->where('quantity', '>', 0)->groupBy('product_id')
            ->selectRaw('product_id, SUM(quantity) as units, SUM(CASE WHEN warehouse_id IS NULL THEN 1 ELSE 0 END) as nowhere');
        $placed = DB::table('warehouse_stock')->where('quantity', '>', 0)->groupBy('product_id')->selectRaw('product_id, SUM(quantity) as units');
        $stock = 'CASE WHEN products.current_stock > 0 THEN products.current_stock ELSE 0 END';

        return DB::table('products')->leftJoinSub($held, 'held', 'held.product_id', '=', 'products.id')->leftJoinSub($placed, 'placed', 'placed.product_id', '=', 'products.id')
            ->where('products.product_type', 'physical')
            ->whereRaw("(COALESCE(held.units, 0) <> {$stock} OR COALESCE(placed.units, 0) <> {$stock} OR COALESCE(held.nowhere, 0) > 0)")
            ->orderBy('products.id')->limit($most)->pluck('products.id')->map(intval(...))->all();
    }

    public function bringTogetherWhatIsApart(int $most = 500): int
    {
        $apart = $this->isOn() ? $this->apart(most: $most) : [];
        foreach ($apart as $productId) {
            DB::transaction(fn () => $this->bringTogether(productId: $productId, cause: StockCause::opening()), attempts: 3);
        }

        return count($apart);
    }

    /** Null for a product that has no shelf. The row of the product is locked first, by whoever comes here, and its batches after it. */
    private function bringTogether(int $productId, StockCause $cause, ?int $before = null): ?ShelfOfAProduct
    {
        $product = DB::table('products')->where('id', $productId)->lockForUpdate()->first();
        if ($product === null || ($product->product_type ?? 'physical') !== 'physical') {
            return null;
        }

        $shelf = new ShelfOfAProduct(
            product: $product,
            batches: self::batchesOf(productId: $productId, together: $before === null ? null : max(0, $before)),
            mainWarehouseId: self::mainWarehouseOf(sellerId: $product->added_by === 'seller' ? (int) $product->user_id : null),
        );
        $shelf->bringTogether(cause: $cause);

        return $shelf;
    }

    /**
     * The batches that hold something, read as they are now and not as they were when the transaction began. Those it can already see are locked one by one; only where
     * they do not make up what the shelf held is the whole of them asked for, which also locks the place beside them and lets two sales wait for each other.
     *
     * @return Collection<int, ProductBatch>
     */
    private static function batchesOf(int $productId, ?int $together): Collection
    {
        $holding = ProductBatch::withoutGlobalScopes()->where('product_id', $productId)->where('quantity', '>', 0);
        if ($together !== null) {
            $known = ProductBatch::withoutGlobalScopes()->whereKey((clone $holding)->pluck('id'))->orderBy('id')->lockForUpdate()->get()->where('quantity', '>', 0);
            if ($known->sum('quantity') === $together) {
                return $known->keyBy('id');
            }
        }

        return $holding->forceIndex('pb_product_expiry_idx')->lockForUpdate()->get()->keyBy('id');
    }

    /** The warehouse goods stand in when nobody said another: the shop's own, the platform's for a shop without one, and one that is made for a platform without any. */
    private static function mainWarehouseOf(?int $sellerId): int
    {
        $open = static fn (?int $owner): ?int => Warehouse::ownedBy($owner)->where('status', Warehouse::STATUS_ACTIVE)->orderByDesc('is_default')->orderBy('id')->value('id');

        return ($sellerId === null ? null : $open($sellerId))
            ?? $open(null)
            ?? Warehouse::create(['name' => translate('main_warehouse'), 'code' => 'MAIN', 'is_default' => true, 'status' => Warehouse::STATUS_ACTIVE])->id;
    }
}
