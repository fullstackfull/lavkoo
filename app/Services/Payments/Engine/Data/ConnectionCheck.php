<?php

namespace App\Services\Payments\Engine\Data;

/** Looked at without taking money, registering an address or changing anything at the provider. `asked` is false where only the shape of the fields was looked at. */
final readonly class ConnectionCheck
{
    public function __construct(public bool $asked, public bool $passed, public string $words, public ?string $externalMerchant = null)
    {
    }
}
