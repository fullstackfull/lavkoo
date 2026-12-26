<?php

namespace Tests\Support\PublicAnswers;

/**
 * Values nobody would write by hand, one for every column of every row of the shop, so that an answer which holds one says which column it was
 * read from. A word is seven letters; an amount and a count are six figures, recognised with and without the comma of the thousands.
 */
final class Marks
{
    public const WORD_LENGTH = 7;

    public const NUMBER_LENGTH = 6;

    private const FIRST_NUMBER = 612_407;

    /** Apart from each other by a prime, so that a sum, a rounding or a neighbour of one mark is not another mark. */
    private const STEP = 37;

    /** @var array<int|string, Mark> */
    private array $marks = [];

    /** @var array<string, Mark> */
    private array $planted = [];

    private int $words = 0;

    private int $numbers = 0;

    public function word(string $column, string $owner): string
    {
        $word = 'qz' . str_pad(base_convert((string) (++$this->words * 7), 10, 36), self::WORD_LENGTH - 2, '0', STR_PAD_LEFT);
        $this->marks[$word] = new Mark(column: $column, owner: $owner);

        return $word;
    }

    public function number(string $column, string $owner): int
    {
        $number = self::FIRST_NUMBER + self::STEP * $this->numbers++;
        $this->marks[$number] = new Mark(column: $column, owner: $owner);

        return $number;
    }

    /** A value the shop needs in a shape of its own, such as a telephone number, watched for as it is. */
    public function plant(string $value, string $column, string $owner): void
    {
        $this->planted[$value] = new Mark(column: $column, owner: $owner);
    }

    /** @return list<Mark> each mark the text holds, once */
    public function in(string $text): array
    {
        preg_match_all('/qz[0-9a-z]{5}/', $text, $words);
        preg_match_all('/(?<![0-9a-zA-Z.#&;%_-])[6-9]\d\d,?\d{3}(?![0-9a-zA-Z_-])/', $text, $numbers);
        $found = [];
        foreach ([...$words[0], ...str_replace(',', '', $numbers[0])] as $value) {
            if (isset($this->marks[$value])) {
                $found[$value] = $this->marks[$value];
            }
        }

        foreach ($this->planted as $value => $mark) {
            if (str_contains($text, ltrim((string) $value, '+'))) {
                $found[$value] = $mark;
            }
        }

        return array_values($found);
    }
}
