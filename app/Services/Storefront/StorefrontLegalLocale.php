<?php

namespace App\Services\Storefront;

/**
 * The language a storefront's legal text is kept under, for the code the platform reads the site in. The two are not one vocabulary: a shop may file its Arabic under the code of a
 * country's flag ('sa'), while a legal text is always filed under the language ('ar'). The page a customer reads and the receipt of what they were shown ask here, so that they
 * cannot name two texts.
 */
final class StorefrontLegalLocale
{
    /**
     * The code itself, then the language the platform shows that code in. Only a language the storefront serves counts, so a language the platform or the storefront does not know
     * is not given another one.
     */
    public function of(string $languageCode, string $country): ?string
    {
        $languageCode = strtolower($languageCode);
        $served = $this->servedBy($country);

        foreach ([$languageCode, $this->languageOfCountryCode($languageCode)] as $locale) {
            if ($locale !== null && in_array($locale, $served, true)) {
                return $locale;
            }
        }

        return null;
    }

    /** @return list<string> the languages the storefront has legal texts in: the ones readiness requires of it */
    private function servedBy(string $country): array
    {
        $locales = config("gcc.storefronts.legal.locales_by_country.{$country}") ?? config('gcc.storefronts.legal.required_locales', []);

        return array_map(strtolower(...), (array) $locales);
    }

    /** The language of the country whose flag the code is ('sa' is 'ar'), by the list of locales the platform keeps; null when it names no country. */
    private function languageOfCountryCode(string $code): ?string
    {
        foreach (getLanguageCodeList() as $locale) {
            $parts = explode('-', $locale);

            if (strtoupper($code) === strtoupper(end($parts))) {
                return $parts[0];
            }
        }

        return null;
    }
}
