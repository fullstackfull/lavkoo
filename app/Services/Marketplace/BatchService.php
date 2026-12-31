<?php

namespace App\Services\Marketplace;

use App\Models\BatchMovement;
use App\Models\ProductBatch;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use App\Services\Marketplace\Batches\BatchesFollowTheStock;
use App\Services\Marketplace\Batches\StockCause;
use App\Services\Platform\Policy;

/**
 * Product batches and expiry (Phase 3, Stage C).
 *
 * Until a shop switches on that its batches follow the sales ({@see BatchesFollowTheStock}) they are records a person keeps. Taking a batch off the shelf, because it
 * expired or was called back, always goes through InventoryService as a reasoned `adjustment` like any other change of the stock.
 */
class BatchService
{
    public function __construct(
        private readonly ?InventoryService $inventory = null,
        private readonly ?AuditLogger $audit = null,
        private readonly BatchesFollowTheStock $follow = new BatchesFollowTheStock(),
    ) {
    }

    /** Record a batch. It does not change `current_stock`, which the receipt/adjust paths own. */
    public function addBatch(int|string $productId, ?string $batchNumber, ?string $expiryDate, int $qty, int|string|null $sellerId = null, int|string|null $by = null, ?string $note = null, ?string $variant = null): ProductBatch
    {
        $qty = max(0, $qty);
        $batch = ProductBatch::create([
            'product_id' => $productId,
            'seller_id' => $sellerId ?? $this->shopOf(productId: $productId),
            'batch_number' => $batchNumber,
            'expiry_date' => $expiryDate ?: null,
            'quantity' => $qty,
            'initial_quantity' => $qty,
            'status' => ProductBatch::STATUS_ACTIVE,
            'note' => $note,
            'created_by' => $by,
        ] + (BatchesFollowTheStock::isReady() ? ['variant' => (string) $variant] : []));

        $this->audit?->record(
            action: 'inventory.batch_added',
            subject: ['type' => 'product', 'id' => $productId],
            after: ['batch_id' => $batch->id, 'batch_number' => $batchNumber, 'expiry_date' => $expiryDate, 'quantity' => $qty],
        );

        return $batch;
    }

    /** Active batches expiring within $days from now (including already expired), soonest first. */
    public function expiringSoon(?int $days = null, ?int $productId = null)
    {
        if (!Schema::hasTable('product_batches')) {
            return collect();
        }

        // The marketplace's horizon unless a caller asks for a different one. On a regulated
        // catalogue how far ahead expiring stock is surfaced is an operational decision, and it was
        // a default written twice — here and again in the admin list that calls this.
        $days ??= app(OperationsPolicy::class)->batchExpiryDays();

        $query = ProductBatch::active()
            ->whereNotNull('expiry_date')
            ->whereDate('expiry_date', '<=', now()->addDays($days)->toDateString())
            ->orderBy('expiry_date');

        if ($productId) {
            $query->where('product_id', $productId);
        }

        return $query->get();
    }

    /** Active batches already past their expiry date. */
    public function expired(?int $productId = null)
    {
        if (!Schema::hasTable('product_batches')) {
            return collect();
        }

        $query = ProductBatch::active()
            ->whereNotNull('expiry_date')
            ->whereDate('expiry_date', '<', now()->toDateString())
            ->orderBy('expiry_date');

        if ($productId) {
            $query->where('product_id', $productId);
        }

        return $query->get();
    }

    /**
     * Write off a batch's remaining quantity: remove it from sellable stock through the inventory
     * adjustment path (reason `expiry`), then mark the batch depleted. A batch that sales did not change
     * may say more than the shelf still holds: only what is left is taken, and the answer says how many.
     *
     * @param string|null $variant which variant the batch is of, where the product has several
     *
     * @return array{ok: bool, reason?: string, balance_after?: int, units?: int}
     */
    public function writeOff(ProductBatch $batch, int|string|null $by = null, ?string $variant = null): array
    {
        if ($batch->status !== ProductBatch::STATUS_ACTIVE || $batch->quantity <= 0) {
            return ['ok' => false, 'reason' => 'batch_is_not_active'];
        }

        if ($variant !== null && $this->follow->isOn() && $batch->variant === '') {
            $batch->update(['variant' => $variant]);
        }
        $variant ??= $batch->variant ?: null;
        $units = min($batch->quantity, $this->leftOnTheShelf(batch: $batch, variant: $variant));
        if ($units < 1) {
            $batch->update(['quantity' => 0, 'status' => ProductBatch::STATUS_DEPLETED]);

            return ['ok' => true, 'units' => 0, 'balance_after' => 0];
        }

        $result = ($this->inventory ?? app(InventoryService::class))->adjust(
            productId: $batch->product_id,
            delta: -$units,
            reason: 'expiry',
            note: 'Batch write-off' . ($batch->batch_number ? ' — ' . $batch->batch_number : ''),
            by: $by,
            byType: 'admin',
            variant: $variant,
            cause: StockCause::writeOff(batch: $batch),
        );

        if (!$result['ok']) {
            return $result;   // e.g. adjustment_would_make_stock_negative — leave the batch as it is
        }

        $this->follow->isOn() ? $batch->refresh() : $batch->update(['quantity' => 0, 'status' => ProductBatch::STATUS_DEPLETED]);

        $this->audit?->record(
            action: 'inventory.batch_written_off',
            subject: ['type' => 'product', 'id' => $batch->product_id],
            after: ['batch_id' => $batch->id, 'balance_after' => $result['balance_after'] ?? null],
        );

        return $result + ['units' => $units];
    }

    /**
     * Writes a number and a day on units that already stand on the shelf without them.
     *
     * @return array{ok: bool, reason?: string, batch?: ProductBatch}
     */
    public function nameUnits(int|string $productId, int $units, StockCause $said, ?string $note = null): array
    {
        $result = $this->follow->name(productId: $productId, units: $units, said: $said);
        if ($result['ok']) {
            $note === null || $result['batch']->update(['note' => $note]);
            $this->audit?->record(
                action: 'inventory.batch_added',
                subject: ['type' => 'product', 'id' => $productId],
                after: ['batch_id' => $result['batch']->id, 'batch_number' => $said->batchNumber, 'expiry_date' => $said->expiryDate, 'quantity' => $units],
            );
        }

        return $result;
    }

    /**
     * Calls a batch back: what is left of it leaves the stock, and what comes back from its orders is not sold again. The other way round puts it back.
     *
     * @return array{ok: bool, reason?: string, balance_after?: int}
     */
    public function callBack(ProductBatch $batch, bool $isCalledBack, int|string|null $by = null): array
    {
        if (!$this->follow->isOn()) {
            return ['ok' => false, 'reason' => 'the_batches_do_not_follow_the_sales'];
        }

        return DB::transaction(function () use ($batch, $isCalledBack, $by): array {
            DB::table('products')->where('id', $batch->product_id)->lockForUpdate()->first();
            $batch = ProductBatch::whereKey($batch->id)->lockForUpdate()->firstOrFail();
            if (($batch->status === ProductBatch::STATUS_RECALLED) === $isCalledBack) {
                return ['ok' => false, 'reason' => 'batch_is_not_active'];
            }

            $units = $isCalledBack ? -$batch->quantity : -(int) BatchMovement::where(['batch_id' => $batch->id, 'cause' => BatchMovement::RECALL])->lockForUpdate()->get()->sum('units');
            $result = $units === 0 ? ['ok' => true] : $this->moveCalledBack(batch: $batch, units: $units, by: $by);
            if (!$result['ok']) {
                return $result;
            }
            $batch->update(['status' => $isCalledBack ? ProductBatch::STATUS_RECALLED : ($units > 0 ? ProductBatch::STATUS_ACTIVE : ProductBatch::STATUS_DEPLETED)]);

            $this->audit?->record(
                action: $isCalledBack ? 'inventory.batch_called_back' : 'inventory.batch_released',
                subject: ['type' => 'product', 'id' => $batch->product_id],
                after: ['batch_id' => $batch->id, 'batch_number' => $batch->batch_number, 'units' => abs($units)],
            );

            return $result;
        });
    }

    /** Takes what expired off the shelf, and what came back of a batch that was called back. A product with several kinds whose batch names none waits for a person. */
    public function takeOffWhatMayNotBeSold(int $most = 200): int
    {
        if (!$this->follow->isOn()) {
            return 0;
        }

        $taken = 0;
        $expiredLeave = (bool) app(Policy::class)->get(BatchesFollowTheStock::EXPIRED_LEAVE);
        $batches = ProductBatch::where('quantity', '>', 0)->where(static fn ($query) => $query->where('status', ProductBatch::STATUS_RECALLED)
            ->when($expiredLeave, static fn ($either) => $either->orWhereDate('expiry_date', '<', now()->toDateString())))->orderBy('id')->limit($most)->get();
        foreach ($batches as $batch) {
            $result = $batch->status === ProductBatch::STATUS_RECALLED ? $this->moveCalledBack(batch: $batch, units: -$batch->quantity, by: null) : $this->writeOff(batch: $batch);
            $taken += $result['ok'] ? 1 : 0;
        }

        return $taken;
    }

    private function moveCalledBack(ProductBatch $batch, int $units, int|string|null $by): array
    {
        return ($this->inventory ?? app(InventoryService::class))->adjust(
            productId: $batch->product_id,
            delta: $units,
            reason: 'other',
            note: ($units < 0 ? 'Batch called back' : 'Batch released') . ($batch->batch_number ? ' — ' . $batch->batch_number : ''),
            by: $by,
            variant: $batch->variant ?: null,
            cause: StockCause::recall(batch: $batch),
        );
    }

    private function leftOnTheShelf(ProductBatch $batch, ?string $variant): int
    {
        $product = DB::table('products')->where('id', $batch->product_id)->first();
        $stock = max(0, (int) $product?->current_stock);
        if ($variant === null) {
            return $stock;
        }

        $kind = collect((array) json_decode((string) ($product->variation ?? ''), true))->firstWhere('type', $variant);

        return $kind === null ? $stock : min($stock, max(0, (int) ($kind['qty'] ?? 0)));
    }

    private function shopOf(int|string $productId): ?int
    {
        $product = DB::table('products')->where('id', $productId)->first();

        return ($product->added_by ?? null) === 'seller' ? (int) $product->user_id : null;
    }
}
