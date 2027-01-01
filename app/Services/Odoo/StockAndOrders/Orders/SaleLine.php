<?php

namespace App\Services\Odoo\StockAndOrders\Orders;

use App\Services\OperationalCosts\Support\Money;

/** One line of a sale as Odoo is told it. */
final readonly class SaleLine
{
    public const GOODS = 'goods';

    public const DISCOUNT = 'discount';

    public const SHIPPING = 'shipping';

    /**
     * @param list<int>|null $taxes `taxes.id`; empty where the shop charged none, null where it recorded nothing
     * @param string|null $of the line of ours these goods are, as the tax part names it
     */
    public function __construct(
        public string $kind,
        public int $quantity,
        public Money $unitPrice,
        public ?array $taxes,
        public ?int $productId = null,
        public string $variant = '',
        public ?string $of = null,
    ) {
    }

    /** @return list<mixed> */
    public function sign(): array
    {
        return [$this->kind, $this->productId, $this->variant, $this->quantity, $this->unitPrice->toStorage(), $this->taxes];
    }
}
