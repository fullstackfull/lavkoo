<?php

namespace App\Services\CourierCash;

use App\Models\Order;
use App\Services\OperationalCosts\Support\Money;

/** What one courier took at the door of one order, and how much of it has reached the shop. */
final readonly class CashOfAnOrder
{
    public function __construct(
        public Order $order,
        public string $currency,
        public Money $taken,
        public Money $received,
        public bool $hasArrived,
        public ?string $tracking,
    ) {
    }

    /** Below nothing when the courier paid more than it took. */
    public function left(): Money
    {
        return $this->taken->minus($this->received);
    }
}
