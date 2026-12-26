<?php

namespace App\Services\Markets;

use App\Enums\GlobalConstant;
use App\Models\Market;
use App\Services\Storefront\StorefrontCountry;
use App\Services\Theme\LocalisedSettings;
use DateTimeZone;
use Illuminate\Support\Facades\Route;

/**
 * What an entry of the register may say, and what makes two entries contradict each other. The first refusal found is answered in words an operator can act on;
 * null is "nothing is wrong with it".
 *
 * None of it knows a country by name: the code has to be one ISO 3166-1 gives to a country, the time zone one the IANA database names by its place, so that a
 * change of the clock in summer comes from the zone, and the languages ones this installation has.
 */
final class MarketRules
{
    /** What a row may change about a market the configuration file describes. Everything else about it stays the file's. */
    public const CHANGED_ON_A_SHIPPED_MARKET = ['name', 'names', 'timezone', 'default_language', 'languages', 'phone.pattern', 'postal_code_pattern', 'address_places'];

    public const PLACES_AS_FREE_TEXT = 'free_text';

    public const PLACES_FROM_THE_LIST = 'from_the_list';

    public const DECIMALS_OF_MOST_CURRENCIES = 2;

    /** The two counts of decimals the platform's money has been proven with (GCC-08). */
    public const DECIMALS = [2, 3];

    /** The countries the International Telecommunication Union gave one dialling code to (E.164, list of assigned codes). */
    private const ONE_DIALLING_CODE_FOR_SEVERAL = [
        '1' => ['US', 'CA', 'DO', 'PR'],
        '7' => ['RU', 'KZ'],
        '39' => ['IT', 'VA'],
        '44' => ['GB', 'GG', 'IM', 'JE'],
        '47' => ['NO', 'SJ'],
        '61' => ['AU', 'CC', 'CX'],
        '212' => ['MA', 'EH'],
        '262' => ['RE', 'YT'],
        '358' => ['FI', 'AX'],
        '590' => ['GP', 'BL', 'MF'],
        '599' => ['CW', 'BQ'],
    ];

    private const ONE_CODE = '/^[A-Z]{2}$/';

    private const SECOND_SHOP_CODE = '/^X[A-Z]$/';

    private const PATH = '/^[a-z]{2}(-[a-z0-9]{1,14}){0,2}$/';

    private const LONGEST_PATTERN = 120;

    /**
     * Whether an entry may stand beside the ones that are in force already: asked before a row is laid over the configuration as well as before it is written, so
     * a row that somebody typed into the database cannot make two entries contradict each other either.
     *
     * @param array<string, mixed> $storefronts the entries in force, by code
     * @param array<string, int> $decimals the currencies whose decimals are named
     */
    public function refusalToLay(Market $market, array $storefronts, array $decimals): ?string
    {
        $code = (string) $market->code;

        if (preg_match(self::ONE_CODE, $code) !== 1) {
            return 'its code is not two capital letters';
        }

        return $this->refusalOfTheTimezone((string) $market->timezone)
            ?? $this->refusalOfThePattern('phone', $market->phone['pattern'] ?? null)
            ?? $this->refusalOfThePattern('postal code', $market->postal_code_pattern)
            ?? (isset($storefronts[$code]) ? null : $this->refusalOfAnAddedMarket(market: $market, storefronts: $storefronts, decimals: $decimals));
    }

    /**
     * Whether a person may write this entry: what is asked above, and what needs the installation to answer (its languages, its addresses).
     *
     * @param array<string, mixed> $storefronts the OTHER entries in force, by code
     * @param array<string, int> $decimals
     * @param array<string, array<string, mixed>> $phones the phone rules of the other countries
     */
    public function refusalToWrite(Market $market, bool $isShipped, array $storefronts, array $decimals, array $phones): ?string
    {
        return $this->refusalOfTheNames($market)
            ?? $this->refusalOfTheTimezone((string) $market->timezone)
            ?? $this->refusalOfTheLanguages($market)
            ?? $this->refusalOfThePattern('phone', $market->phone['pattern'] ?? null)
            ?? $this->refusalOfThePattern('postal code', $market->postal_code_pattern)
            ?? $this->refusalOfThePlaces($market)
            ?? ($isShipped ? null : $this->refusalOfThePhone(market: $market, phones: $phones)
                ?? $this->refusalOfThePath((string) $market->path)
                ?? $this->refusalToLay(market: $market, storefronts: $storefronts, decimals: $decimals));
    }

    /**
     * @param array<string, mixed> $storefronts
     * @param array<string, int> $decimals
     */
    private function refusalOfAnAddedMarket(Market $market, array $storefronts, array $decimals): ?string
    {
        $code = (string) $market->code;
        $country = (string) $market->country;
        $currency = (string) $market->currency;
        $isASecondShop = preg_match(self::SECOND_SHOP_CODE, $code) === 1;

        return match (true) {
            preg_match('/^[A-Z]{3}$/', $currency) !== 1 => 'its currency is not the three capital letters of a currency code',
            !in_array($market->decimals, self::DECIMALS, true) => 'the platform keeps money of two or of three decimals, and no other count has been proven',
            preg_match(self::PATH, (string) $market->path) !== 1 => 'its path is two small letters, which may be followed by a dash and a word (eg, eg-wholesale)',
            $isASecondShop && !isset($storefronts[$country]) => "{$country} has no storefront of its own, and a second shop stands beside one",
            $isASecondShop && preg_match(self::SECOND_SHOP_CODE, $country) === 1 => 'a second shop stands in a country, not in another second shop',
            $isASecondShop && ($storefronts[$country]['currency'] ?? null) !== $currency => "a second shop in {$country} trades in the currency of {$country}, because a customer has one wallet there",
            !$isASecondShop && $country !== $code => "the shop of a country has the code of its country; a second shop in {$country} takes one of XA to XZ",
            !$isASecondShop && !self::isACountry($code) => "{$code} is not the ISO 3166-1 code of a country",
            default => $this->refusalOfAPathThatIsTaken(market: $market, storefronts: $storefronts)
                ?? $this->refusalOfTheDecimals(currency: $currency, count: $market->decimals, storefronts: $storefronts, decimals: $decimals)
                ?? $this->refusalOfAnotherCountThanTheCurrencys(currency: $currency, count: $market->decimals),
        };
    }

    /** @param array<string, mixed> $storefronts */
    private function refusalOfAPathThatIsTaken(Market $market, array $storefronts): ?string
    {
        foreach ($storefronts as $other => $entry) {
            if ($other !== $market->code && strtolower((string) ($entry['path'] ?? '')) === $market->path) {
                return "the path {$market->path} is the path of {$other}";
            }
        }

        return null;
    }

    /**
     * One currency has one count of decimals on the whole platform, or the same amount would be two amounts.
     *
     * @param array<string, mixed> $storefronts
     * @param array<string, int> $decimals
     */
    private function refusalOfTheDecimals(string $currency, int $count, array $storefronts, array $decimals): ?string
    {
        $isTraded = in_array($currency, array_column($storefronts, 'currency'), true);
        $inForce = isset($decimals[$currency]) ? (int) $decimals[$currency] : ($isTraded ? self::DECIMALS_OF_MOST_CURRENCIES : null);

        return $inForce === null || $inForce === $count ? null : "{$currency} has {$inForce} decimals on this platform, and one currency has one count of them";
    }

    /** An amount is sent to a provider in the smallest coin of its currency, so a dinar kept with two decimals would be charged at a tenth of its price. */
    private function refusalOfAnotherCountThanTheCurrencys(string $currency, int $count): ?string
    {
        $real = WorldCurrency::decimalsOf($currency);

        return match ($real) {
            null => "{$currency} is not the code of a currency",
            $count => null,
            default => "{$currency} has {$real} decimals and not {$count}",
        };
    }

    private function refusalOfTheNames(Market $market): ?string
    {
        $names = [(string) $market->name, ...array_values((array) $market->names)];

        foreach ($names as $name) {
            if (!is_string($name) || trim($name) === '' || mb_strlen($name) > 100) {
                return 'A market has a name of at most 100 characters, in every language it is named in.';
            }
        }

        $unknown = array_diff(array_keys((array) $market->names), LocalisedSettings::activeLocales());

        return $unknown === [] ? null : 'This installation has no language ' . implode(', ', $unknown) . '.';
    }

    private function refusalOfTheTimezone(string $timezone): ?string
    {
        return str_contains($timezone, '/') && in_array($timezone, DateTimeZone::listIdentifiers(), true)
            ? null
            : 'Its time zone is one the IANA database names by its place, such as Africa/Cairo. An offset such as +02:00 would be wrong for half of the year in a country that moves its clock.';
    }

    private function refusalOfTheLanguages(Market $market): ?string
    {
        $installed = LocalisedSettings::activeLocales();
        $listed = array_values((array) $market->languages);
        $default = (string) $market->default_language;
        $unknown = array_diff(array_filter([...$listed, $default]), $installed);

        return match (true) {
            $unknown !== [] => 'This installation has no language ' . implode(', ', $unknown) . '.',
            $listed !== [] && $default !== '' && !in_array($default, $listed, true) => 'The language a market writes in first is one of the languages it presents.',
            default => null,
        };
    }

    /** @param array<string, array<string, mixed>> $phones */
    private function refusalOfThePhone(Market $market, array $phones): ?string
    {
        if ($market->phone === null || $market->country !== $market->code) {
            return null;
        }

        $dialling = (string) ($market->phone['country_code'] ?? '');
        $length = (int) ($market->phone['national_length'] ?? 0);
        $holder = $this->whoseNumbersCouldBeTakenForTheirs(country: (string) $market->country, dialling: $dialling, length: $length, phones: $phones);

        return match (true) {
            preg_match('/^[1-9]\d{0,3}$/', $dialling) !== 1 => 'A dialling code is one to four digits, without the plus and the zeros before it.',
            $length < 5 || $length > 12 => 'A national number has five to twelve digits, counted without the zero it may be dialled with.',
            $holder !== null => "The dialling code {$dialling} is the code of {$holder}, and a customer's number could not be told apart in the two.",
            default => null,
        };
    }

    /**
     * Another country with this dialling code, or null when there is none or when the two may share it. Two may that were given one code and write numbers of one
     * length: a number is then kept, compared and sent as the same digits whichever of the two it is read for, and nothing asks it which country it is of.
     *
     * @param array<string, array<string, mixed>> $phones
     */
    private function whoseNumbersCouldBeTakenForTheirs(string $country, string $dialling, int $length, array $phones): ?string
    {
        $shareIt = self::ONE_DIALLING_CODE_FOR_SEVERAL[$dialling] ?? [];

        foreach ($phones as $other => $rule) {
            $mayShare = in_array($country, $shareIt, true) && in_array($other, $shareIt, true) && (int) ($rule['national_length'] ?? 0) === $length;

            if ((string) ($rule['country_code'] ?? '') === $dialling && !$mayShare) {
                return (string) $other;
            }
        }

        return null;
    }

    private function refusalOfThePattern(string $of, mixed $pattern): ?string
    {
        if ($pattern === null) {
            return null;
        }

        $isWhole = is_string($pattern) && mb_strlen($pattern) <= self::LONGEST_PATTERN && str_starts_with($pattern, '/^') && str_ends_with($pattern, '$/');

        // A pattern that does not compile raises a warning beside its answer, and it is the answer that is asked for here.
        return $isWhole && @preg_match($pattern, '') !== false ? null : "The {$of} pattern is a regular expression over the whole value, such as /^\\d{5}\$/.";
    }

    private function refusalOfThePlaces(Market $market): ?string
    {
        return in_array($market->address_places, [null, self::PLACES_AS_FREE_TEXT, self::PLACES_FROM_THE_LIST], true) ? null : 'The places of an address are free text or picked from the list.';
    }

    /** A page of the platform that begins with the same segment would be read as this market, or this market as that page. */
    private function refusalOfThePath(string $path): ?string
    {
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (strtok($route->uri(), '/') === $path) {
                return "An address of the platform already begins with /{$path}.";
            }
        }

        return is_dir(public_path($path)) ? "A directory of the website is already called {$path}." : null;
    }

    public static function isACountry(string $code): bool
    {
        return in_array($code, array_column(GlobalConstant::COUNTRIES, 'code'), true);
    }

    /** Whether the row's country is the one its code stands in once it is laid, which is what a second shop that names its country in vain fails. */
    public static function standsWhereItSays(Market $market): bool
    {
        return StorefrontCountry::of((string) $market->code) === $market->country;
    }
}
