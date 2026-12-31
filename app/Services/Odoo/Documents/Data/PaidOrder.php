<?php

namespace App\Services\Odoo\Documents\Data;

use App\Services\OperationalCosts\Support\Money;

/** An order in the money it was sold in. The lines add up to exactly `total`. */
final readonly class PaidOrder
{
    /** @param list<PaidLine> $lines */
    public function __construct(
        public int $id,
        public ?int $customerId,
        public ?int $legalEntityId,
        public string $country,
        public string $currency,
        public int $decimals,
        public Money $total,
        public bool $hasTheTaxInItsPrices,
        public bool $isOfASeller,
        public bool $isATillSale,
        public bool $isFromAMarketplace,
        public bool $isASale,
        public string $placedAt,
        public string $rate,
        public string $paidWith,
        public bool $isPaid,
        public array $lines,
    ) {
    }
}
