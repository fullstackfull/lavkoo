<?php

namespace App\Services\Marketplace\Buying;

/** What the shop says about one kind: order so many, or why it names no number. */
final readonly class Advice
{
    public const ORDER = 'order';

    public const TOO_LITTLE_TO_GO_ON = 'too_little';

    public const WOULD_EXPIRE = 'would_expire';

    public const ENOUGH = 'enough';

    /** @param list<array{0: string, 1: array<string, int|float>}> $why sentences of the language files, in their order, each with its figures */
    public function __construct(
        public string $says,
        public int $number,
        public ?float $perDay,
        public ?int $daysLeft,
        public array $why,
    ) {
    }

    /** @return list<string> the same in the language of the reader, with its days and pieces counted as that language counts them */
    public function inWords(): array
    {
        return array_map(static fn (array $sentence): string => strtr(translate($sentence[0]), collect($sentence[1])->map(static fn (int|float $figure, string $of): string => match ($of) {
            ':rate' => rtrim(rtrim(number_format($figure, 2), '0'), '.'),
            ':days', ':delivery', ':cover', ':reserve' => countOf(of: 'day', count: (int) $figure),
            default => countOf(of: 'piece', count: (int) $figure),
        })->all()), $this->why);
    }
}
