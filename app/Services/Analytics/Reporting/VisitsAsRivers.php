<?php

namespace App\Services\Analytics\Reporting;

/**
 * The visits as water: every source springs at the one side, as wide as the visits it brought, and runs into one of three mouths at the other, which are how a visit can end: at its first page, after
 * looking around, or with an order. The field is 1000 by 1000 and the page stretches it to its room, so every place is given in hundredths of its height as well.
 */
final class VisitsAsRivers
{
    public const ORDERED = 'ordered';

    public const LOOKED = 'looked';

    public const LEFT = 'left';

    private const SPRINGS = 6;

    private const SIZE = 1000.0;

    private const BETWEEN_SPRINGS = 26.0;

    private const BETWEEN_MOUTHS = 90.0;

    /**
     * @param list<array<string, mixed>> $rows lines of AnalyticsReporting::breakdown()
     * @param array<string, int> $bought source => visits that bought something, RealTraffic::visitsThatBought(); a visit with two orders is one visit
     * @return array{springs: list<array{key: ?string, visits: int, at: float}>, mouths: array<string, array{visits: int, at: float}>, arms: list<array{spring: int, mouth: string, visits: int, path: string}>}
     */
    public static function drawn(array $rows, array $bought): array
    {
        $springs = self::springsOf(rows: $rows, bought: $bought);
        $visits = max(1, array_sum(array_column($springs, 'visits')));
        $wide = (self::SIZE - self::BETWEEN_SPRINGS * max(0, count($springs) - 1)) / $visits;
        $wideAtTheMouth = (self::SIZE - self::BETWEEN_MOUTHS * 2) / $visits;
        $arrived = [self::ORDERED => 0, self::LOOKED => 0, self::LEFT => 0];

        foreach ($springs as $spring) {
            foreach ($spring['ends'] as $mouth => $count) {
                $arrived[$mouth] += $count;
            }
        }

        [$mouths, $beds, $at] = [[], [], 0.0];
        foreach ($arrived as $mouth => $count) {
            $beds[$mouth] = $at;
            $mouths[$mouth] = ['visits' => $count, 'at' => round(($at + $count * $wideAtTheMouth / 2) / self::SIZE * 100, 2)];
            $at += $count * $wideAtTheMouth + self::BETWEEN_MOUTHS;
        }

        [$arms, $at] = [[], 0.0];
        foreach ($springs as $index => $spring) {
            $springs[$index]['at'] = round(($at + $spring['visits'] * $wide / 2) / self::SIZE * 100, 2);
            foreach ($spring['ends'] as $mouth => $count) {
                if ($count > 0) {
                    $arms[] = ['spring' => $index, 'mouth' => $mouth, 'visits' => $count, 'path' => self::arm(from: $at, to: $beds[$mouth], wide: $count * $wide, wideAtTheMouth: $count * $wideAtTheMouth)];
                    $at += $count * $wide;
                    $beds[$mouth] += $count * $wideAtTheMouth;
                }
            }
            $at += self::BETWEEN_SPRINGS;
        }

        return ['springs' => array_map(static fn (array $spring): array => array_diff_key($spring, ['ends' => true]), $springs), 'mouths' => $mouths, 'arms' => $arms];
    }

    /** @return list<array{key: ?string, visits: int, ends: array<string, int>}> the largest by name, and the others together as the last */
    private static function springsOf(array $rows, array $bought): array
    {
        $springs = [];
        $rows = array_values(array_filter($rows, static fn (array $row): bool => $row['sessions'] > 0));

        $areMany = count($rows) > self::SPRINGS + 1;

        foreach ($rows as $index => $row) {
            $isOneOfTheRest = $areMany && $index >= self::SPRINGS;
            $place = $isOneOfTheRest ? self::SPRINGS : $index;
            $ordered = min($bought[$row['key']] ?? 0, $row['sessions']);
            $left = min((int) round($row['sessions'] * ($row['bounce_rate'] ?? 0) / 100), $row['sessions'] - $ordered);
            $sofar = $springs[$place] ?? ['key' => $isOneOfTheRest ? null : (string) $row['key'], 'visits' => 0, 'ends' => [self::ORDERED => 0, self::LOOKED => 0, self::LEFT => 0]];
            $sofar['visits'] += $row['sessions'];
            $sofar['ends'][self::ORDERED] += $ordered;
            $sofar['ends'][self::LEFT] += $left;
            $sofar['ends'][self::LOOKED] += $row['sessions'] - $left - $ordered;
            $springs[$place] = $sofar;
        }

        return array_values($springs);
    }

    private static function arm(float $from, float $to, float $wide, float $wideAtTheMouth): string
    {
        $n = static fn (float $place): string => (string) round($place, 1);

        return 'M0 ' . $n($from) . ' C420 ' . $n($from) . ' 560 ' . $n($to) . ' 1000 ' . $n($to)
            . ' L1000 ' . $n($to + $wideAtTheMouth) . ' C560 ' . $n($to + $wideAtTheMouth) . ' 420 ' . $n($from + $wide) . ' 0 ' . $n($from + $wide) . ' Z';
    }
}
