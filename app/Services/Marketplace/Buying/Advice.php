<?php

namespace App\Services\Marketplace\Buying;

/** What the shop says about one kind: order so many, or why it names no number. */
final readonly class Advice
{
    public const ORDER = 'order';

    public const TOO_LITTLE_TO_GO_ON = 'too_little';

    public const WOULD_EXPIRE = 'would_expire';

    public const ENOUGH = 'enough';

    /** @param list<array{0: string, 1: array<string, int|float|string>}> $why sentences of the language files, in their order, each with its figures */
    public function __construct(
        public string $says,
        public int $number,
        public ?float $perDay,
        public ?int $daysLeft,
        public array $why,
    ) {
    }
}
