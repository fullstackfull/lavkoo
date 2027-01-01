<?php

namespace App\Services\Payments\Panel\Data;

use SensitiveParameter;

final readonly class NewMerchantAccount
{
    /** @param array<string, string|null> $secrets */
    public function __construct(
        public string $gateway,
        public string $label,
        public int $companyId,
        public string $country,
        public string $environment,
        public ?string $region,
        public ?string $externalMerchant,
        public bool $isSharedOutside,
        #[SensitiveParameter] private array $secrets,
        public ContractFacts $contract = new ContractFacts(),
    ) {
    }

    /** @return array<string, string|null> */
    public function secrets(): array
    {
        return $this->secrets;
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return ['gateway' => $this->gateway, 'label' => $this->label, 'secrets' => array_keys($this->secrets)];
    }
}
