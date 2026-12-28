<?php

declare(strict_types=1);

namespace App\Packages\AdvanceSearch;

/**
 * What was typed into the search of the panel, as the words it is made of.
 *
 * A telephone number is one word however it was grouped, and without the zero or the country's zeros it is dialled with, because the stored one begins with
 * the code of the country. Arabic digits are read as the western ones the tables hold, and the letters Arabic writers interchange (أ إ آ and ا, ة and ه, ى and ي)
 * are read as one.
 */
final class TypedWords
{
    public const ONE_SPELLING = ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ة' => 'ه', 'ى' => 'ي'];

    private const WESTERN_DIGITS = [
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
    ];

    /** @return list<string> */
    public static function of(?string $typed): array
    {
        $typed = trim(strtr((string) $typed, self::WESTERN_DIGITS), " \t\n\r#");
        if (preg_match('/^[+0(][\d\s()\-]{4,}$/', $typed) === 1) {
            return [ltrim((string) preg_replace('/\D/', '', $typed), '0')];
        }

        return array_values(array_unique(preg_split('/\s+/u', $typed, -1, PREG_SPLIT_NO_EMPTY) ?: []));
    }

    /** @param list<string> $words as {@see self::of()} gives them; a text holds none of them when nothing was typed */
    public static function allStandIn(string $text, array $words): bool
    {
        $text = self::inOneSpelling(text: $text);
        foreach ($words as $word) {
            if (!str_contains($text, self::inOneSpelling(text: $word))) {
                return false;
            }
        }

        return $words !== [];
    }

    /** A text ready to stand in a page, with every typed word that is in it marked. */
    public static function markedIn(string $text, ?string $typed): string
    {
        $words = array_filter(self::of(typed: $typed));
        if ($words === []) {
            return e($text);
        }

        usort($words, static fn (string $one, string $other): int => mb_strlen($other) <=> mb_strlen($one));
        $parts = preg_split('/(' . implode('|', array_map(self::anySpellingOf(...), $words)) . ')/iu', $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$text];
        foreach ($parts as $position => $part) {
            $parts[$position] = $position % 2 === 1 ? '<mark>' . e($part) . '</mark>' : e($part);
        }

        return implode('', $parts);
    }

    private static function inOneSpelling(string $text): string
    {
        return strtr(mb_strtolower(strtr($text, self::WESTERN_DIGITS)), self::ONE_SPELLING);
    }

    private static function anySpellingOf(string $word): string
    {
        return strtr(preg_quote(strtr($word, self::ONE_SPELLING), '/'), ['ا' => '[اأإآ]', 'ه' => '[هة]', 'ي' => '[يى]']);
    }
}
