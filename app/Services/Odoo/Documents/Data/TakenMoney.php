<?php

namespace App\Services\Odoo\Documents\Data;

use App\Services\Odoo\Data\LocalRef;
use App\Services\OperationalCosts\Support\Money;

/** One payment that was taken, as far as it paid for one order. */
final readonly class TakenMoney
{
    /** @param Money|null $amount all of the payment, for whatever orders; null where it was promised and not captured */
    public function __construct(
        public LocalRef $ref,
        public ?Money $amount,
        public string $currency,
        public Money $ofTheOrder,
        public string $way,
        public string $takenAt,
    ) {
    }
}
