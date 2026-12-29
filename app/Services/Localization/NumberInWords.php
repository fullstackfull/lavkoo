<?php

namespace App\Services\Localization;

use Illuminate\Support\Str;

/** A number that stands in a sentence, and the word beside it, as those who read a language write them. */
final class NumberInWords
{
    /** The point and what parts the thousands: "1,200 ore" would be one hour and a fifth to an Italian. English and Arabic write "1,200.5". */
    private const MARKS = ['fr' => [',', "\u{00A0}"], 'it' => [',', '.']];

    public static function figure(int|float $number, string $language): string
    {
        [$point, $thousands] = self::MARKS[$language] ?? ['.', ','];

        return Str::chopEnd(number_format($number, 1, $point, $thousands), "{$point}0");
    }

    /** Which of the forms of a word stands beside a number: Arabic has three, French counts nothing and one and a half as one. */
    public static function placeOfItsForm(int|float $count, int $forms, string $language): int
    {
        $lastTwo = (int) abs($count) % 100;

        return match (true) {
            $forms === 3 => match (true) {
                floor($count) != $count => 0,
                $lastTwo >= 3 && $lastTwo <= 10 => 1,
                $lastTwo >= 11 => 2,
                default => 0,
            },
            $forms === 2 => $count == 1 || ($language === 'fr' && abs($count) < 2) ? 0 : 1,
            default => 0,
        };
    }
}
