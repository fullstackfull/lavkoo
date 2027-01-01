<?php

namespace App\Services\Marketplace\Buying;

/** What is known of one kind of a product, or of a product that comes in one kind, before anything is worked out from it. */
final class Kind
{
    public int $promised = 0;

    public int $keptByOrders = 0;

    public int $coming = 0;

    public int $drafted = 0;

    public int $sold30 = 0;

    public int $sold90 = 0;

    public int $days30 = 0;

    public int $days90 = 0;

    public ?int $supplierId = null;

    public ?int $deliveryDays = null;

    public ?int $smallestOrder = null;

    public ?int $cartonOf = null;

    public ?float $lastCost = null;

    public ?string $lastCostMoney = null;

    /** @var list<array{units: int, days: int}> the units with a day on them and how many days are left until it, the nearest first */
    public array $dated = [];

    /** How many days a delivery of it keeps, as the last one did; null for goods without a day. */
    public ?int $keepsDays = null;

    /** @param int|null $lowAt the figure written on the product at which it is ordered again, where it is known for this kind */
    public function __construct(
        public readonly int $productId,
        public readonly string $variant,
        public readonly string $sku,
        public readonly int $stock,
        public readonly ?int $lowAt,
        public readonly ?string $country,
    ) {
    }

    /** What may still be sold of the shelf. */
    public function free(): int
    {
        return max(0, $this->stock - $this->promised);
    }

    /** What no longer has to be ordered, because somebody did or wrote it down. */
    public function held(): int
    {
        return $this->coming + $this->drafted;
    }

    public function key(): string
    {
        return $this->productId . '|' . $this->variant;
    }
}
