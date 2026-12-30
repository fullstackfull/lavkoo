<?php

namespace App\Services\Localization;

use App\Services\Storefront\HomeCountry;
use App\Services\Theme\LocalisedSettings;
use Illuminate\Support\Str;

/**
 * Which language a shop's own code for one stands for. A shop files its languages under codes of its own choosing: its Arabic is `sa` in one, `iq`, `sy` or `ks`
 * in another, its Bengali is `bd`. A page says the language to the browser, and is turned from right to left, by what this answers and never by a list of its own,
 * because a list that forgot one shop's code printed that shop's Arabic from left to right.
 */
final class LanguageOfAFolder
{
    /** The codes Arabic is kept under: the language's own, those of the countries that speak it, and `ks`, which is the code of no country and holds Kuwait's. */
    private const ARABIC = ['ar', 'sa', 'ae', 'kw', 'ks', 'qa', 'bh', 'om', 'iq', 'sy', 'jo', 'lb', 'ps', 'ye', 'eg', 'ly', 'tn', 'dz', 'ma', 'sd'];

    private const OTHERS = ['bd' => 'bn', 'in' => 'hi'];

    private const FROM_RIGHT_TO_LEFT = ['ar', 'fa', 'ur', 'he'];

    /** The language as a browser and a date library know it: `ar` for `iq`, `bn` for `bd`, and the code itself for every other. */
    public static function of(?string $code): string
    {
        $code = strtolower(trim((string) $code));
        $family = preg_split('/[-_]/', $code)[0];

        return in_array($family, self::ARABIC, true) ? 'ar' : (self::OTHERS[$family] ?? $code);
    }

    /**
     * The folder this shop keeps its own Arabic texts in, for a reader who asked for Arabic and for no country: the Arabic on its list of languages, whatever code it
     * goes by there. Of several it is the one of the shop's country, then the one the shop opens in, then the first.
     */
    public static function ofTheShopsArabic(): string
    {
        $listed = array_filter(LocalisedSettings::activeLocales(), self::isArabic(...));
        $ownFirst = array_intersect([self::ofTheHomeCountry(), LocalisedSettings::defaultLocale(), ...$listed], $listed);

        return reset($ownFirst) ?: self::arabicWithoutAShopToAsk();
    }

    /** The Arabic of a page that stands where no list of languages can be read: before the shop is installed, or while its database is away. */
    public static function arabicWithoutAShopToAsk(): string
    {
        return self::isArabic(self::ofTheHomeCountry()) && is_dir(resource_path('lang/' . self::ofTheHomeCountry())) ? self::ofTheHomeCountry() : 'sa';
    }

    /** The folder this shop keeps the language in that an app or a reader named: the very one where the shop lists it, and its own Arabic for every other code of Arabic. */
    public static function inThisShop(?string $code): ?string
    {
        return !self::isArabic($code) || in_array($code, LocalisedSettings::activeLocales(), true) ? $code : self::ofTheShopsArabic();
    }

    /** The language of a page that has neither a shop to ask nor a text of the reader's own language: Arabic in a country that speaks it, English in every other. */
    public static function withoutAShopToAsk(?string $asked): string
    {
        $own = self::ofTheHomeCountry();
        $family = strtolower(preg_split('/[-_]/', trim((string) $asked))[0]);

        return match (true) {
            $family === 'en' => 'en',
            self::isArabic($own), self::isArabic($family) => self::arabicWithoutAShopToAsk(),
            $family === $own && is_dir(resource_path("lang/{$own}")) => $own,
            default => 'en',
        };
    }

    /**
     * The country whose flag stands beside a language. The shop's own Arabic wears the flag of its country, whatever code it is filed under, where Arabic is what
     * that country speaks; every other language wears the one its code names.
     */
    public static function flagOf(string $code): string
    {
        $isOfTheCountry = $code === self::ofTheShopsArabic() && self::isArabic(self::ofTheHomeCountry());

        return strtolower($isOfTheCountry ? HomeCountry::code() : Str::before($code, '-'));
    }

    private static function ofTheHomeCountry(): string
    {
        return ['KW' => 'ks'][HomeCountry::code()] ?? strtolower(HomeCountry::code());
    }

    public static function isArabic(?string $code): bool
    {
        return self::of($code) === 'ar';
    }

    public static function isWrittenFromRightToLeft(?string $code): bool
    {
        return in_array(self::of($code), self::FROM_RIGHT_TO_LEFT, true);
    }
}
