<?php

namespace App\Services\Localization;

use App\Services\Storefront\HomeCountry;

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

    /** The folder this shop keeps its own Arabic texts in, for a reader who asked for Arabic and for no country. */
    public static function ofTheShopsArabic(): string
    {
        $home = ['KW' => 'ks'][HomeCountry::code()] ?? strtolower(HomeCountry::code());

        return is_dir(resource_path("lang/{$home}")) ? $home : 'sa';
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
