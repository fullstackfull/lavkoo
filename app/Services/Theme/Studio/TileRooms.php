<?php

namespace App\Services\Theme\Studio;

/**
 * Lays the tiles of a mosaic out the way the browser does and says how many columns each of them takes in the end: the ones the merchant chose, and where the tiles after it
 * would leave a hole at the end of its row, those too. So no choice of sizes ends in an empty place, on four columns and on the two of a phone.
 */
final class TileRooms
{
    public const WIDE = 4;

    public const PHONE = 2;

    /**
     * @param  array<int, string>  $spans  the size of each tile, in the order they are drawn
     * @return array<int, int> how many columns each takes
     */
    public static function widths(array $spans, int $columns): array
    {
        $taken = $places = $widths = [];
        foreach ($spans as $index => $span) {
            [$width, $height] = self::sizeOf(span: $span, columns: $columns);
            $places[$index] = self::firstRoom(taken: $taken, width: $width, height: $height, columns: $columns);
            $widths[$index] = $width;
            self::take(taken: $taken, row: $places[$index][0], from: $places[$index][1], width: $width, height: $height);
        }
        foreach (array_reverse($places, preserve_keys: true) as $index => [$row, $column]) {
            $height = self::sizeOf(span: $spans[$index], columns: $columns)[1];
            while ($column + $widths[$index] < $columns && self::isFree(taken: $taken, row: $row, from: $column + $widths[$index], width: 1, height: $height)) {
                self::take(taken: $taken, row: $row, from: $column + $widths[$index], width: 1, height: $height);
                $widths[$index]++;
            }
        }

        return $widths;
    }

    /** @return array{int, int} columns and rows */
    private static function sizeOf(string $span, int $columns): array
    {
        return match ($span) {
            'wide' => [2, 1],
            'tall' => [1, 2],
            'large' => [2, 2],
            'strip' => [$columns, 1],
            default => [1, 1],
        };
    }

    /**
     * @param  array<int, array<int, true>>  $taken
     * @return array{int, int} the row and the column it begins in
     */
    private static function firstRoom(array $taken, int $width, int $height, int $columns): array
    {
        for ($row = 0; ; $row++) {
            for ($column = 0; $column + $width <= $columns; $column++) {
                if (self::isFree(taken: $taken, row: $row, from: $column, width: $width, height: $height)) {
                    return [$row, $column];
                }
            }
        }
    }

    /** @param  array<int, array<int, true>>  $taken */
    private static function isFree(array $taken, int $row, int $from, int $width, int $height): bool
    {
        for ($y = $row; $y < $row + $height; $y++) {
            for ($x = $from; $x < $from + $width; $x++) {
                if (isset($taken[$y][$x])) {
                    return false;
                }
            }
        }

        return true;
    }

    /** @param  array<int, array<int, true>>  $taken */
    private static function take(array &$taken, int $row, int $from, int $width, int $height): void
    {
        for ($y = $row; $y < $row + $height; $y++) {
            for ($x = $from; $x < $from + $width; $x++) {
                $taken[$y][$x] = true;
            }
        }
    }
}
