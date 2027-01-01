<?php

namespace App\Services\Odoo\Channels\Statements;

/** Reads the days of one file. 03/04/2026 is two days: another day of the same file that can be only one says which, and without it nobody guesses. */
final class DaysOfAStatement
{
    private ?bool $dayComesFirst = null;

    /** @param iterable<string> $written every day the file holds */
    public function __construct(iterable $written)
    {
        foreach ($written as $day) {
            if (preg_match('#^(\d{1,2})/(\d{1,2})/\d{4}#', trim($day), $part) === 1 && ((int) $part[1] > 12 xor (int) $part[2] > 12)) {
                $this->dayComesFirst = (int) $part[1] > 12;
            }
        }
    }

    /** @return string|null as 2026-04-03; null where it is no day, or could be two */
    public function dayOf(string $written): ?string
    {
        $written = trim($written);
        $found = match (true) {
            preg_match('/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})/', $written, $part) === 1 => [$part[1], $part[2], $part[3]],
            preg_match('/^(\d{1,2})[.-](\d{1,2})[.-](\d{4})/', $written, $part) === 1 => [$part[3], $part[2], $part[1]],
            preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})#', $written, $part) === 1 => match (true) {
                $part[1] === $part[2], $this->dayComesFirst === true => [$part[3], $part[2], $part[1]],
                $this->dayComesFirst === false => [$part[3], $part[1], $part[2]],
                default => null,
            },
            preg_match('/^(\d{1,2})[ -]([A-Za-z]{3})[a-z]*[ -](\d{4})/', $written, $part) === 1 => [$part[3], (string) (int) date('n', (int) strtotime('1 ' . $part[2] . ' 2000')), $part[1]],
            default => null,
        };

        return $found !== null && checkdate((int) $found[1], (int) $found[2], (int) $found[0]) ? sprintf('%04d-%02d-%02d', ...$found) : null;
    }
}
