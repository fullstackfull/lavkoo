<?php

namespace App\Services\Analytics\Reporting;

/** Rooms of a floor, each as large as what it holds: rows are laid along the shorter wall for as long as that makes the rooms squarer. All measures are hundredths of the floor. */
final class FloorPlan
{
    /**
     * @param list<int|float> $sizes the largest first, none of them zero
     * @param float $wide how many times wider than high the floor is
     * @return list<array{x: float, y: float, w: float, h: float}>
     */
    public static function of(array $sizes, float $wide): array
    {
        $all = array_sum($sizes);

        if ($all <= 0) {
            return [];
        }

        $rest = array_map(static fn (int|float $size): float => $size / $all * $wide, $sizes);
        $free = ['x' => 0.0, 'y' => 0.0, 'w' => $wide, 'h' => 1.0];
        $rooms = [];

        while ($rest !== []) {
            $wall = min($free['w'], $free['h']);
            $many = 1;

            while ($many < count($rest) && self::longest(array_slice($rest, 0, $many + 1), $wall) <= self::longest(array_slice($rest, 0, $many), $wall)) {
                $many++;
            }

            $row = array_splice($rest, 0, $many);
            $deep = array_sum($row) / $wall;
            $isAlongTheSide = $free['w'] >= $free['h'];
            $at = 0.0;

            foreach ($row as $size) {
                $long = $size / $deep;
                $rooms[] = $isAlongTheSide
                    ? ['x' => $free['x'], 'y' => $free['y'] + $at, 'w' => $deep, 'h' => $long]
                    : ['x' => $free['x'] + $at, 'y' => $free['y'], 'w' => $long, 'h' => $deep];
                $at += $long;
            }

            $free = $isAlongTheSide
                ? ['x' => $free['x'] + $deep, 'y' => $free['y'], 'w' => $free['w'] - $deep, 'h' => $free['h']]
                : ['x' => $free['x'], 'y' => $free['y'] + $deep, 'w' => $free['w'], 'h' => $free['h'] - $deep];
        }

        return array_map(static fn (array $room): array => [
            'x' => round($room['x'] / $wide * 100, 2), 'y' => round($room['y'] * 100, 2), 'w' => round($room['w'] / $wide * 100, 2), 'h' => round($room['h'] * 100, 2),
        ], $rooms);
    }

    /** @param list<float> $row */
    private static function longest(array $row, float $wall): float
    {
        $sum = array_sum($row);

        return max($wall ** 2 * max($row) / $sum ** 2, $sum ** 2 / ($wall ** 2 * min($row)));
    }
}
