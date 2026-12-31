<?php

namespace App\Services\Search;

use Throwable;

/**
 * Words the shop has said to mean the same, one group in a line: `شامبو = shampoo = غسول شعر`. A search for one finds the others.
 */
class EqualWords
{
    public const SETTING = 'search_equal_words';

    public const MOST_LINES = 500;

    /** @var list<list<string>>|null */
    private ?array $groups = null;

    public function __construct(private readonly ArabicTextNormalizer $normalizer)
    {
    }

    /** @return list<list<string>> */
    public function groups(): array
    {
        return $this->groups ??= $this->read(text: $this->written());
    }

    /** @return list<list<string>> normalised, and only the lines that hold at least two different words */
    public function read(string $text): array
    {
        $groups = [];
        foreach (array_slice(preg_split('/\R/u', $text) ?: [], 0, self::MOST_LINES) as $line) {
            $group = array_values(array_unique(array_filter(array_map($this->normalizer->normalize(...), explode('=', $line)), static fn (string $word): bool => $word !== '')));
            if (count($group) > 1) {
                $groups[] = $group;
            }
        }

        return $groups;
    }

    /** As the shop wrote them. */
    public function written(): string
    {
        try {
            $stored = getWebConfig(name: self::SETTING);
        } catch (Throwable) {
            return '';
        }

        return is_string($stored) ? $stored : '';
    }
}
