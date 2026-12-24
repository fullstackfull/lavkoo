<?php

namespace App\Services\Storefront;

use Closure;

/**
 * The storefront one request is served from, and the country that storefront stands in: two answers, because a country may hold more than one shop
 * ({@see StorefrontCountry}).
 *
 *  - {@see $storefront} is the SHOP: the value of every `storefront_country` column, of the `X-Storefront` header, of the path and of the cache key. The
 *    catalogue, prices, stock, theme, carts and orders are read by it.
 *  - {@see $country} is the COUNTRY it stands in: addresses, the border, the selling company, the tax setup, the gateways, phone and postal rules, employees
 *    and the wallet are read by it.
 *
 * They are one code for a country's own shop, which is every storefront the platform ships with. A new reader says which of the two it means in
 * tests/Unit/Architecture/EveryReaderOfTheStorefrontKeySaysWhichOfTheTwoItMeansTest.php.
 *
 * The Saudi storefront owns every cache key that exists today, so its keys, and every key while storefronts are switched off, stay exactly as they are.
 */
final readonly class StorefrontContext
{
    /**
     * The market that owns the UNPREFIXED cache key: the market whose entries this platform already had cached before storefronts existed.
     *
     * A literal, deliberately, and not {@see StorefrontResolver::defaultCountry()}. Reading the configured default market here would mean
     * that changing it -- which owner decision A1-03 makes a recorded, changeable decision -- handed the new default market the bare key,
     * and the bare key holds entries built from the Saudi catalogue. The new market would read another market's cached lists.
     *
     * What it IS coupled to is the pre-migration half of {@see StorefrontCatalog}: before the `storefront_country` column exists, the
     * unmarked catalogue rows are served to the CONFIGURED default market, so the market that owns the bare key and the market that owns
     * the unmarked rows have to be the same one. They are, while the default market is Saudi Arabia.
     * `StorefrontCacheKeyOwnershipTest::test_the_unprefixed_key_belongs_to_the_market_the_platform_serves_by_default` fails on any other
     * configuration rather than letting it ship quietly, and moving the default market means moving both halves together.
     */
    private const UNSCOPED_COUNTRY = 'SA';

    /** The shop itself: the key it is configured, stored, addressed and cached under. */
    public string $storefront;

    /**
     * @param string $country the country the storefront stands in
     * @param string|null $storefront the storefront's own key, where it is not that country: a second shop there. The country's own shop names none.
     */
    public function __construct(
        public string $country,
        public string $currency,
        private bool $storefrontsEnabled,
        ?string $storefront = null,
    ) {
        $this->storefront = $storefront ?? $country;
    }

    /**
     * The context the request was bound to. An address of a storefront that binds none, as `/api/v1/config` and most lists of the app do, is answered for the
     * storefront the request names, and everything else for the default one: panels, queues, console commands and tests.
     */
    public static function current(): self
    {
        return app()->bound(self::class) ? app(self::class) : StorefrontCatalog::contextOfUnboundRequest() ?? StorefrontResolver::fromConfig()->context();
    }

    /**
     * Runs the callback in this storefront, then puts the request's own storefront back: a queue worker or a recovery runs one job after
     * another in one process, so a storefront left bound would narrow the next one.
     */
    public function serve(Closure $callback): mixed
    {
        $requestContext = app()->bound(self::class) ? app(self::class) : null;
        app()->instance(self::class, $this);

        try {
            return $callback();
        } finally {
            $requestContext === null ? app()->forgetInstance(self::class) : app()->instance(self::class, $requestContext);
        }
    }

    /**
     * The key the Saudi storefront keeps, followed by the key each other configured storefront writes under. Invalidation forgets all
     * of them, so a publish or a category change reaches every market, whether or not the storefronts are switched on.
     *
     * @return list<string>
     */
    public static function keysForEveryStorefront(string $key): array
    {
        $keys = [$key];

        foreach (StorefrontResolver::fromConfig()->configuredCountries() as $storefront) {
            if ($storefront !== self::UNSCOPED_COUNTRY) {
                $keys[] = self::scoped($storefront, $key);
            }
        }

        return $keys;
    }

    /**
     * The keys that the given storefronts write one key under: the Saudi storefront's own key, and the key each other one is scoped to. A publish of one storefront's theme forgets
     * these and no others.
     *
     * @param list<string> $countries the keys of the storefronts
     *
     * @return list<string>
     */
    public static function keysForStorefronts(array $countries, string $key): array
    {
        return array_values(array_unique(array_map(
            static fn (string $storefront): string => strtoupper($storefront) === self::UNSCOPED_COUNTRY ? $key : self::scoped(strtoupper($storefront), $key),
            $countries,
        )));
    }

    public function scopedCacheKey(string $key): string
    {
        if (!$this->storefrontsEnabled || $this->storefront === self::UNSCOPED_COUNTRY) {
            return $key;
        }

        return self::scoped($this->storefront, $key);
    }

    private static function scoped(string $storefront, string $key): string
    {
        return "storefront:{$storefront}:{$key}";
    }
}
