<?php

namespace App\Services\Fulfillment\Providers\Entrusted;

/** The place a parcel goes to in the words of its company, and nothing of ours added to them. */
final readonly class EntrustedDestination
{
    /** @param array<string, string> $fields what has to be sent for it, word for word */
    public function __construct(public array $fields, public ?string $identity = null)
    {
    }
}
