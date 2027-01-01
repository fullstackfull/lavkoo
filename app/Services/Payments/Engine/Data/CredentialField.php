<?php

namespace App\Services\Payments\Engine\Data;

/**
 * One field a connector needs on an account. `words` is the key of its name for translate(), `help` the key of where it is found at the provider. `regions`
 * names the regions of the provider whose accounts have it; empty is all of them.
 */
final readonly class CredentialField
{
    /** @param list<string> $regions */
    public function __construct(
        public string $name,
        public string $words,
        public bool $isSecret = true,
        public bool $isRequired = true,
        public ?string $help = null,
        public array $regions = [],
    ) {
    }

    /** While no region is chosen, a field of some regions alone is not asked for. */
    public function isOf(?string $region): bool
    {
        return $this->regions === [] || in_array($region, $this->regions, true);
    }
}
