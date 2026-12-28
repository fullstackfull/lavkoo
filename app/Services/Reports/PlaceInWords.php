<?php

namespace App\Services\Reports;

use Illuminate\Support\Carbon;

/** The name a report counts a part of its period under, "January", "January-2026", "Monday", "14" or "2026", in the language of who reads it. */
final class PlaceInWords
{
    private const DAYS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

    public static function of(string|int $place, string $month = 'F', bool $withItsYear = true): string
    {
        if (in_array($place, self::DAYS, true)) {
            return dateForItsReaders(Carbon::parse((string) $place), 'l');
        }

        if (preg_match('/^([A-Za-z]{3,9})(?:[- ](\d{4}))?$/', (string) $place, $said) !== 1 || !strtotime('1 ' . $said[1] . ' 2000')) {
            return (string) $place;
        }

        return dateForItsReaders(Carbon::parse('1 ' . $said[1] . ' ' . ($said[2] ?? '2000')), isset($said[2]) && $withItsYear ? $month . ' Y' : $month);
    }
}
