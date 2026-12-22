<?php

namespace App\Services\Storefront;

use Illuminate\Contracts\Database\Query\Builder;

/**
 * The COUNTRY a storefront stands in, which is not the storefront (docs/gcc/DECISIONS.md: Country, Storefront and Legal Entity are three things).
 *
 * A storefront is a SHOP. Its key is the key of its entry in `gcc.storefronts.countries`, and that key is what every `storefront_country` column, the
 * `X-Storefront` header, the path and the cache hold: the catalogue, the prices, the stock, the theme, the carts and the orders belong to it. A country is
 * where the shop stands, and it decides what is the same for every shop there: the regions and cities of an address, whether a sale crosses a border, the
 * selling company, the tax setup, the gateways, how a phone number and a postal code are written, whom an employee of the country may see, and the one
 * wallet a customer has there.
 *
 * The two are one code for a country's OWN shop, which is every storefront the platform ships with, so asking here costs one configuration read and changes
 * no answer. They differ for a SECOND shop in a country: an entry that names the `country` it stands in, under a code ISO 3166-1 leaves to its users (XA to
 * XZ), which is no country and never will be, so neither code can be taken for the other.
 *
 * An entry is believed only when what it says can be true: the key is one of those codes, and the country it names is an entry of its own that trades in the
 * same currency, because a wallet of that country is money of that currency. Anything else is read as if it named nothing -- the shop is then its own
 * country, one with no addresses, no company and no tax setup, so it cannot sell -- rather than being given another country's.
 */
final class StorefrontCountry
{
    private const SECOND_SHOP_KEY = '/^X[A-Z]$/';

    /** The country this storefront stands in. A code that is no second shop -- a country, configured or not -- is its own answer. */
    public static function of(string $storefront): string
    {
        return self::standsIn(storefront: $storefront, storefronts: self::configured());
    }

    /**
     * The storefronts that stand in this country, its own first: what a list of ROWS is narrowed by when a country decides who may see them. A country with no
     * storefront of its own is answered alone, so rows recorded for one that has since left the configuration are still found.
     *
     * @return list<string>
     */
    public static function storefrontsIn(string $country): array
    {
        $code = self::normalised($country);
        $storefronts = self::configured();

        $others = array_filter(
            array_map(self::normalised(...), array_keys($storefronts)),
            static fn (string $storefront): bool => $storefront !== $code && self::standsIn(storefront: $storefront, storefronts: $storefronts) === $code,
        );

        return [$code, ...array_values($others)];
    }

    /**
     * Keeps the rows recorded in any shop of this country: what a balance, a statement or a count that belongs to a COUNTRY is made of, in a table whose
     * column records the storefront. A country with one shop is asked for by itself, so it is read by the query it has always been read by.
     *
     * @template TBuilder of Builder
     * @param TBuilder $rows
     * @return TBuilder
     */
    public static function onlyRowsOf(string $country, Builder $rows, string $column): Builder
    {
        $storefronts = self::storefrontsIn($country);

        return count($storefronts) === 1 ? $rows->where($column, $storefronts[0]) : $rows->whereIn($column, $storefronts);
    }

    /** @return list<string> the countries the platform has a storefront in, each once, in the order they are configured */
    public static function served(): array
    {
        return self::servedBy(storefronts: self::configured());
    }

    /** Whether this storefront is a second shop in a country: one whose key is not the country it stands in. */
    public static function isASecondShop(string $storefront): bool
    {
        return self::of($storefront) !== self::normalised($storefront);
    }

    /**
     * Why a record that is kept per COUNTRY may not be filed under this code, or null when it may: it is a second shop's key, and a row filed under it would
     * be read by nobody, because every reader of such a record asks for the country. The sentence names the country, so an operator files it there.
     */
    public static function refusalToFileUnder(string $code): ?string
    {
        return self::isASecondShop($code)
            ? sprintf('%s is a second shop in %s, and this is kept once for the country: file it under %s.', self::normalised($code), self::of($code), self::of($code))
            : null;
    }

    /**
     * The country an entry names and is not believed about, or null when it names none or is believed. Whoever wrote it has to be told: the shop is then its
     * own country, which cannot sell, and nothing else would say why.
     */
    public static function namedInVainBy(string $storefront): ?string
    {
        $named = self::configured()[self::normalised($storefront)]['country'] ?? null;

        return $named === null || (is_string($named) && self::normalised($named) === self::of($storefront)) ? null : (is_string($named) ? $named : get_debug_type($named));
    }

    /**
     * The same rule over a map that was handed over, for {@see StorefrontResolver}, which is built on one and reads no configuration afterwards.
     *
     * @param array<string, mixed> $storefronts the entries of `gcc.storefronts.countries`, keyed by storefront
     */
    public static function standsIn(string $storefront, array $storefronts): string
    {
        $key = self::normalised($storefront);
        $named = $storefronts[$key]['country'] ?? null;
        $country = is_string($named) ? self::normalised($named) : '';

        return self::mayStandIn(storefront: $key, country: $country, storefronts: $storefronts) ? $country : $key;
    }

    /**
     * @param array<string, mixed> $storefronts
     * @return list<string>
     */
    public static function servedBy(array $storefronts): array
    {
        return array_values(array_unique(array_map(
            static fn (int|string $storefront): string => self::standsIn(storefront: (string) $storefront, storefronts: $storefronts),
            array_keys($storefronts),
        )));
    }

    /** @param array<string, mixed> $storefronts */
    private static function mayStandIn(string $storefront, string $country, array $storefronts): bool
    {
        return preg_match(self::SECOND_SHOP_KEY, $storefront) === 1
            && preg_match(self::SECOND_SHOP_KEY, $country) !== 1
            && isset($storefronts[$country])
            && ($storefronts[$storefront]['currency'] ?? null) === ($storefronts[$country]['currency'] ?? null);
    }

    /** @return array<string, mixed> */
    private static function configured(): array
    {
        return (array) config('gcc.storefronts.countries');
    }

    private static function normalised(int|string $code): string
    {
        return strtoupper(trim((string) $code));
    }
}
