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
     * @param string $key the line of ours: its number for goods, a word of its own for what the shop keeps on the order itself. The same for as long as the line stands
     * @param string|null $name what the customer bought, as it was called then
     */
    public function __construct(
        public string $kind,
        public string $key,
        public int $quantity,
        public Money $unitPrice,
        public ?array $taxes,
        public ?int $productId = null,
        public string $variant = '',
        public ?string $name = null,
    ) {
    }

    /** @return list<mixed> */
    public function sign(): array
    {
        return [$this->kind, $this->productId, $this->variant, $this->quantity, $this->unitPrice->toStorage(), $this->taxes];
    }
}
