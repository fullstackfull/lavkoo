<?php

namespace App\Services\Monitoring\Support;

/** The arc a request is drawn on as a flight: it leaves at the left when the request came and lands at the right when it was answered. Its width is time, so a place on it is a moment. */
final class FlightPath
{
    private const LEFT = 3.0;
    private const RIGHT = 97.0;
    private const GROUND = 88.0;
    private const PULL = -44.0;

    /** @return array{0: float, 1: float} the place of a moment, in per cent of the way, on a field of 100 by 100 */
    public static function at(float $percent): array
    {
        $part = max(0.0, min(100.0, $percent)) / 100;
        $rest = 1 - $part;

        return [
            round(self::LEFT + (self::RIGHT - self::LEFT) * $part, 2),
            round(self::GROUND * ($rest ** 2 + $part ** 2) + 2 * $part * $rest * self::PULL, 2),
        ];
    }

    /** The piece of the arc between two moments, as the points of a line. */
    public static function between(float $from, float $to): string
    {
        $pieces = max(2, (int) ceil(abs($to - $from) / 2));

        return implode(' ', array_map(
            static fn (int $piece): string => implode(',', self::at(percent: $from + ($to - $from) * $piece / $pieces)),
            range(0, $pieces),
        ));
    }
}
