<?php

declare(strict_types=1);

namespace Database\Seeders\TestWorld;

use Random\Engine\Mt19937;
use Random\Randomizer;

/** Chance that falls the same way every time for the same seed and the same subject, so that one seed is one world. */
final class Dice
{
    private readonly Randomizer $random;

    public function __construct(int $seed, string $subject)
    {
        $this->random = new Randomizer(new Mt19937(crc32("{$seed}/{$subject}")));
    }

    public function between(int $least, int $most): int
    {
        return $this->random->getInt($least, $most);
    }

    public function happens(int $timesInAHundred): bool
    {
        return $this->random->getInt(1, 100) <= $timesInAHundred;
    }

    /**
     * @template TChoice
     * @param non-empty-array<array-key, TChoice> $choices
     * @return TChoice
     */
    public function oneOf(array $choices): mixed
    {
        return array_values($choices)[$this->random->getInt(0, count($choices) - 1)];
    }

    /** @param non-empty-array<string, int> $weights what may be drawn, and how often of all the weights together */
    public function weighed(array $weights): string
    {
        $drawn = $this->random->getInt(1, array_sum($weights));

        foreach ($weights as $choice => $weight) {
            $drawn -= $weight;
            if ($drawn <= 0) {
                return (string) $choice;
            }
        }

        return (string) array_key_last($weights);
    }

    public function uuid(): string
    {
        $hex = bin2hex($this->random->getBytes(16));

        return sprintf('%s-%s-4%s-8%s-%s', substr($hex, 0, 8), substr($hex, 8, 4), substr($hex, 13, 3), substr($hex, 17, 3), substr($hex, 20, 12));
    }
}
