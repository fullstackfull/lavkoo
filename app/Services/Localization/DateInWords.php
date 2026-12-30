<?php

namespace App\Services\Localization;

use Illuminate\Support\Carbon;

/** A date as those who read a language write it: its words, the hours it counts to and its first day of the month, with the months as the country calls them. */
final class DateInWords
{
    /** The languages that count the hours of a day to twenty-four, where the pattern of a page asks for the half of the day as English and Arabic say it. */
    private const OF_TWENTY_FOUR_HOURS = ['fr', 'it'];

    public static function of(Carbon $date, string $locale, string $format): string
    {
        $language = preg_split('/[-_]/', $locale)[0];
        if (in_array($language, self::OF_TWENTY_FOUR_HOURS, true)) {
            $format = preg_replace('/[gh](:i(?::s)?) ?[aA]/', 'H$1', $format);
        }
        if ($language === 'fr') {
            $format = preg_replace('/j(?= ?[FM])/', 'jS', $format);
        }

        return NamesOfTheMonths::in($date->locale($locale)->translatedFormat($format));
    }
}
