<?php

namespace App\Services\Geography\Directory;

use Normalizer;

/**
 * How a name of a place is looked for, in any writing: small letters, without accents, vowel marks and spaces, with one shape for the letters people mix.
 *
 * No word is dropped. "Old", "New", a number and a direction tell two places apart, and so does the article: what is typed without it is found because a
 * name is also kept from each of its words on ({@see self::tails()}). Equal keys are never proof that two places are one.
 */
final class PlaceText
{
    public const MAX_KEY = 80;

    private const MAX_TAILS = 4;

    /** Short words a name goes on after: nobody looks a place up by what begins with one. */
    private const SHORT_WORDS = ['al', 'el', 'ad', 'adh', 'an', 'ar', 'as', 'ash', 'at', 'ath', 'az', 'de', 'la', 'le', 'of', 'di', 'du', 'da', 'do', 'dos', 'das', 'les', 'los', 'las', 'the', 'and', 'y', 'e'];

    private const LETTERS = [
        'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا', 'ى' => 'ي', 'ئ' => 'ي', 'ؤ' => 'و', 'ة' => 'ه',
        'ی' => 'ي', 'ک' => 'ك', 'ھ' => 'ه', 'ہ' => 'ه', 'ە' => 'ه', 'ۀ' => 'ه', 'ۃ' => 'ه',
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        'ß' => 'ss', 'æ' => 'ae', 'œ' => 'oe', 'ø' => 'o', 'ł' => 'l', 'đ' => 'd', 'ð' => 'd', 'þ' => 'th', 'ı' => 'i', 'ħ' => 'h', 'ə' => 'e',
    ];

    /** Signs written inside a word of a transcription: they join, where a dash or a comma parts. */
    private const JOINERS = '/[\'`´‘’ʻʼʽʾʿˈ′″ʹʺ]/u';

    private const MARKS = '/[\x{0300}-\x{036F}\x{0591}-\x{05C7}\x{0610}-\x{061A}\x{0640}\x{064B}-\x{065F}\x{0670}\x{06D6}-\x{06ED}\x{200B}-\x{200F}\x{202A}-\x{202E}\x{FEFF}]/u';

    /** @return list<string> the words of a name, as they are compared */
    public static function words(?string $name): array
    {
        $text = trim((string) $name);
        if ($text === '') {
            return [];
        }

        if (preg_match('/[^\x20-\x7e]/', $text) === 1) {
            $text = Normalizer::normalize($text, Normalizer::FORM_KD) ?: $text;
            $text = preg_replace([self::MARKS, self::JOINERS], '', $text) ?? $text;
            $text = mb_strtolower(Normalizer::normalize($text, Normalizer::FORM_KC) ?: $text);
            $text = strtr($text, self::LETTERS);
            $parts = preg_split('/[^\p{L}\p{M}\p{N}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY);
        } else {
            $parts = preg_split('/[^a-z0-9]+/', strtolower(strtr($text, ["'" => '', '`' => ''])), -1, PREG_SPLIT_NO_EMPTY);
        }

        return $parts === false ? [] : $parts;
    }

    public static function key(?string $name): string
    {
        return self::cut(implode('', self::words($name)));
    }

    /** How many words a name has without its articles: "South Harbour" is one more than "Harbour", in whichever letters. */
    public static function ownWords(?string $name): int
    {
        return count(array_diff(self::words($name), self::SHORT_WORDS));
    }

    /** @return list<string> the keys a name is also found by: from each later word on, and without the article it begins with */
    public static function tails(?string $name): array
    {
        $words = self::words($name);
        $tails = [];
        foreach ($words as $position => $word) {
            $rest = implode('', array_slice($words, $position));
            if ($position > 0 && !in_array($word, self::SHORT_WORDS, true) && mb_strlen($rest) > 1) {
                $tails[] = self::cut($rest);
            }
            if (str_starts_with($word, 'ال') && mb_strlen($word) > 3) {
                $tails[] = self::cut(mb_substr($rest, 2));
            }
            if (count($tails) >= self::MAX_TAILS) {
                break;
            }
        }

        return array_values(array_unique($tails));
    }

    /** @return list<string> what to look for when somebody typed this, the closest first */
    public static function asked(?string $typed): array
    {
        $key = self::key($typed);
        if ($key === '') {
            return [];
        }

        return str_starts_with($key, 'ال') && mb_strlen($key) > 3 ? [$key, mb_substr($key, 2)] : [$key];
    }

    /** A postcode without the spaces and dashes people leave out. Its zeros stay. */
    public static function postcode(?string $code): string
    {
        return mb_substr((string) preg_replace('/[^0-9A-Z]/', '', strtoupper(strtr((string) $code, self::LETTERS))), 0, 20);
    }

    private static function cut(string $key): string
    {
        return mb_strlen($key) > self::MAX_KEY ? mb_substr($key, 0, self::MAX_KEY) : $key;
    }
}
