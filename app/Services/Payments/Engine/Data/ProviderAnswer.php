<?php

namespace App\Services\Payments\Engine\Data;

use App\Enums\Payments\PaymentState;

/**
 * What a provider said of one attempt, asked by the server. The engine, not the connector, compares amount, currency, merchant and environment with the
 * frozen route; a figure the provider did not give stays null and is never filled in from ours.
 */
final readonly class ProviderAnswer
{
    /** @param array<string, scalar|null> $keep */
    public function __construct(
        public PaymentState $state,
        public ?string $reference = null,
        public ?int $units = null,
        public ?string $currency = null,
        public ?string $externalMerchant = null,
        public ?string $ourReference = null,
        public ?string $redirectTo = null,
        public ?string $said = null,
        public array $keep = [],
    ) {
    }
}
