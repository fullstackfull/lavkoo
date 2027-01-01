<?php

namespace App\Services\Payments\Settlements\Data;

use App\Services\Payments\Settlements\Enums\LineKind;

/** One line of a statement as the general import keeps it. The amount is signed as the shop sees it; what the provider did not say is null. */
final readonly class ProviderLine
{
    /**
     * @param string $key names the line for good, whichever file or connection it came by
     * @param string|null $providerReference what the provider calls the payment, refund or dispute
     * @param string|null $ourReference what we sent the provider when it was asked
     */
    public function __construct(
        public string $key,
        public string $statement,
        public LineKind $kind,
        public string $currency,
        public string $amount,
        public ?string $happenedOn = null,
        public ?string $providerReference = null,
        public ?string $ourReference = null,
        public string $label = '',
        public ?string $originalCurrency = null,
        public ?string $originalAmount = null,
        public ?string $rate = null,
    ) {
    }
}
