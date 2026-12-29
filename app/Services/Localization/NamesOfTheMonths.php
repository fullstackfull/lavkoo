<?php

namespace App\Services\Localization;

use App\Services\Storefront\StorefrontContext;
use Carbon\Translator;
use Illuminate\Support\Facades\App;
use Illuminate\Support\HtmlString;

/**
 * What the months are called. Iraq and the countries of the Levant write one set of Arabic names, the Gulf and Egypt another, and a language alone cannot say
 * which: three shops of Syria keep their Arabic under the code of Saudi Arabia. The country a visitor is served says it, which is the shop's own one while the
 * shop sells in no other.
 */
final class NamesOfTheMonths
{
    /** The countries that write the names of the Levant, each with the number a sheet keeps its Arabic under. */
    private const OF_THE_LEVANT = ['IQ' => '801', 'SY' => '2801', 'LB' => '3001', 'JO' => '2C01', 'PS' => '2C01'];

    /** The Arabic of Egypt in a sheet, which writes the names the Gulf writes. */
    private const OF_THE_GULF = 'C01';

    /** A written date, with the months as the country calls them. One in another language holds none of these names and stays as it is. */
    public static function in(string $written): string
    {
        return self::areThoseOfTheLevant() ? strtr($written, self::ofTheGulfAndOfTheLevant()) : $written;
    }

    public static function numberForASheet(): string
    {
        return self::OF_THE_LEVANT[StorefrontContext::current()->country] ?? self::OF_THE_GULF;
    }

    /** What a page tells its scripts, beside its language: the country they write their dates for, where that is what names the months. */
    public static function onAPage(): HtmlString
    {
        $isArabic = LanguageOfAFolder::of(App::getLocale()) === 'ar';

        return new HtmlString($isArabic && self::areThoseOfTheLevant() ? ' data-dates="ar-' . StorefrontContext::current()->country . '"' : '');
    }

    private static function areThoseOfTheLevant(): bool
    {
        return array_key_exists(StorefrontContext::current()->country, self::OF_THE_LEVANT);
    }

    /** @return array<string, string> both as the library that writes the dates has them */
    private static function ofTheGulfAndOfTheLevant(): array
    {
        return array_combine(...array_map(static fn (string $locale): array => Translator::get($locale)->getMessages($locale)['months'], ['ar', 'ar_IQ']));
    }
}
