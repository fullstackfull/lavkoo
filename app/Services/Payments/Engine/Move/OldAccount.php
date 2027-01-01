<?php

namespace App\Services\Payments\Engine\Move;

/** One account of one country, and whether an equal assignment may take its place. */
final readonly class OldAccount
{
    /**
     * @param list<string> $problems keys for translate(); with any, the account goes on as it was and nothing is made for it
     * @param list<string> $differences what would be chosen otherwise, gateway and column
     */
    public function __construct(public int $accountId, public string $gateway, public string $market, public string $environment, public array $problems = [], public array $differences = [])
    {
    }

    public function isPlain(): bool
    {
        return $this->problems === [];
    }
}
