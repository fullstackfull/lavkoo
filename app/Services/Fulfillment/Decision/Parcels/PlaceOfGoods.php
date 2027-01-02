<?php

namespace App\Services\Fulfillment\Decision\Parcels;

use App\Services\Fulfillment\Decision\Data\AccountOfACompany;
use App\Services\Fulfillment\Decision\Data\Reason;

/** Where a line lies. Goods of one place leave as one parcel. What is not known stays null and is never filled with a default. */
final readonly class PlaceOfGoods
{
    public const OWN = 'own';
    public const OF_A_SELLER = 'of_a_seller';
    public const IN_A_STORE = 'in_a_store';
    public const OF_A_SUPPLIER = 'of_a_supplier';

    /**
     * @param string|null $from the country they leave from
     * @param Reason|null $why one of several warehouses was taken, or none could be
     */
    public function __construct(public ?string $from = null, public ?int $warehouseId = null, public ?AccountOfACompany $heldBy = null, public bool $isSuppliedByHolder = false, public ?Reason $why = null)
    {
    }

    /** What a parcel is called among those of its order. */
    public function key(): string
    {
        return match (true) {
            $this->heldBy !== null => $this->heldBy->key(),
            $this->warehouseId !== null => 'w' . $this->warehouseId,
            default => 'from' . $this->from,
        };
    }

    public function isCertain(): bool
    {
        return $this->from !== null && ($this->heldBy !== null || $this->warehouseId !== null);
    }

    public function stockKind(int $sellerId): string
    {
        return match (true) {
            $this->isSuppliedByHolder => self::OF_A_SUPPLIER,
            $this->heldBy !== null => self::IN_A_STORE,
            $sellerId > 0 => self::OF_A_SELLER,
            default => self::OWN,
        };
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['from' => $this->from, 'warehouse_id' => $this->warehouseId, 'held_by' => $this->heldBy?->key(), 'supplied' => $this->isSuppliedByHolder, 'why' => $this->why?->toArray()];
    }

    /** @param array<string, mixed> $kept */
    public static function fromArray(array $kept): self
    {
        return new self($kept['from'] ?? null, $kept['warehouse_id'] ?? null, AccountOfACompany::ofKey((string) ($kept['held_by'] ?? '')), (bool) ($kept['supplied'] ?? false), isset($kept['why']) ? Reason::fromArray($kept['why']) : null);
    }
}
