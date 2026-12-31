<?php

namespace App\Services\Payments\Engine\Data;

/** One field a connector needs on an account. `words` is the key of its name for translate(), `help` the key of where it is found at the provider. */
final readonly class CredentialField
{
    public function __construct(
        public string $name,
        public string $words,
        public bool $isSecret = true,
        public bool $isRequired = true,
        public ?string $help = null,
    ) {
    }
}
