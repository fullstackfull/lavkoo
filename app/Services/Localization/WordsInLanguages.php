<?php

namespace App\Services\Localization;

use App\Utils\RequestArea;

/** A name or a text kept by language, `['en' => 'Skin type', ...]`: what the reader is told, and where it is not written in their language, in the first that is. */
final class WordsInLanguages
{
    /** @param array<string, string>|null $words */
    public static function told(?array $words): string
    {
        $written = self::written(words: $words ?? []);

        return $written[RequestArea::languageOfTheReader()] ?? $written['en'] ?? reset($written) ?: '';
    }

    /** @return array<string, string> only the languages something is written in */
    public static function written(array $words): array
    {
        return array_filter(array_map(static fn (mixed $text): string => is_scalar($text) ? trim((string) $text) : '', $words), static fn (string $text): bool => $text !== '');
    }
}
