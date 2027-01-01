<?php

namespace App\Services\Odoo\Documents\Data;

use App\Services\OperationalCosts\Support\Money;

/** One line of an order in the money the customer paid: what they paid for it with its tax, after every discount, to the last unit of the currency. */
final readonly class PaidLine
{
    public const GOODS = 'goods';
    public const SHIPPING = 'shipping';

    /** @param Money|null $chargedTax the tax the order says is in it; null where the order does not say */
    public function __construct(
        public string $kind,
        public string $line,
        public ?int $productId,
        public string $variant,
        public string $name,
        public int $quantity,
        public Money $paid,
        public Money $discount,
        public ?Money $chargedTax,
    ) {
    }
}
