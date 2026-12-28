<?php

namespace App\Services\Localization;

use Illuminate\Support\Str;
use Locale;

/**
 * How much of the shop can be read in a language. A text is told in it when its language file holds other words than the English one; it is still
 * English when the file holds the same words, or when nobody has opened a page with it in that language yet, because a text joins the file of a
 * language with the first page that asks for it: those are counted apart and take nothing from the share, for nobody was ever asked to
 * translate them. What holds no word at all ("3:1", an address of a file) is left out.
 */
final class HowFarALanguageIs
{
    private const ENGLISH = 'en';

    /** @return array{told: int, english: int, unmet: int, all: int, share: float} */
    public static function of(string $code): array
    {
        $texts = array_filter(self::textsOf(code: self::ENGLISH), static fn (mixed $text): bool => self::holdsWords(text: $text));
        $all = count($texts);
        if ($code === self::ENGLISH) {
            return ['told' => $all, 'english' => 0, 'unmet' => 0, 'all' => $all, 'share' => 100.0];
        }

        $itsOwn = self::textsOf(code: $code);
        $met = array_intersect_key($texts, $itsOwn);
        $english = count(array_filter($met, static fn (mixed $text, int|string $key): bool => self::isStillEnglish(english: $text, text: $itsOwn[$key]), ARRAY_FILTER_USE_BOTH));
        $told = count($met) - $english;

        return ['told' => $told, 'english' => $english, 'unmet' => $all - count($met), 'all' => $all, 'share' => $met ? floor($told / count($met) * 1000) / 10 : 0.0];
    }

    public static function isStillEnglish(mixed $english, mixed $text): bool
    {
        return self::holdsWords(text: $english) && trim((string) $english) === trim((string) $text);
    }

    /** @return array<int|string, mixed> every text of a language, by its key */
    public static function textsOf(string $code): array
    {
        $texts = [];
        foreach (['messages', 'new-messages'] as $file) {
            $path = base_path('resources/lang/' . $code . '/' . $file . '.php');
            $texts += is_file($path) ? messagesOfLanguageFile(path: $path) : [];
        }

        return $texts;
    }

    /** The first letter of a language in its own writing, as its sign. */
    public static function letterOf(string $code, string $name): string
    {
        $locale = getLanguageCode(country_code: $code);
        $itsName = class_exists(Locale::class) ? (string) Locale::getDisplayLanguage($locale, $locale) : $name;

        return mb_strtoupper((string) grapheme_substr(Str::chopStart($itsName, 'ال') ?: $name, 0, 1));
    }

    private static function holdsWords(mixed $text): bool
    {
        return preg_match('/\p{L}{3}/u', (string) $text) === 1;
    }
}
