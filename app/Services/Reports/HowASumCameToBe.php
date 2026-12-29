<?php

namespace App\Services\Reports;

/**
 * Where the parts of a sum stand when they are drawn one after the other: each begins where the one before it ended, and what is taken away hangs back.
 * Everything is a share of the height of the drawing, from 0 to 100, so the page draws it with its style sheet alone.
 */
final class HowASumCameToBe
{
    /**
     * @param array<string, array{amount: float|int|string, isTakenAway?: bool}> $parts in the order they are told
     * @return array{ground: float, parts: array<string, array{from: float, tall: float, until: float, isTakenAway: bool, isNothing: bool}>, sum: array{from: float, tall: float, until: float, isBelow: bool}}
     */
    public static function drawn(array $parts): array
    {
        $reached = 0.0;
        $lines = [];

        foreach ($parts as $name => $part) {
            $amount = (float) $part['amount'] * (($part['isTakenAway'] ?? false) ? -1 : 1);
            $lines[$name] = ['from' => $reached, 'to' => $reached + $amount];
            $reached += $amount;
        }

        $ends = [0.0, ...array_merge(...array_map(array_values(...), array_values($lines)))];
        $least = min($ends);
        $span = (max($ends) - $least) ?: 1.0;
        $share = static fn (float $amount): float => round(($amount - $least) / $span * 100, 2);

        return [
            'ground' => $share(0.0),
            'parts' => array_map(static fn (array $line): array => [
                'from' => $share(min($line)),
                'tall' => round(abs($line['to'] - $line['from']) / $span * 100, 2),
                'until' => $share($line['to']),
                'isTakenAway' => $line['to'] < $line['from'],
                'isNothing' => $line['to'] === $line['from'],
            ], $lines),
            'sum' => ['from' => $share(min(0.0, $reached)), 'tall' => round(abs($reached) / $span * 100, 2), 'until' => $share($reached), 'isBelow' => $reached < 0],
        ];
    }
}
