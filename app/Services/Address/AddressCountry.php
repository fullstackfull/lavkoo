<?php

namespace App\Services\Address;

use App\Enums\GlobalConstant;
use App\Services\Fulfillment\Support\ArabicText;
use App\Services\Markets\MarketRegister;
use App\Services\Storefront\HomeCountry;
use App\Services\Storefront\StorefrontCatalog;
use Collator;
use Locale;
use ResourceBundle;

/**
 * Is a stored or submitted country value Saudi Arabia? The address book has always held the English name ("Saudi Arabia"), and
 * older clients may send a code or an Arabic spelling, so all of those are recognised; what is written back stays the legacy name.
 *
 * `isoCode` answers the same question for the five other GCC markets, for code that needs to FILE something under a market
 * (a marketing consent, for one) rather than branch on Saudi or not. It reads; it never changes what is written back.
 */
final class AddressCountry
{
    public const LEGACY_NAME = 'Saudi Arabia';

    /**
     * The other five GCC markets, each spelled as a code, in English and in Arabic. Saudi Arabia is NOT here: it stays in
     * SAUDI, which isSaudi() has always read, so adding this list cannot change any existing answer.
     */
    private const SAUDI = ['sa', 'ksa', 'sau', 'saudi arabia', 'saudiarabia', 'saudi', 'saudia', 'kingdom of saudi arabia', 'السعوديه', 'المملكه العربيه السعوديه', 'العربية السعودية', 'السعودية', 'المملكة العربية السعودية'];

    public static function isSaudi(?string $country): bool
    {
        $key = self::compact($country);

        return $key !== '' && in_array($key, array_map(self::compact(...), self::SAUDI), true);
    }

    /**
     * The six GCC markets' own spellings, beyond the English names the ISO list already carries.
     *
     * A country reaches this code from three places that do not agree: the address book, which has
     * always held the English name; an older client, which may send a code; and an operator typing a
     * routing rule by hand, who may write either, or Arabic. Saudi Arabia keeps its own list above
     * because it is the live market and carries the most spellings, including "KSA".
     *
     * Oman's Arabic name normalises to the same form as Amman, Jordan's capital. That is a city and
     * this is a country field, so it is left as it is rather than guessed at -- said here so the next
     * reader does not have to find it.
     */
    public const GCC_SPELLINGS = [
        'AE' => ['ae', 'are', 'uae', 'u.a.e.', 'united arab emirates', 'the united arab emirates', 'emirates', 'الامارات', 'الإمارات', 'الامارات العربية المتحدة', 'الإمارات العربية المتحدة', 'دولة الإمارات العربية المتحدة'],
        'KW' => ['kw', 'kwt', 'kuwait', 'state of kuwait', 'الكويت', 'دولة الكويت'],
        'QA' => ['qa', 'qat', 'qatar', 'state of qatar', 'قطر', 'دولة قطر'],
        'BH' => ['bh', 'bhr', 'bahrain', 'kingdom of bahrain', 'البحرين', 'مملكة البحرين'],
        'OM' => ['om', 'omn', 'oman', 'sultanate of oman', 'عمان', 'عُمان', 'سلطنة عمان'],
    ];

    /**
     * The ISO alpha-2 code of one of the MARKETS of this platform, or null for anything else: the six it ships with, and a country that was
     * added to the register of markets from the panel.
     *
     * Narrow on purpose, because a market is not a country: a market decides which consent row is read and which
     * unsubscribe link is offered, and an address in Egypt is in none of them, so it has to answer null and let the
     * caller fall back to the home market. Pinned by
     * MarketingMarketTest::test_a_country_outside_the_six_markets_resolves_to_nothing.
     *
     * For the broader question -- "which country is this text, whatever country it is" -- use anyCountryIsoCode(),
     * which the payment routing rules need and which this method must not answer, the two having one name until the
     * two branches that wrote them were merged.
     */
    public static function isoCode(?string $country): ?string
    {
        $key = self::compact($country);
        if ($key === '') {
            return null;
        }

        if (self::isSaudi($country)) {
            return 'SA';
        }

        foreach ([...self::GCC_SPELLINGS, ...self::spellingsOfTheHomeCountry(), ...self::spellingsOfTheAdded()] as $code => $spellings) {
            if (in_array($key, array_map(self::compact(...), $spellings), true)) {
                return $code;
            }
        }

        return null;
    }

    /**
     * The ISO alpha-2 code a stored or submitted country value names, whichever country in the world it is, or null
     * when it names none.
     *
     * Null is not "no country": it is "this text is not a country I can recognise", which a caller must treat
     * differently from a recognised one. A routing rule whose country does not resolve cannot be compared by code at
     * all, and falling back to comparing the text is the only honest thing left -- deciding it matches nothing would
     * silently switch off a rule an operator wrote. That is why this reads the whole ISO list and not just the six
     * markets: see isoCode() for the narrow question.
     */
    public static function anyCountryIsoCode(?string $country): ?string
    {
        $key = self::compact($country);
        if ($key === '') {
            return null;
        }

        if ($code = self::isoCode($country)) {
            return $code;
        }

        foreach (GlobalConstant::COUNTRIES as $row) {
            if ($key === self::compact($row['code'] ?? null) || $key === self::compact($row['name'] ?? null)) {
                return strtoupper((string) $row['code']);
            }
        }

        return self::codesByOwnName()[$key] ?? null;
    }

    /** What an address calls a country where the language data of the server has another name for it. */
    private const ALSO_CALLED = ['فلسطين' => 'PS', 'دولة فلسطين' => 'PS'];

    /** @var array<string, string>|null */
    private static ?array $codesByOwnName = null;

    /**
     * The code of every country by its Arabic name and by the name it gives itself: «لبنان», «Türkiye». The telephone picker of the apps names a country that way, and an address that was begun
     * with it keeps it. Made once, and only when a text is no code, no English name and no market.
     *
     * @return array<string, string>
     */
    private static function codesByOwnName(): array
    {
        if (self::$codesByOwnName !== null) {
            return self::$codesByOwnName;
        }

        $languagesOf = [];
        foreach (ResourceBundle::getLocales('') as $locale) {
            $languagesOf[Locale::getRegion($locale)][] = Locale::getPrimaryLanguage($locale);
        }

        // Two countries that are no more (AN, CS) are named as the ones that came after them; those stand later in the list, and theirs is the code that is kept.
        $codeOf = [];
        foreach (array_column(GlobalConstant::COUNTRIES, 'code') as $code) {
            foreach (['ar', ...($languagesOf[$code] ?? [])] as $language) {
                $codeOf[Locale::getDisplayRegion("-{$code}", $language)] = $code;
            }
        }

        foreach ([...$codeOf, ...self::ALSO_CALLED] as $name => $code) {
            self::$codesByOwnName[self::compact($name)] = $code;
        }

        return self::$codesByOwnName;
    }

    /**
     * How each of these markets may be written in a country field, for a form that has to tell them apart in the browser. Saudi Arabia is not in the
     * answer: its forms have a list of their own.
     *
     * @param list<string> $markets ISO codes
     * @return array<string, list<string>>
     */
    public static function spellingsOf(array $markets): array
    {
        return array_intersect_key([...self::GCC_SPELLINGS, ...self::spellingsOfTheHomeCountry(), ...self::spellingsOfTheAdded()], array_flip($markets));
    }

    /** How the country of the shop is written where it is not one of the six. An address of another country names no market here, as before. */
    private const HOME_SPELLINGS = [
        'IQ' => ['iq', 'irq', 'iraq', 'republic of iraq', 'العراق', 'عراق', 'جمهورية العراق'],
        'SY' => ['sy', 'syr', 'syria', 'syrian arab republic', 'سوريا', 'سورية', 'سوريه', 'الجمهورية العربية السورية'],
        'IT' => ['it', 'ita', 'italy', 'italia', 'italie', 'repubblica italiana', 'إيطاليا', 'ايطاليا'],
        'FR' => ['fr', 'fra', 'france', 'francia', 'republique francaise', 'république française', 'فرنسا'],
    ];

    /** @return array<string, list<string>> */
    private static function spellingsOfTheHomeCountry(): array
    {
        return array_intersect_key(self::HOME_SPELLINGS, [HomeCountry::code() => true]);
    }

    /** @return array<string, list<string>> how a country that was added from the panel is written: its code, its name in the list of countries, and the names its row gives it, in small letters as a form compares them */
    private static function spellingsOfTheAdded(): array
    {
        $spellings = [];

        foreach (MarketRegister::addedCountries() as $code) {
            $listed = array_column(GlobalConstant::COUNTRIES, 'name', 'code')[$code] ?? $code;
            $spellings[$code] = array_values(array_unique(array_map(mb_strtolower(...), [$code, $listed, ...MarketRegister::namesOf($code)])));
        }

        return $spellings;
    }

    /** Do two country values name the same country? False when either names none that can be recognised. */
    public static function sameCountry(?string $one, ?string $other): bool
    {
        $a = self::anyCountryIsoCode($one);

        return $a !== null && $a === self::anyCountryIsoCode($other);
    }

    /**
     * The countries of a form, each under its name in the language the page is read in and sorted by that name. `name` stays the English one, which is what is posted and stored.
     *
     * @param iterable<array{name: string, code: string}> $countries
     * @return list<array{name: string, code: string, label: string}>
     */
    public static function inTheLanguageOfThePage(iterable $countries): array
    {
        $language = getLanguageCode(country_code: getDefaultLanguage());
        $listed = [];
        foreach ($countries as $country) {
            $listed[] = ['name' => $country['name'], 'code' => $country['code'], 'label' => self::label(name: $country['name'], code: $country['code'], language: $language)];
        }
        $byName = new Collator($language);
        usort($listed, static fn (array $one, array $other): int => $byName->compare($one['label'], $other['label']));

        return $listed;
    }

    /** A country as it was stored, under its name in the language the page is read in; what no list knows stays as it was written. */
    public static function readable(?string $country): ?string
    {
        $code = self::anyCountryIsoCode($country);

        return $code === null ? $country : self::label(name: $country, code: $code, language: getLanguageCode(country_code: getDefaultLanguage()));
    }

    private static function label(string $name, string $code, string $language): string
    {
        $label = $language === 'en' ? $name : Locale::getDisplayRegion("-{$code}", $language);

        return in_array($label, ['', $code], true) ? $name : $label;
    }

    /** The country a new address starts with: the one the shop of this request stands in. Without storefronts only the structured address, which is Saudi, starts with one. */
    public static function ofANewAddress(bool $isStructured): ?string
    {
        return StorefrontCatalog::country() ?? ($isStructured || !HomeCountry::is('SA') ? HomeCountry::code() : null);
    }

    /** The country spelled without case, diacritics, punctuation or spaces: "K.S.A.", "Saudi-Arabia" and "ksa" are one value. */
    private static function compact(?string $country): string
    {
        return str_replace(' ', '', ArabicText::normalize($country));
    }
}
