<?php

namespace App\Services\Marketplace\Batches;

use App\Exceptions\InsufficientStockException;
use App\Models\BatchMovement;
use App\Models\ProductBatch;
use App\Models\WarehouseStock;
use Closure;
use Illuminate\Support\Collection;

/** One product's batches while its row is locked: what stands in them, and the moves that make them the stock the product says. */
final class ShelfOfAProduct
{
    /** @var array<int, true> the warehouses whose books have to be written again */
    private array $touched = [];

    /**
     * @param Collection<int, ProductBatch> $batches those that hold something
     */
    public function __construct(private readonly object $product, public Collection $batches, public readonly int $mainWarehouseId)
    {
    }

    public function bringTogether(StockCause $cause): void
    {
        $isNew = $this->batches->whereNotNull('warehouse_id')->isEmpty();
        $placedBefore = $isNew || $cause->kind === BatchMovement::OPENING
            ? WarehouseStock::withoutGlobalScopes()->where('product_id', $this->product->id)->where('quantity', '>', 0)->pluck('quantity', 'warehouse_id')
            : collect();
        $this->touched += array_fill_keys($placedBefore->keys()->all(), true) + array_fill_keys($this->batches->pluck('warehouse_id')->filter()->all(), true);
        foreach ($this->batches->whereNull('warehouse_id') as $batch) {
            $this->touched[$this->mainWarehouseId] = true;
            $batch->warehouse_id = $this->mainWarehouseId;
            $batch->save();
        }

        $wanted = self::unitsByKind(product: $this->product);
        // A batch that names no kind, or one the product no longer has, stands for whichever kind misses units.
        $ofNoKind = $this->batches->reject(static fn (ProductBatch $batch): bool => isset($wanted[$batch->variant]));
        $missing = [];
        foreach ($wanted as $variant => $units) {
            $own = $this->batches->where('variant', (string) $variant);
            $over = $own->sum('quantity') - $units;
            $over > 0 ? $this->take(from: $own, units: $over, cause: $cause) : $missing[$variant] = -$over;
        }

        $over = $ofNoKind->sum('quantity') - array_sum($missing);
        if ($over > 0) {
            $this->take(from: $ofNoKind, units: $over, cause: $cause);
        } elseif ($over < 0) {
            uksort($missing, static fn (int|string $one, int|string $other): int => ((string) $other === $cause->variant) <=> ((string) $one === $cause->variant));
            foreach ($missing as $variant => $units) {
                $brought = min($units, -$over);
                $over += $brought;
                $brought > 0 && $this->bring(variant: (string) $variant, units: $brought, cause: $cause);
            }
        }

        foreach ($isNew ? $placedBefore->except($this->mainWarehouseId) : [] as $warehouseId => $units) {
            $here = self::soonestFirst($this->batches->where('warehouse_id', $this->mainWarehouseId));
            $this->move(from: $here, to: fn (ProductBatch $batch): ProductBatch => $this->sameIn(batch: $batch, warehouseId: $warehouseId), units: min($units, $here->sum('quantity')), cause: BatchMovement::OPENING);
        }
        $this->countTheWarehouses();
    }

    /** @param Collection<int, ProductBatch> $from in the order they are emptied */
    public function move(Collection $from, Closure $to, int $units, string $cause): void
    {
        foreach ($from->values() as $batch) {
            $moved = min($units, $batch->quantity);
            if ($moved < 1) {
                break;
            }
            $this->put(batch: $to($batch), units: $moved, cause: $cause, isMore: false);
            $this->put(batch: $batch, units: -$moved, cause: $cause);
            $units -= $moved;
        }
    }

    /** @return array<int, int> the units in each warehouse, as they are now written down */
    public function countTheWarehouses(): array
    {
        $held = $this->batches->where('quantity', '>', 0)->groupBy('warehouse_id')->map(static fn (Collection $batches): int => $batches->sum('quantity'))->all();
        foreach (array_keys($this->touched) as $warehouseId) {
            $row = ['warehouse_id' => $warehouseId, 'product_id' => $this->product->id];
            $units = ['quantity' => $held[$warehouseId] ?? 0, 'updated_at' => now()];
            if (WarehouseStock::withoutGlobalScopes()->where($row)->update($units) === 0) {
                WarehouseStock::insertOrIgnore($row + $units + ['created_at' => now()]);
            }
        }
        $this->touched = [];

        return $held;
    }

    public function batchOf(string $variant, ?string $number, ?string $expiry, int $warehouseId, ?StockCause $cause = null): ProductBatch
    {
        $isIt = static fn (ProductBatch $batch): bool => $batch->variant === $variant && $batch->batch_number === $number && $batch->expiry_date?->toDateString() === $expiry
            && $batch->warehouse_id === $warehouseId && $batch->status !== ProductBatch::STATUS_RECALLED;
        $known = $this->batches->first($isIt) ?? ProductBatch::withoutGlobalScopes()->where('product_id', $this->product->id)->where('quantity', 0)->get()->first($isIt);
        $known = $known === null ? null : ProductBatch::withoutGlobalScopes()->lockForUpdate()->find($known->id);

        return $this->known($known ?? ProductBatch::create([
            'product_id' => $this->product->id,
            'seller_id' => $this->product->added_by === 'seller' ? $this->product->user_id : null,
            'variant' => $variant,
            'warehouse_id' => $warehouseId,
            'batch_number' => $number,
            'expiry_date' => $expiry,
            'quantity' => 0,
            'initial_quantity' => 0,
            'status' => ProductBatch::STATUS_ACTIVE,
            'reference_type' => $cause?->referenceType,
            'reference_id' => $cause?->referenceId,
            'created_by' => auth('admin')->id(),
        ]));
    }

    public function sameIn(ProductBatch $batch, int $warehouseId): ProductBatch
    {
        return $this->batchOf(variant: $batch->variant, number: $batch->batch_number, expiry: $batch->expiry_date?->toDateString(), warehouseId: $warehouseId);
    }

    /**
     * @param Collection<int, ProductBatch> $batches
     * @return Collection<int, ProductBatch> what expires first, first, and what has no day last
     */
    public static function soonestFirst(Collection $batches): Collection
    {
        return $batches->sortBy(static fn (ProductBatch $batch): array => [$batch->expiry_date?->toDateString() ?? '9999-12-31', $batch->id])->values();
    }

    private function take(Collection $from, int $units, StockCause $cause): void
    {
        $inOrder = self::soonestFirst($from);
        if ($cause->kind === BatchMovement::SALE) {
            [$fit, $unfit] = $inOrder->partition(static fn (ProductBatch $batch): bool => $batch->mayBeSold());
            if ($cause->onlyWhatMayBeSold && $fit->sum('quantity') < $units) {
                throw new InsufficientStockException(productId: $this->product->id, productName: $this->product->name, requested: $units);
            }
            $inOrder = $fit->concat($unfit);
        } elseif ($cause->batchId !== null) {
            [$first, $others] = $inOrder->partition(static fn (ProductBatch $batch): bool => $batch->id === $cause->batchId);
            $inOrder = $first->concat($others);
        }

        foreach ($inOrder as $batch) {
            $taken = min($units, $batch->quantity);
            if ($taken < 1) {
                break;
            }
            $this->put(batch: $batch, units: -$taken, cause: $cause->kind, orderId: $cause->orderId);
            $units -= $taken;
        }
    }

    private function bring(string $variant, int $units, StockCause $cause): void
    {
        if ($cause->kind === BatchMovement::SALE && $cause->orderId !== null) {
            $units = $this->giveBack(variant: $variant, units: $units, orderId: $cause->orderId);
        }
        if ($units < 1) {
            return;
        }

        $batch = $cause->batchId === null ? null : $this->batches->get($cause->batchId) ?? ProductBatch::withoutGlobalScopes()->lockForUpdate()->find($cause->batchId);
        $batch = $batch !== null ? $this->known($batch) : $this->batchOf(
            variant: $variant,
            number: $cause->batchNumber,
            expiry: $cause->expiryDate,
            warehouseId: $cause->warehouseId ?? $this->mainWarehouseId,
            cause: $cause,
        );
        $this->put(batch: $batch, units: $units, cause: $cause->kind === BatchMovement::SALE ? BatchMovement::RETURN : $cause->kind, orderId: $cause->orderId, isMore: $cause->batchId === null);
    }

    /** Units of an order that come back go to the batches it still has units of, the one that expires first before the others. What no batch knows of is given back to the caller. */
    private function giveBack(string $variant, int $units, int $orderId): int
    {
        $ofTheOrder = BatchMovement::withoutGlobalScopes()->where(['order_id' => $orderId, 'product_id' => $this->product->id]);
        // An order from before the batches followed has no line here, and asking for the lock of nothing would hold up the orders after it.
        if ((clone $ofTheOrder)->doesntExist()) {
            return $units;
        }

        $out = $ofTheOrder->forceIndex('bm_order_product_idx')->lockForUpdate()->get()
            ->groupBy('batch_id')->map(static fn (Collection $moves): int => -$moves->sum('units'))->filter(static fn (int $still): bool => $still > 0);
        $batches = ProductBatch::withoutGlobalScopes()->whereIn('id', $out->keys())->lockForUpdate()->get()
            ->map(fn (ProductBatch $batch): ProductBatch => $this->known($batch))
            ->filter(static fn (ProductBatch $batch): bool => in_array($batch->variant, [$variant, ''], true));

        foreach (self::soonestFirst($batches) as $batch) {
            $back = min($units, $out[$batch->id]);
            if ($back > 0) {
                $this->put(batch: $batch, units: $back, cause: BatchMovement::RETURN, orderId: $orderId, isMore: false);
                $units -= $back;
            }
        }

        return $units;
    }

    /** The same object for the same row, so that what was moved a moment ago is not read away. */
    private function known(ProductBatch $batch): ProductBatch
    {
        if (!$this->batches->has($batch->id)) {
            $this->batches->put($batch->id, $batch);
        }

        return $this->batches->get($batch->id);
    }

    /** @param bool $isMore whether the batch became larger than it ever was, or only got back what had left it */
    private function put(ProductBatch $batch, int $units, string $cause, ?int $orderId = null, bool $isMore = true): void
    {
        $batch->quantity += $units;
        $batch->initial_quantity = $units > 0 && $isMore ? $batch->initial_quantity + $units : max($batch->initial_quantity, $batch->quantity);
        if ($batch->status !== ProductBatch::STATUS_RECALLED) {
            $batch->status = $batch->quantity > 0 ? ProductBatch::STATUS_ACTIVE : ProductBatch::STATUS_DEPLETED;
        }
        $batch->save();
        $this->touched[$batch->warehouse_id] = true;

        BatchMovement::create([
            'product_id' => $batch->product_id, 'batch_id' => $batch->id, 'warehouse_id' => $batch->warehouse_id, 'variant' => $batch->variant,
            'units' => $units, 'cause' => $cause, 'order_id' => $orderId,
        ]);
    }

    /**
     * What each kind of the product holds, together never more or less than the product itself: that is the figure which is sold from.
     *
     * @return array<string, int>
     */
    private static function unitsByKind(object $product): array
    {
        $stock = max(0, (int) $product->current_stock);
        $kinds = [];
        foreach ((array) json_decode((string) ($product->variation ?? ''), true) as $kind) {
            if (is_array($kind) && isset($kind['type'])) {
                $kinds[(string) $kind['type']] = max(0, (int) ($kind['qty'] ?? 0));
            }
        }

        $over = array_sum($kinds) - $stock;
        foreach (array_reverse(array_keys($kinds)) as $kind) {
            $less = min(max(0, $over), $kinds[$kind]);
            $kinds[$kind] -= $less;
            $over -= $less;
        }
        if ($over < 0) {
            $kinds[''] = -$over;
        }

        return $kinds === [] ? ['' => 0] : $kinds;
    }
}
