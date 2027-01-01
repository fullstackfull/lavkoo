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
        public ?ChosenWay $way = null,
    ) {
    }
}
