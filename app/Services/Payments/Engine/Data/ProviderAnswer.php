<?php

namespace App\Services\Payments\Engine\Data;

use App\Enums\Payments\PaymentState;

/**
 * What a provider said of one attempt, asked by the server. The engine, not the connector, compares amount, currency, merchant and environment with the
 * frozen route; a figure the provider did not give stays null and is never filled in from ours. `environment` is `test` or `live` where the provider says
 * which of the two it answers for.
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
        public ?string $environment = null,
        public ?ShownToPay $shown = null,
    ) {
    }

    /** @param array<string, scalar|null> $more */
    public function keeping(array $more): self
    {
        return new self(...[...get_object_vars($this), 'keep' => [...$this->keep, ...$more]]);
    }
}
