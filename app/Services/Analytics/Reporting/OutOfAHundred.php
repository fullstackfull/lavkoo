<?php

namespace App\Services\Analytics\Reporting;

/** The parts of a whole as people out of a hundred: whole people, a hundred together, and whoever is there at all is one of them. */
final class OutOfAHundred
{
    /**
     * @param list<int> $counts
     * @return list<int> as many people for each of the counts
     */
    public static function of(array $counts): array
    {
        $all = array_sum($counts);

        if ($all === 0) {
            return array_map(static fn (): int => 0, $counts);
        }

        $exact = array_map(static fn (int $count): float => 100 * $count / $all, $counts);
        $people = array_map(static fn (float $share): int => $share > 0 ? max(1, (int) floor($share)) : 0, $exact);

        while (($missing = 100 - array_sum($people)) !== 0) {
            $off = array_map(static fn (float $share, int $given): float => $share - $given, $exact, $people);
            // Who has a place because he was there at all keeps it: one too many is taken from the largest.
            $next = $missing > 0 ? array_search(max($off), $off, true) : array_search(max($people), $people, true);
            $people[$next] += $missing <=> 0;
        }

        return $people;
    }
}
