<?php

namespace App\Services\Fulfillment\Decision\Data;

use Carbon\CarbonInterface;

/** What a company asks for a parcel, out of a tariff or an offer that is kept here. Amounts are written as decimals in their own currency. */
final readonly class KeptPrice
{
    /** @param array<string, string> $parts what it is made of, by translation key */
    public function __construct(
        public string $amount,
        public string $currency,
        public ?int $days = null,
        public array $parts = [],
        public ?CarbonInterface $until = null,
    ) {
    }
}
