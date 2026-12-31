<?php

namespace App\Services\Marketplace\Batches;

use App\Models\BatchMovement;
use App\Models\ProductBatch;

/** Why the stock of a product moved, as far as its batches have to know. A change that says nothing is a count. */
final readonly class StockCause
{
    private function __construct(
        public string $kind,
        public ?int $orderId = null,
        public string $variant = '',
        public bool $onlyWhatMayBeSold = false,
        public ?int $batchId = null,
        public ?string $batchNumber = null,
        public ?string $expiryDate = null,
        public ?int $warehouseId = null,
        public ?string $referenceType = null,
        public ?int $referenceId = null,
    ) {
    }

    public static function count(): self
    {
        return new self(kind: BatchMovement::COUNT);
    }

    public static function opening(): self
    {
        return new self(kind: BatchMovement::OPENING);
    }

    /** Units that leave for an order or come back from it. Whether it is refused when only expired units are left is asked before the money is taken and never after. */
    public static function order(int|string|null $orderId, ?string $variant = null, bool $onlyWhatMayBeSold = false): self
    {
        return new self(kind: BatchMovement::SALE, orderId: $orderId === null ? null : (int) $orderId, variant: (string) $variant, onlyWhatMayBeSold: $onlyWhatMayBeSold);
    }

    /** @param array{number?: ?string, expiry?: ?string, warehouse?: int|string|null} $batch what is written on the boxes that came */
    public static function receipt(array $batch = [], ?string $variant = null, ?string $referenceType = null, int|string|null $referenceId = null): self
    {
        return new self(
            kind: BatchMovement::RECEIPT,
            variant: (string) $variant,
            batchNumber: filled($batch['number'] ?? null) ? trim($batch['number']) : null,
            expiryDate: filled($batch['expiry'] ?? null) ? $batch['expiry'] : null,
            warehouseId: filled($batch['warehouse'] ?? null) ? (int) $batch['warehouse'] : null,
            referenceType: $referenceType,
            referenceId: $referenceId === null ? null : (int) $referenceId,
        );
    }

    public static function writeOff(ProductBatch $batch): self
    {
        return new self(kind: BatchMovement::WRITE_OFF, variant: (string) $batch->variant, batchId: $batch->id);
    }

    public static function recall(ProductBatch $batch): self
    {
        return new self(kind: BatchMovement::RECALL, variant: (string) $batch->variant, batchId: $batch->id);
    }
}
