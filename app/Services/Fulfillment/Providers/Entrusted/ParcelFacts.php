<?php

namespace App\Services\Fulfillment\Providers\Entrusted;

/** What a company shows of one parcel. What it does not show is empty and never filled in by us. */
final readonly class ParcelFacts
{
    public function __construct(
        public ?string $remoteId = null,
        public ?string $trackingNumber = null,
        public ?string $trackingUrl = null,
        public ?string $carrierName = null,
        /** The company's own word for where it is, letter for letter as far as it can be read back. */
        public ?string $word = null,
        public ?float $fee = null,
        public ?string $ourNumber = null,
    ) {
    }
}
