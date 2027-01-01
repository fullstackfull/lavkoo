<?php

namespace App\Services\Fulfillment\Decision\Data;

/** Why something is not so, and what can be done about it. Both are keys of `translate()`, so a page, the app and a kept decision say it in the reader's words. */
final readonly class Reason
{
    /** @param array<string, string|int|float> $with what stands in the sentence; never a customer's name, telephone or address */
    public function __construct(public string $key, public array $with = [], public ?string $repairKey = null)
    {
    }

    public function text(): string
    {
        return self::say($this->key, $this->with);
    }

    public function repair(): ?string
    {
        return $this->repairKey === null ? null : self::say($this->repairKey, $this->with);
    }

    /** @return array{key: string, with: array<string, string|int|float>, repair: string|null} */
    public function toArray(): array
    {
        return ['key' => $this->key, 'with' => $this->with, 'repair' => $this->repairKey];
    }

    /** @param array{key: string, with?: array<string, string|int|float>, repair?: string|null} $kept */
    public static function fromArray(array $kept): self
    {
        return new self(key: $kept['key'], with: $kept['with'] ?? [], repairKey: $kept['repair'] ?? null);
    }

    /** @param array<string, string|int|float> $with */
    private static function say(string $key, array $with): string
    {
        $words = [];
        foreach ($with as $name => $value) {
            $words[':' . $name] = (string) $value;
        }

        return strtr(translate($key), $words);
    }
}
