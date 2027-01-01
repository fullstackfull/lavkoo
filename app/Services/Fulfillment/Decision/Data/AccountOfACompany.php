<?php

namespace App\Services\Fulfillment\Decision\Data;

/**
 * Which account is meant: a company and the number of a row, never a country. A number says nothing without its company. Zero is the account a company that
 * stood before has for the whole platform while nobody has set it up.
 */
final readonly class AccountOfACompany
{
    public function __construct(public string $provider, public int $id)
    {
    }

    public function key(): string
    {
        return $this->provider . ':' . $this->id;
    }

    public static function ofKey(string $key): ?self
    {
        return preg_match('/^([a-z0-9_]{1,40}):(\d{1,18})$/', $key, $parts) === 1 ? new self(provider: $parts[1], id: (int) $parts[2]) : null;
    }

    public function is(?self $other): bool
    {
        return $other !== null && $this->key() === $other->key();
    }
}
