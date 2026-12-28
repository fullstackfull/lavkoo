<?php

namespace App\Services\Reports;

/**
 * A sum drawn as water: what comes in flows together from the start, what is given away leaves on the way, and what is left reaches the end. Every
 * width is the share of the whole, on a field of 1000 by 300 that the page stretches to the room it has.
 */
final class HowARiverDivides
{
    private const WIDE = 128.0;

    private const TOP = 46.0;

    private const HEIGHT = 300.0;

    private const JOINED = 270.0;

    /**
     * @param array<string, float|int|string> $sources
     * @param array<string, float|int|string> $branches
     * @return array{sources: array<string, array{path: ?string, at: float}>, branches: array<string, array{path: ?string, at: float}>, stream: ?string, end: float, left: float}
     */
    public static function drawn(array $sources, array $branches): array
    {
        $sources = array_map(static fn (float|int|string $amount): float => max(0.0, (float) $amount), $sources);
        $branches = array_map(static fn (float|int|string $amount): float => max(0.0, (float) $amount), $branches);
        $whole = max(array_sum($sources), array_sum($branches));
        $wide = static fn (float $amount): float => $whole > 0 ? $amount / $whole * self::WIDE : 0.0;

        [$joined, $bed] = [[], self::TOP];
        foreach (array_keys($sources) as $index => $name) {
            $at = self::HEIGHT * ($index + .5) / max(1, count($sources));
            $width = $wide($sources[$name]);
            $joined[$name] = ['at' => round($at / self::HEIGHT * 100, 2), 'path' => $width > 0 ? self::joining(from: $at - $width / 2, to: $bed, width: $width) : null];
            $bed += $width;
        }

        $edge = ['M' . self::JOINED . ' ' . self::TOP, 'L1000 ' . self::TOP];
        $steps = ['L' . self::JOINED . ' ' . self::n($bed)];
        $leaving = [];
        foreach (array_keys($branches) as $index => $name) {
            $start = self::JOINED + 40 + $index * 160;
            $width = $wide($branches[$name]);
            $leaving[$name] = ['at' => round(($start + 64) / 10, 2), 'path' => $width > 0 ? self::leaving(from: $start, bed: $bed, width: $width) : null];
            array_push($steps, 'L' . $start . ' ' . self::n($bed), 'L' . $start . ' ' . self::n($bed - $width));
            $bed -= $width;
        }
        $steps[] = 'L1000 ' . self::n($bed);

        return [
            'sources' => $joined,
            'branches' => $leaving,
            'stream' => $whole > 0 ? implode(' ', [...$edge, ...array_reverse($steps)]) . ' Z' : null,
            'end' => round((self::TOP + max(0.0, $bed - self::TOP) / 2) / self::HEIGHT * 100, 2),
            'left' => $whole > 0 ? round(max(0.0, $bed - self::TOP) / self::WIDE * 100, 2) : 0.0,
        ];
    }

    private static function joining(float $from, float $to, float $width): string
    {
        [$half, $end] = [self::JOINED / 2, self::JOINED + 1];

        return 'M0 ' . self::n($from) . " C{$half} " . self::n($from) . " {$half} " . self::n($to) . " {$end} " . self::n($to)
            . " L{$end} " . self::n($to + $width) . " C{$half} " . self::n($to + $width) . " {$half} " . self::n($from + $width) . ' 0 ' . self::n($from + $width) . ' Z';
    }

    private static function leaving(float $from, float $bed, float $width): string
    {
        [$inner, $outer] = [$from + 64, $from + 64 + $width * .62];

        return 'M' . self::n($from) . ' ' . self::n($bed - $width)
            . ' C' . self::n($from + 40) . ' ' . self::n($bed - $width) . ' ' . self::n($outer) . ' ' . self::n($bed - $width * .3) . ' ' . self::n($outer) . ' ' . self::HEIGHT
            . ' L' . self::n($inner) . ' ' . self::HEIGHT
            . ' C' . self::n($inner) . ' ' . self::n($bed + 34) . ' ' . self::n($from + 34) . ' ' . self::n($bed) . ' ' . self::n($from) . ' ' . self::n($bed) . ' Z';
    }

    private static function n(float $place): string
    {
        return (string) round($place, 1);
    }
}
