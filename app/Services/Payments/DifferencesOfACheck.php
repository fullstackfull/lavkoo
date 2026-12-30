<?php

namespace App\Services\Payments;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * What a nightly check of the money found, beside what its run before found. A difference nobody has settled is found again every night: it stays on the page
 * of the books, and only one that was not there the last time warns. Kept in a file, because the check itself may not write to the database it reads.
 */
final class DifferencesOfACheck
{
    private const FOLDER = 'private/checks-of-the-money/';

    private const NAMED_AT_MOST = 20;

    /** @var array<string, array<string, list<string>>> kind => id => how much, once for every time the id was found */
    private array $found = [];

    public function __construct(private readonly string $check)
    {
    }

    public function add(string $kind, string $id, float $amount): void
    {
        $this->found[$kind][$id][] = (string) round($amount, 4);
    }

    /** @return array<string, list<string>> kind => ids that were not there the last time, or were there with another amount */
    public function newOnes(): array
    {
        $before = self::read(check: $this->check)['found'] ?? [];
        $new = [];

        foreach ($this->found as $kind => $ids) {
            $unknown = array_filter($ids, static fn (array $amounts, string|int $id): bool => !self::areTheSame($amounts, $before[$kind][$id] ?? []), ARRAY_FILTER_USE_BOTH);
            $new += $unknown === [] ? [] : [$kind => array_map(strval(...), array_keys($unknown))];
        }

        return $new;
    }

    /** @return list<string> what a run prints first: every kind with its count, and the ids, the new ones before the others */
    public function lines(): array
    {
        $new = $this->newOnes();
        $lines = [sprintf('Differences: %d, new since the last run: %d.', self::countOf(kinds: $this->found), self::countOf(kinds: $new))];

        foreach ($this->found as $kind => $ids) {
            $named = array_unique([...($new[$kind] ?? []), ...array_map(strval(...), array_keys($ids))]);
            $lines[] = sprintf('  %s: %d (new: %d): %s%s', $kind, count($ids), count($new[$kind] ?? []), implode(', ', array_slice($named, 0, self::NAMED_AT_MOST)), count($named) > self::NAMED_AT_MOST ? ', ...' : '');
        }

        return $lines;
    }

    /** Where it cannot be kept, the next run warns of all of them again. */
    public function remember(): void
    {
        rescue(fn () => Storage::disk('local')->put(self::fileOf(check: $this->check), json_encode(['at' => now()->toIso8601String(), 'found' => $this->found], JSON_THROW_ON_ERROR)));
    }

    /** @return array{at: Carbon, count: int, kinds: array<string, list<string>>}|null what the last run found, or null where none has looked yet */
    public static function lastFoundBy(string $check): ?array
    {
        $last = self::read(check: $check);

        return $last === null ? null : [
            'at' => Carbon::parse($last['at']),
            'count' => self::countOf(kinds: $last['found']),
            'kinds' => array_map(static fn (array $ids): array => array_map(strval(...), array_keys($ids)), $last['found']),
        ];
    }

    /** @param array<string, array<int|string, mixed>> $kinds */
    private static function countOf(array $kinds): int
    {
        return array_sum(array_map(count(...), $kinds));
    }

    /**
     * @param list<string> $amounts
     * @param list<string> $others
     */
    private static function areTheSame(array $amounts, array $others): bool
    {
        sort($amounts);
        sort($others);

        return $amounts === $others;
    }

    /** @return array{at: string, found: array<string, array<string, list<string>>>}|null */
    private static function read(string $check): ?array
    {
        try {
            $kept = json_decode((string) Storage::disk('local')->get(self::fileOf(check: $check)), true, flags: JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return null;
        }

        return is_array($kept['found'] ?? null) && is_string($kept['at'] ?? null) ? $kept : null;
    }

    private static function fileOf(string $check): string
    {
        return self::FOLDER . str_replace(':', '-', strtok($check, ' ')) . '.json';
    }
}
