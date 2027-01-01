<?php

namespace App\Services\Geography\Data;

/** Whose list of places is meant. Two accounts, environments or services of one carrier are never one list unless the carrier's contract says so. */
final readonly class CarrierScope
{
    public function __construct(
        public string $carrier,
        public int $accountId,
        public string $environment,
        public string $country,
        public ?string $service = null,
        public ?string $originCountry = null,
    ) {
    }
}
