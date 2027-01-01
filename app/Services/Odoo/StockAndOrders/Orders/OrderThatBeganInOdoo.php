<?php

namespace App\Services\Odoo\StockAndOrders\Orders;

use App\Services\Odoo\StockAndOrders\Support\Refs;
use App\Services\OperationalCosts\Support\Money;

/** A sale of Odoo read into what an order of ours needs, once nothing about it is in doubt. */
final readonly class OrderThatBeganInOdoo
{
    /** @param list<array{there: int, product: int, variant: string, units: int, price: Money, tax: Money}> $lines without tax, by the unit */
    public function __construct(
        public string $number,
        public int $customerId,
        public ?int $addressId,
        public string $country,
        public ?string $currency,
        public array $lines,
        public Money $discount,
        public Money $shipping,
        public Money $tax,
        public Money $total,
    ) {
    }

    public static function subjectOf(int $remoteId): string
    {
        return Refs::SALE . ':' . $remoteId;
    }
}
