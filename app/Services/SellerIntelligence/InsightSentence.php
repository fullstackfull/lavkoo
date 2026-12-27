<?php

namespace App\Services\SellerIntelligence;

use App\Services\SellerCenter\Copy;
use Stringable;

/**
 * The sentence under a warning, kept as its key and its values.
 *
 * A warning is found by the scheduler, in the scheduler's language, and read later by a person in theirs. So the row keeps what the sentence is
 * made of, and {@see \App\Models\SellerInsight} writes it when somebody reads it.
 */
final class InsightSentence implements Stringable
{
    private const WORDS = 'words';

    private const MINUTES = 'minutes';

    /** @param array<string, mixed> $values a figure or a name as it is, {@see words()} or {@see duration()} where the language decides */
    private function __construct(private readonly string $key, private readonly array $values)
    {
    }

    public static function line(string $key, array $values = []): self
    {
        return new self(key: $key, values: $values);
    }

    public static function choice(string $singularKey, string $pluralKey, int $count, array $values = []): self
    {
        return new self(key: $count === 1 ? $singularKey : $pluralKey, values: $values + ['count' => $count]);
    }

    /** @return array{words: list<string>} */
    public static function words(string ...$keys): array
    {
        return [self::WORDS => array_values($keys)];
    }

    /** @return array{minutes: int} */
    public static function duration(int $minutes): array
    {
        return [self::MINUTES => $minutes];
    }

    /** @param array{key: string, values: array<string, mixed>} $kept */
    public static function from(array $kept): self
    {
        return new self(key: $kept['key'], values: $kept['values']);
    }

    /** @return array{key: string, values: array<string, mixed>} */
    public function toArray(): array
    {
        return ['key' => $this->key, 'values' => $this->values];
    }

    public function __toString(): string
    {
        return Copy::line(key: $this->key, replace: array_map(static fn (mixed $value): mixed => match (true) {
            isset($value[self::WORDS]) && is_array($value) => implode(', ', array_unique(array_map(static fn (string $word): string => (string) translate($word), $value[self::WORDS]))),
            isset($value[self::MINUTES]) && is_array($value) => Copy::duration(minutes: $value[self::MINUTES]),
            default => $value,
        }, $this->values));
    }
}
