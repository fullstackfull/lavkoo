<?php

namespace App\Services\Geography\Matching;

use App\Services\Address\AddressText;
use App\Services\Fulfillment\Support\ArabicText;

/**
 * Two ways to compare the name of a place, and the names themselves are never altered.
 *
 * `wide()` finds everything that could be meant and so finds the rivals: it lets go of «الـ», of "city of" and of the spaces. It never links by itself. `exact()`
 * evens out only how a letter is written -- marks, tatweel, hamza, digits, case, dots and dashes -- and keeps every word, so that «الرحاب الجديدة» stays another
 * place than «الرحاب» and «رياض» another name than «الرياض».
 */
final class PlaceNames
{
    /** A word put first, because the shared reader of names drops the article of the first word. */
    private const SHIELD = 'x ';

    public static function exact(?string $name): string
    {
        $name = trim((string) $name);

        return $name === '' ? '' : (string) substr(ArabicText::normalize(self::SHIELD . $name), strlen(self::SHIELD));
    }

    public static function wide(?string $name): string
    {
        return mb_substr(AddressText::key($name), 0, 191);
    }

    /**
     * @param iterable<?string> $names
     * @return list<string>
     */
    public static function allExact(iterable $names): array
    {
        return self::distinct(self::exact(...), $names);
    }

    /**
     * @param iterable<?string> $names
     * @return list<string>
     */
    public static function allWide(iterable $names): array
    {
        return self::distinct(self::wide(...), $names);
    }

    public static function isArabic(string $name): bool
    {
        return preg_match('/\p{Arabic}/u', $name) === 1;
    }

    /**
     * @param callable(?string): string $key
     * @param iterable<?string> $names
     * @return list<string>
     */
    private static function distinct(callable $key, iterable $names): array
    {
        $keys = [];
        foreach ($names as $name) {
            $keys[] = $key($name);
        }

        return array_values(array_unique(array_filter($keys, static fn (string $text): bool => $text !== '')));
    }
}
