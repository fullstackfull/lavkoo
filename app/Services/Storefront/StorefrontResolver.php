<?php

namespace App\Services\Storefront;

use App\Services\Markets\MarketIsNotInForce;
use App\Services\Markets\MarketRegister;
use Closure;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * Chooses the storefront for a request. The market whose path the request was served under wins over everything, because it is the
 * address the visitor is on (A1-05); then a choice the visitor made explicitly, then the header an app sends, then the market the visitor
 * chose on an earlier page and the site remembered (A1-06, {@see StorefrontChoice}), then the path prefix of a request that was not
 * stripped, then the default. While storefronts are switched off, every request resolves to the default country, which is the
 * Saudi storefront the platform runs today. A country that is configured but not active is never chosen.
 *
 * What makes a country ACTIVE is the `active` key of its configured entry, and -- once
 * `gcc.storefronts.lifecycle.opens_a_market` is on, which it is not as the platform ships -- also a lifecycle record an operator wrote
 * taking it to active ({@see alsoTheMarketsAnOperatorOpened()}). That overlay only ever opens a market; nothing here closes one, which
 * stays the lifecycle's own job ({@see StorefrontLifecycle}).
 *
 * What it chooses, lists and is asked about is a STOREFRONT: the key of an entry of `gcc.storefronts.countries`. Its methods say "country" because every
 * entry the platform ships with is a country's own shop, whose key is that country's code; a key is not a country, and the three answers that are about the
 * country a storefront stands in say so: {@see countryOf()}, {@see countriesServed()} and the `country` of the context it builds ({@see StorefrontCountry}).
 *
 * ## The default storefront is two answers, and only one of them moves
 *
 *  - {@see landingStorefront()} is the market a visitor who names none is served. An administrator moves it from the panel ({@see StorefrontDefault}), to any
 *    market that may sell. It decides what such a visitor sees and which market has the bare addresses, and nothing else.
 *  - {@see defaultCountry()} is the market the platform started in: the one every row that names no market belongs to -- an order, a balance, an invoice, a
 *    warehouse, a theme, a setting. Nothing an administrator does moves it, because moving it would hand one country's history to another.
 *
 * They are one market until somebody moves the first. A new reader asks for the first only when it is about a VISITOR who has not said where they are.
 */
final class StorefrontResolver
{
    public const HEADER = 'X-Storefront';

    private readonly string $defaultCountry;

    private readonly string $landingStorefront;

    /**
     * @param string $defaultCountry the market the platform started in. It is always a country's own shop, so its key is that country's code as well.
     * @param array<string, array{path: string, currency: string, active?: bool, country?: string}> $countries keyed by storefront: a country's ISO code, or the
     *                                                                                                          key of a second shop there
     * @param string|null $landingStorefront the market a visitor who names none is served, where an administrator moved it. One that cannot be served is
     *                                       ignored and never refused: a recorded choice that went stale must not take the site down.
     * @param (Closure(string): bool)|null $mayBeOfTheRegister whether a storefront that is not among $countries may be one the register of markets holds
     */
    public function __construct(
        private readonly bool $enabled,
        string $defaultCountry,
        private readonly array $countries,
        ?string $landingStorefront = null,
        private readonly ?Closure $mayBeOfTheRegister = null,
    ) {
        $this->defaultCountry = $this->requireCountry($defaultCountry);

        if (!$this->isActive($this->defaultCountry)) {
            throw new InvalidArgumentException("Default storefront country [{$defaultCountry}] is not active.");
        }

        if ($this->countryOf($this->defaultCountry) !== $this->defaultCountry) {
            throw new InvalidArgumentException("Default storefront country [{$defaultCountry}] is a second shop in a country, which cannot be the default.");
        }

        if ($this->enabled) {
            foreach ($this->countries as $code => $country) {
                if (!self::isComplete($country)) {
                    throw new InvalidArgumentException("Storefront country [{$code}] needs a path and a currency.");
                }
            }
        }

        $landing = strtoupper(trim((string) $landingStorefront));
        $this->landingStorefront = $this->enabled && $this->servesStorefront($landing) && $this->countryOf($landing) === $landing ? $landing : $this->defaultCountry;
    }

    public static function fromConfig(): self
    {
        $enabled = (bool) config('gcc.storefronts.enabled');
        $defaultCountry = (string) config('gcc.storefronts.default_country');
        $countries = (array) config('gcc.storefronts.countries');
        $mayBeOfTheRegister = static fn (string $code): bool => app(MarketRegister::class)->mayHold(storefront: $code);

        // While storefronts are off nothing depends on the configuration, so a cached config that predates it, or a typo in it, must not take the site down.
        if (!$enabled && !self::servesDefaultCountry(countries: $countries, defaultCountry: $defaultCountry)) {
            return new self(
                enabled: false,
                defaultCountry: HomeCountry::code(),
                countries: [HomeCountry::code() => ['path' => HomeCountry::path(), 'currency' => HomeCountry::currency(), 'active' => true]],
                mayBeOfTheRegister: $mayBeOfTheRegister,
            );
        }

        return new self(
            enabled: $enabled,
            defaultCountry: $defaultCountry,
            countries: self::alsoTheMarketsAnOperatorOpened(countries: $countries, enabled: $enabled),
            landingStorefront: is_string($landing = config('gcc.storefronts.landing_country')) ? $landing : null,
            mayBeOfTheRegister: $mayBeOfTheRegister,
        );
    }

    /**
     * Every storefront the configuration describes, each with whether it is open: by the configuration, or by an operator. For a report that has to name
     * the storefronts nobody can reach as well, and that must answer while storefronts are off, or while one entry is broken and {@see fromConfig()}
     * would refuse them all. Nothing here says a storefront may be served: that is {@see servesStorefront()}.
     *
     * @return array<array-key, mixed> the entries as `gcc.storefronts.countries` writes them
     */
    public static function configuredStorefronts(): array
    {
        return self::alsoTheMarketsAnOperatorOpened(countries: (array) config('gcc.storefronts.countries'), enabled: (bool) config('gcc.storefronts.enabled'));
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
            // runs in, so a check here would be a branch nothing can reach. Pinned by the test of that refusal. A retired market keeps the
            // record of the day it was paused, and that record opens nothing any more.
            if (isset($countries[$code]) && !($countries[$code][MarketRegister::RETIRED] ?? false)) {
                $countries[$code]['active'] = true;
            }
        }

        return $countries;
    }

    private static function servesDefaultCountry(array $countries, string $defaultCountry): bool
    {
        $code = strtoupper(trim($defaultCountry));

        return isset($countries[$code])
            && self::isComplete($countries[$code])
            && ($countries[$code]['active'] ?? false) === true
            && StorefrontCountry::standsIn(storefront: $code, storefronts: $countries) === $code;
    }

    /** A country that can be served has a path and a currency. Without them the first request that reads the context fails. */
    private static function isComplete(mixed $country): bool
    {
        return is_array($country)
            && is_string($country['path'] ?? null) && trim($country['path']) !== ''
            && is_string($country['currency'] ?? null) && trim($country['currency']) !== '';
    }

    /** The key of the storefront chosen, which is not always the code of the country it stands in. */
    public function resolve(?string $explicitChoice = null, ?string $path = null, ?string $headerChoice = null, ?string $rememberedChoice = null): string
    {
        if (!$this->enabled) {
            return $this->defaultCountry;
        }

        return $this->countryOfChoice($explicitChoice)
            ?? $this->countryOfChoice($headerChoice)
            ?? $this->countryOfChoice($rememberedChoice)
            ?? $this->countryOfPath($path)
            ?? $this->landingStorefront;
    }

    public function context(?string $explicitChoice = null, ?string $path = null, ?string $headerChoice = null, ?string $rememberedChoice = null): StorefrontContext
    {
        $storefront = $this->resolve(explicitChoice: $explicitChoice, path: $path, headerChoice: $headerChoice, rememberedChoice: $rememberedChoice);

        return $this->contextOf(storefront: $storefront, currency: $this->currencyOf($storefront));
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
     * The context of a storefront this platform recorded itself, active or not, or no longer configured at all. A visitor can only reach an
     * active storefront, but a payment that was taken there has to be finished there, even if the storefront was switched off, or its entry
     * was deleted, in the meantime. Narrowing needs only the code, so a storefront that is gone from the configuration takes the default
     * one's currency and is its own country. Null for a value that is not a two-letter code.
     *
     * A market that was added from the panel is not one of those: its orders are in its own money, so while the register that names that money is not in force
     * the answer is refused and never the default market's.
     *
     * @throws MarketIsNotInForce
     */
    public function contextOfRecordedCountry(?string $countryCode): ?StorefrontContext
    {
        $code = self::recordedStorefront($countryCode);

        if ($code === null) {
            return null;
        }

        $this->refuseAMarketThatIsNotInForce(storefront: $code);

        return $this->contextOf(storefront: $code, currency: $this->currencyOf(isset($this->countries[$code]) ? $code : $this->defaultCountry));
    }

    /**
     * Refuses a market of the register that the configuration in force does not have, before anything is counted for it. Every other code is let through.
     *
     * @throws MarketIsNotInForce
     */
    public function refuseAMarketThatIsNotInForce(?string $storefront): void
    {
        $code = self::recordedStorefront($storefront);

        if ($code !== null && !isset($this->countries[$code]) && $this->mayBeOfTheRegister !== null && ($this->mayBeOfTheRegister)($code)) {
            throw MarketIsNotInForce::named(code: $code);
        }
    }

    /** The key of the storefront a record names, for a reader that asks nothing about its money. Null for a value that is not a two-letter code. */
    public static function recordedStorefront(?string $countryCode): ?string
    {
        $code = strtoupper(trim((string) $countryCode));

        return preg_match('/^[A-Z]{2}$/', $code) === 1 ? $code : null;
    }

    /** What work that belongs to no visitor is done in -- a panel, a queue, a console command: the market the platform started in, whoever is served first. */
    public function contextOfTheMarketItStartedIn(): StorefrontContext
    {
        return $this->contextOf(storefront: $this->defaultCountry, currency: $this->currencyOf($this->defaultCountry));
    }

    private function contextOf(string $storefront, string $currency): StorefrontContext
    {
        return new StorefrontContext(
            country: $this->countryOf($storefront),
            currency: $currency,
            storefrontsEnabled: $this->enabled,
            storefront: $storefront,
        );
    }

    /** The country this storefront stands in: its own key, except for a second shop in a country. */
    public function countryOf(string $storefront): string
    {
        return StorefrontCountry::standsIn(storefront: $storefront, storefronts: $this->countries);
    }

    /** @return list<string> the countries a storefront stands in, each once, active or not: what is kept per COUNTRY is listed by these and not by the storefronts */
    public function countriesServed(): array
    {
        return StorefrontCountry::servedBy(storefronts: $this->countries);
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    /**
     * Whether this storefront is served at all: it is configured, and open by the configuration or by an operator. A storefront that is not
     * served cannot be reached by anybody, whatever its lifecycle record says, so nothing invites a visit to it.
     */
    public function servesStorefront(string $countryCode): bool
    {
        $code = strtoupper(trim($countryCode));

        return isset($this->countries[$code]) && $this->isActive($code);
    }

    /**
     * The market the platform started in, and the country it stands in: one code, because it is always a country's own shop. Every row that names no market is
     * this one's, so it never moves. Which market a visitor is served first is {@see landingStorefront()}.
     */
    public function defaultCountry(): string
    {
        return $this->defaultCountry;
    }

    /** The storefront a visitor who names none is served, which is also the one with the bare addresses. The market the platform started in until an administrator moves it. */
    public function landingStorefront(): string
    {
        return $this->landingStorefront;
    }

    /**
     * The key of every configured storefront, active or not: invalidation has to reach a storefront that was switched off after its entries were cached.
     * What is kept per country, and not per shop, is listed by {@see countriesServed()}.
     *
     * @return list<string>
     */
    public function configuredCountries(): array
    {
        return array_keys($this->countries);
    }

    /**
     * The storefronts a person is given to choose from: every configured one while the shop sells in several countries, open or not, because a market is prepared before
     * it opens; the shop's own alone while it sells in one, where nobody is asked for a country (DEF-PORT-61). Only a choice is made of this. What a row already says of
     * another market stays true with the switch off, and is read and kept by {@see configuredCountries()}.
     *
     * @return list<string>
     */
    public function storefrontsOffered(): array
    {
        return $this->enabled ? $this->configuredCountries() : [$this->defaultCountry];
    }

    /** @return list<string> the countries those stand in, each once: for what is chosen per COUNTRY and not per shop */
    public function countriesOffered(): array
    {
        return $this->enabled ? $this->countriesServed() : [$this->defaultCountry];
    }

    /**
     * The storefronts a request can actually be served from: the active ones, or the default one alone while storefronts are off,
     * because it is the only one a request can reach then. A configured storefront that is not active is not one of them, so a caller that
     * names one can reach no catalogue it could not reach by asking for that storefront.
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
     * @return list<array{country: string, path: string, currency: string, is_default: bool}> `country` is the storefront's key: what a caller sends back to be
     *                                                                                        served from it
     */
    public function activeStorefronts(): array
    {
        return array_map(fn (string $code) => [
            'country' => $code,
            'path' => $this->countries[$code]['path'],
            'currency' => $this->countries[$code]['currency'],
            'is_default' => $code === $this->landingStorefront,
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
