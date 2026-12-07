<?php

namespace App\Services\Storefront;

use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * Chooses the storefront country for a request. The market whose path the request was served under wins over everything, because it is the
 * address the visitor is on (A1-05); then a choice the visitor made explicitly, then the header an app sends, then the market the visitor
 * chose on an earlier page and the site remembered (A1-06, {@see StorefrontChoice}), then the path prefix of a request that was not
 * stripped, then the default. While storefronts are switched off, every request resolves to the default country, which is the
 * Saudi storefront the platform runs today. A country that is configured but not active is never chosen.
 *
 * What makes a country ACTIVE is the `active` key of its configured entry, and -- once
 * `gcc.storefronts.lifecycle.opens_a_market` is on, which it is not as the platform ships -- also a lifecycle record an operator wrote
 * taking it to active ({@see alsoTheMarketsAnOperatorOpened()}). That overlay only ever opens a market; nothing here closes one, which
 * stays the lifecycle's own job ({@see StorefrontLifecycle}).
 */
final class StorefrontResolver
{
    public const HEADER = 'X-Storefront';

    /** The country the platform has always served: it stands in for a missing or broken configuration while storefronts are off. */
    private const BUILT_IN_COUNTRY = 'SA';

    private readonly string $defaultCountry;

    /**
     * @param array<string, array{path: string, currency: string, active?: bool}> $countries keyed by ISO country code
     */
    public function __construct(
        private readonly bool $enabled,
        string $defaultCountry,
        private readonly array $countries,
    ) {
        $this->defaultCountry = $this->requireCountry($defaultCountry);

        if (!$this->isActive($this->defaultCountry)) {
            throw new InvalidArgumentException("Default storefront country [{$defaultCountry}] is not active.");
        }

        if ($this->enabled) {
            foreach ($this->countries as $code => $country) {
                if (!self::isComplete($country)) {
                    throw new InvalidArgumentException("Storefront country [{$code}] needs a path and a currency.");
                }
            }
        }
    }

    public static function fromConfig(): self
    {
        $enabled = (bool) config('gcc.storefronts.enabled');
        $defaultCountry = (string) config('gcc.storefronts.default_country');
        $countries = (array) config('gcc.storefronts.countries');

        // While storefronts are off nothing depends on the configuration, so a cached config that predates it, or a typo in it, must not take the site down.
        if (!$enabled && !self::servesDefaultCountry(countries: $countries, defaultCountry: $defaultCountry)) {
            return new self(
                enabled: false,
                defaultCountry: self::BUILT_IN_COUNTRY,
                countries: [self::BUILT_IN_COUNTRY => ['path' => 'sa', 'currency' => 'SAR', 'active' => true]],
            );
        }

        return new self(enabled: $enabled, defaultCountry: $defaultCountry, countries: self::alsoTheMarketsAnOperatorOpened(countries: $countries, enabled: $enabled));
    }

    /**
     * The configured markets, plus any an operator has taken to ACTIVE through the lifecycle (A1-18).
     *
     * Closing a market has always been an operator's to do -- `gcc:storefront:state ... pause` and the admin screen, in the database,
     * per market, with an audit line. OPENING one was a developer's: `isActive()` reads the literal `active` key of `config/gcc.php`,
     * which no command, screen or setting writes, so making a market reachable meant an edit and a deploy. That is the half of
     * "an operator opens or closes one market without editing code" this closes.
     *
     * It only ever turns `active` ON. A market the configuration serves is left exactly as it is, whatever its lifecycle says, because
     * turning it off here would change what a PAUSED market does today -- browse-only means shown and not selling, which is the
     * lifecycle's own job and is already built. So Saudi Arabia, which the configuration serves, is untouched in every configuration.
     * A market an operator opened through this path answers the same way: it stays reachable once stopped, and the stop decides what
     * it may sell ({@see MarketsAnOperatorHasOpened}, which counts a paused market as one an operator has opened).
     *
     * **Ships off** (`gcc.storefronts.lifecycle.opens_a_market`), and with it off not one row is read: the switch is answered before
     * {@see MarketsAnOperatorHasOpened} is asked anything, so an installation that has not opted in makes no query here at all. It is
     * inert as well while storefronts are off, where every request resolves to the default country anyway.
     *
     * @param array<string, array{path: string, currency: string, active?: bool}> $countries
     *
     * @return array<string, array{path: string, currency: string, active?: bool}>
     */
    private static function alsoTheMarketsAnOperatorOpened(array $countries, bool $enabled): array
    {
        if (!$enabled || !(bool) config('gcc.storefronts.lifecycle.opens_a_market', false)) {
            return $countries;
        }

        foreach (app(MarketsAnOperatorHasOpened::class)->codes() as $code) {
            // A market this map does not describe is not conjured by a record. Completeness is NOT checked here: the constructor
            // below refuses a configured market with no path or currency while storefronts are on, which is the only state this
            // runs in, so a check here would be a branch nothing can reach. Pinned by the test of that refusal.
            if (isset($countries[$code])) {
                $countries[$code]['active'] = true;
            }
        }

        return $countries;
    }

    private static function servesDefaultCountry(array $countries, string $defaultCountry): bool
    {
        $code = strtoupper(trim($defaultCountry));

        return isset($countries[$code]) && self::isComplete($countries[$code]) && ($countries[$code]['active'] ?? false) === true;
    }

    /** A country that can be served has a path and a currency. Without them the first request that reads the context fails. */
    private static function isComplete(mixed $country): bool
    {
        return is_array($country)
            && is_string($country['path'] ?? null) && trim($country['path']) !== ''
            && is_string($country['currency'] ?? null) && trim($country['currency']) !== '';
    }

    public function resolve(?string $explicitChoice = null, ?string $path = null, ?string $headerChoice = null, ?string $rememberedChoice = null): string
    {
        if (!$this->enabled) {
            return $this->defaultCountry;
        }

        return $this->countryOfChoice($explicitChoice)
            ?? $this->countryOfChoice($headerChoice)
            ?? $this->countryOfChoice($rememberedChoice)
            ?? $this->countryOfPath($path)
            ?? $this->defaultCountry;
    }

    public function context(?string $explicitChoice = null, ?string $path = null, ?string $headerChoice = null, ?string $rememberedChoice = null): StorefrontContext
    {
        $country = $this->resolve(explicitChoice: $explicitChoice, path: $path, headerChoice: $headerChoice, rememberedChoice: $rememberedChoice);

        return new StorefrontContext(country: $country, currency: $this->currencyOf($country), storefrontsEnabled: $this->enabled);
    }

    /**
     * The storefront a request asks for: the market whose path it was served under, then its explicit choice, then its header, then its
     * path, then the default.
     *
     * The served market comes first because it is the address the visitor is actually on (A1-05): the path prefix was taken off before
     * routing, so the path no longer carries it, and a `?storefront=` on a `/kw/` URL contradicts the page it is on rather than choosing
     * a market. Nothing sets that attribute while the path switch is off, so every other request resolves exactly as it did.
     */
    public function contextForRequest(Request $request): StorefrontContext
    {
        $servedCountry = $request->attributes->get(StorefrontPathPrefix::SERVED_COUNTRY);
        $explicitChoice = is_string($servedCountry) ? $servedCountry : $request->query('storefront');
        $headerValues = $request->headers->all(self::HEADER);

        return $this->context(
            explicitChoice: is_string($explicitChoice) ? $explicitChoice : null,
            path: $request->path(),
            headerChoice: count($headerValues) === 1 && is_string($headerValues[0]) ? $headerValues[0] : null,
            rememberedChoice: app(StorefrontChoice::class)->remembered(),
        );
    }

    /** The market whose configured path this path begins with, when that market is active: the reader the path routing strips by (A1-05). */
    public function countryOfPathPrefix(?string $path): ?string
    {
        return $this->countryOfPath($path);
    }

    /**
     * The context of a country this platform recorded itself, active or not, or no longer configured at all. A visitor can only reach an
     * active storefront, but a payment that was taken there has to be finished there, even if the storefront was switched off, or its entry
     * was deleted, in the meantime. Narrowing needs only the code, so a country that is gone from the configuration takes the default
     * storefront's currency. Null for a value that is not a two-letter country code.
     */
    public function contextOfRecordedCountry(?string $countryCode): ?StorefrontContext
    {
        $code = strtoupper(trim((string) $countryCode));

        if (preg_match('/^[A-Z]{2}$/', $code) !== 1) {
            return null;
        }

        $currency = $this->currencyOf(isset($this->countries[$code]) ? $code : $this->defaultCountry);

        return new StorefrontContext(country: $code, currency: $currency, storefrontsEnabled: $this->enabled);
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    /**
     * Whether the configuration serves a storefront for this country at all: it is configured and switched on. A country it does not
     * serve cannot be reached by anybody, whatever its lifecycle record says, so nothing invites a visit to it.
     */
    public function servesStorefront(string $countryCode): bool
    {
        $code = strtoupper(trim($countryCode));

        return isset($this->countries[$code]) && $this->isActive($code);
    }

    public function defaultCountry(): string
    {
        return $this->defaultCountry;
    }

    /** Every configured country, active or not: invalidation has to reach a storefront that was switched off after its entries were cached. */
    public function configuredCountries(): array
    {
        return array_keys($this->countries);
    }

    /**
     * The countries a request can actually be served from: the active storefronts, or the default one alone while storefronts are off,
     * because it is the only one a request can reach then. A configured country that is not active is not one of them, so a caller that
     * names a country can reach no catalogue it could not reach by asking for that storefront.
     *
     * @return list<string>
     */
    public function reachableCountries(): array
    {
        return $this->enabled
            ? array_values(array_keys(array_filter($this->countries, fn (string $code) => $this->isActive($code), ARRAY_FILTER_USE_KEY)))
            : [$this->defaultCountry];
    }

    /**
     * @return list<array{country: string, path: string, currency: string, is_default: bool}>
     */
    public function activeStorefronts(): array
    {
        return array_map(fn (string $code) => [
            'country' => $code,
            'path' => $this->countries[$code]['path'],
            'currency' => $this->countries[$code]['currency'],
            'is_default' => $code === $this->defaultCountry,
        ], $this->reachableCountries());
    }

    public function currencyOf(string $countryCode): string
    {
        return $this->countries[$this->requireCountry($countryCode)]['currency'];
    }

    private function countryOfChoice(?string $explicitChoice): ?string
    {
        $code = strtoupper(trim((string) $explicitChoice));

        return isset($this->countries[$code]) && $this->isActive($code) ? $code : null;
    }

    private function countryOfPath(?string $path): ?string
    {
        $firstSegment = strtolower((string) strtok(trim((string) $path, '/'), '/'));

        foreach ($this->countries as $code => $country) {
            if ($firstSegment !== '' && $country['path'] === $firstSegment && $this->isActive($code)) {
                return $code;
            }
        }

        return null;
    }

    private function isActive(string $countryCode): bool
    {
        return ($this->countries[$countryCode]['active'] ?? false) === true;
    }

    private function requireCountry(string $countryCode): string
    {
        $code = strtoupper(trim($countryCode));

        if (!isset($this->countries[$code])) {
            throw new InvalidArgumentException("Storefront country [{$countryCode}] is not configured.");
        }

        return $code;
    }
}
