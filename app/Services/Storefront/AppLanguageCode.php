<?php

namespace App\Services\Storefront;

use App\Services\Theme\LocalisedSettings;

/**
 * The code the apps know a language of the shop by.
 *
 * A shop files its languages under codes of its own: its Arabic may be `sa`, `ae` or `sy`. The published apps know Arabic as `ar` and English as `en`, ask for
 * them by those codes, and compare a market's list with them. {@see \App\Http\Middleware\APILocalizationMiddleware} reads the request the same way round.
 */
final class AppLanguageCode
{
    /** What the shop calls a language, by the code the apps use for it. */
    public const FAMILIES = ['ar' => ['arabic', 'العربية'], 'en' => ['english']];

    /** The code itself for a language the apps ship no words of. */
    public static function of(string $storeCode): string
    {
        $name = LocalisedSettings::nameOfLocale($storeCode);
        foreach (self::FAMILIES as $code => $names) {
            foreach ($names as $known) {
                if (str_contains($name, $known)) {
                    return $code;
                }
            }
        }

        return $storeCode;
    }

    /**
     * @param  list<string>  $storeCodes
     * @return list<string>
     */
    public static function ofEach(array $storeCodes): array
    {
        return array_values(array_unique(array_map(self::of(...), $storeCodes)));
    }
}
