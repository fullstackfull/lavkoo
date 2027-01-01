<?php

namespace App\Services\Fulfillment\Decision\Data;

use App\Enums\Fulfillment\CarrierEnvironment;

/** A branch of a company a merchant signs with. Its address is never that of another branch, and the address of a web page is not that of an interface. */
final readonly class CarrierBranch
{
    /**
     * @param string $country where the merchant's account is, which is neither where goods are sold nor where they go
     * @param array<string, string> $addresses of the interface by environment; an environment that is missing here cannot be called
     * @param list<string> $missing translation keys
     */
    public function __construct(
        public string $code,
        public string $country,
        public string $labelKey,
        public array $addresses = [],
        public ?Evidence $evidence = null,
        public array $missing = [],
    ) {
    }

    public function addressIn(CarrierEnvironment $environment): ?string
    {
        return $this->addresses[$environment->value] ?? null;
    }
}
