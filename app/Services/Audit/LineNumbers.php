<?php

namespace App\Services\Audit;

/** Numbers of lines, written as "5, 7-9". A stretch joins neighbours only: a number that is missing between two lines is none of them. */
final readonly class LineNumbers
{
    private const NONE = 'none';

    /** @param list<array{int, int}> $stretches */
    private function __construct(private array $stretches)
    {
    }

    /** @param iterable<int> $numbers in rising order */
    public static function of(iterable $numbers): self
    {
        $stretches = [];
        foreach ($numbers as $number) {
            $last = array_key_last($stretches);
            if ($last !== null && $stretches[$last][1] === $number - 1) {
                $stretches[$last][1] = $number;
            } else {
                $stretches[] = [$number, $number];
            }
        }

        return new self($stretches);
    }

    public static function read(string $text): self
    {
        preg_match_all('~(\d+)(?:-(\d+))?~', $text, $found, PREG_SET_ORDER);

        return new self(array_map(static fn (array $stretch): array => [(int) $stretch[1], (int) ($stretch[2] ?? $stretch[1])], $found));
    }

    public function has(int $number): bool
    {
        return array_any($this->stretches, static fn (array $stretch): bool => $number >= $stretch[0] && $number <= $stretch[1]);
    }

    public function isEmpty(): bool
    {
        return $this->stretches === [];
    }

    public function __toString(): string
    {
        return $this->isEmpty() ? self::NONE : implode(', ', array_map(static fn (array $stretch): string => implode('-', array_unique($stretch)), $this->stretches));
    }
}
