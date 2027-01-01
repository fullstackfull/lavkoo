<?php

namespace App\Services\Payments\Engine\Data;

/**
 * What one attempt was started through, written before the provider is called and never changed. Whatever the settings say later, the attempt is read,
 * settled, matched and given back by this. No credential is in it: `credentialsVersion` says which ones were used.
 *
 * `externalMerchant` is how the provider itself calls the merchant, and stays when keys are changed; a reference that is unique only inside one merchant
 * is held under it.
 */
final readonly class FrozenRoute
{
    /** @param list<string> $products the provider's products the contract opened, empty where it named none */
    public function __construct(
        public string $market,
        public ?int $company,
        public string $gateway,
        public ?int $accountId,
        public ?int $assignmentId,
        public ?string $externalMerchant,
        public ?string $region,
        public string $environment,
        public ?int $credentialsVersion,
        public ?int $settlementProfileId,
        public int $settingsVersion,
        public string $amount,
        public string $currency,
        public ?int $units,
        public string $channel,
        public ?string $contractCountry = null,
        public ?string $merchantCountry = null,
        public ?string $contractReference = null,
        public ?string $branchCode = null,
        public ?string $orderCountry = null,
        public array $products = [],
        public ?string $ability = null,
        public ?ChosenWay $way = null,
    ) {
    }
}
