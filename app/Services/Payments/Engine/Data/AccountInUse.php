<?php

namespace App\Services\Payments\Engine\Data;

use SensitiveParameter;

/** A merchant account with its credentials open, handed to a connector for one call. Never stored, logged, serialised or shown. */
final readonly class AccountInUse
{
    /** @param array<string, string> $credentials */
    public function __construct(
        public ?int $id,
        public string $gateway,
        public string $environment,
        public ?string $region,
        public ?string $externalMerchant,
        #[SensitiveParameter] private array $credentials,
    ) {
    }

    public function secret(string $name): ?string
    {
        return $this->credentials[$name] ?? null;
    }

    public function isTest(): bool
    {
        return $this->environment !== 'live';
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return ['id' => $this->id, 'gateway' => $this->gateway, 'environment' => $this->environment, 'credentials' => array_keys($this->credentials)];
    }

    public function __serialize(): array
    {
        throw new \LogicException('A merchant account with open credentials is not stored.');
    }
}
