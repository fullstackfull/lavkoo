<?php

namespace App\Services\Payments\Panel\Data;

/** A merchant account as a page may show it: the names of the keys it holds, and none of them. */
final readonly class AccountCard
{
    /**
     * @param list<string> $keysHeld names of the credential fields that are stored
     * @param bool $isGoverned false for an account of the old way, which the pages show and do not assign
     */
    public function __construct(
        public int $id,
        public string $gateway,
        public string $label,
        public ?int $companyId,
        public ?string $companyName,
        public ?string $country,
        public string $environment,
        public ?string $region = null,
        public ?string $externalMerchant = null,
        public array $keysHeld = [],
        public bool $isVerified = false,
        public bool $isGoverned = true,
        public bool $isSharedOutside = false,
        public ?string $notifyAt = null,
        public ?string $returnTo = null,
        public ContractFacts $contract = new ContractFacts(),
    ) {
    }

    public function isTest(): bool
    {
        return $this->environment !== 'live';
    }
}
