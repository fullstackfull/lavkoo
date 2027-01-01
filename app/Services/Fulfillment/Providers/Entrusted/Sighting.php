<?php

namespace App\Services\Fulfillment\Providers\Entrusted;

/** What came of looking for something at a company: it is there, the company says it is not, or nothing can be concluded. */
final readonly class Sighting
{
    private const FOUND = 'found';
    private const ABSENT = 'absent';
    private const UNKNOWN = 'unknown';

    private function __construct(private string $kind, public ?ParcelFacts $facts = null, public ?string $message = null)
    {
    }

    public static function found(ParcelFacts $facts): self
    {
        return new self(self::FOUND, $facts);
    }

    public static function absent(): self
    {
        return new self(self::ABSENT);
    }

    public static function unknown(?string $message): self
    {
        return new self(self::UNKNOWN, message: $message);
    }

    public function isFound(): bool
    {
        return $this->kind === self::FOUND;
    }

    public function isAbsent(): bool
    {
        return $this->kind === self::ABSENT;
    }
}
