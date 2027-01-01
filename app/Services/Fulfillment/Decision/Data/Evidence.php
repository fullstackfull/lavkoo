<?php

namespace App\Services\Fulfillment\Decision\Data;

/** Where something about a company is written, which version, and the day somebody read it. */
final readonly class Evidence
{
    /** @param string $source the address of the document, or what it is where it has none */
    public function __construct(public string $source, public string $readOn, public ?string $version = null)
    {
    }

    /** @return array{source: string, version: string|null, read_on: string} */
    public function toArray(): array
    {
        return ['source' => $this->source, 'version' => $this->version, 'read_on' => $this->readOn];
    }
}
