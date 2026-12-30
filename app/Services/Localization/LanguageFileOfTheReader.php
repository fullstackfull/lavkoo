<?php

namespace App\Services\Localization;

/**
 * The language files are named after the shop's own codes (`sa`, `ks`, `bd`), while the locale a page is written in is the language's (`ar`, `bn`):
 * a sentence the framework looks up itself, such as why a form refused a field, was found in no file and answered in English.
 */
final class LanguageFileOfTheReader
{
    /** @var array<string, string> */
    private array $found = [];

    /**
     * @param  array<int, string>  $locales  the locale, then what it falls back to
     * @return array<int, string>
     */
    public function among(array $locales): array
    {
        $locale = $locales[0] ?? null;
        if ($locale === null || !function_exists('getLanguageCode')) {
            return $locales;
        }

        $chosen = session()->isStarted() ? session('local') : null;
        $chosen = is_string($chosen) ? $chosen : '';
        $file = $this->found["{$locale} {$chosen}"] ??= $this->fileFor(locale: $locale, chosen: $chosen);

        return $file === '' ? $locales : array_values(array_unique([$file, ...$locales]));
    }

    private function fileFor(string $locale, string $chosen): string
    {
        if ($chosen !== '' && getLanguageCode(country_code: $chosen) === $locale) {
            return $chosen;
        }

        return is_dir(resource_path("lang/{$locale}")) ? '' : ['ar' => LanguageOfAFolder::ofTheShopsArabic(), 'bn' => 'bd', 'hi' => 'in'][$locale] ?? '';
    }
}
