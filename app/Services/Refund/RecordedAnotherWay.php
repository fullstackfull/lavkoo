<?php

namespace App\Services\Refund;

use App\Services\OperationalCosts\Support\Money;

/** One record of an order that says its money went back another way than through the gateway that took it. */
final readonly class RecordedAnotherWay
{
    public string $name;

    public function __construct(
        public GivenBack $what,
        public int $orderId,
        public string $way,
        /** In the amounts the order is stored in. */
        public Money $stored,
        /** In the money of the payment. */
        public Money $amount,
        /** The wallet's own ledger says that the customer has it, so nobody can say that they have not. */
        public bool $isInTheWallet,
    ) {
        $this->name = $what->type . '-' . $what->id;
    }
}
