<?php

namespace App\Services\Markets;

use App\Contracts\Repositories\MarketRepositoryInterface;
use App\Models\Market;
use App\Services\Storefront\AppLanguageCode;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;

/**
 * Puts the register of markets in force for this process, by laying its rows INTO the configuration keys every reader of a market already reads
 * (`gcc.storefronts.countries`, `.phone`, `.postal_code.markets`, `.currency.decimals`, ...). There is no second place to ask: a reader that knew the six
 * markets of the configuration file knows the seventh without being told of the register.
 *
 * While `gcc.storefronts.register.enabled` (GCC_DYNAMIC_MARKETS) is off, which is how it ships, nothing is read and nothing is laid, and the configuration
 * is the file's to the byte. The same is true of a database that has no table yet.
 *
 * A market the FILE describes stays the file's. A row may change how such a market is called, its clock, the languages it writes in and how its numbers
 * and postal codes are recognised ({@see MarketRules::CHANGED_ON_A_SHIPPED_MARKET}); its code, country, path, currency, decimals and dialling code are never taken from
 * the row, whatever somebody wrote there, and `gcc:markets:compare` says that they differ. A market the file does not describe is laid whole and always
 * with `active` false: what opens it is its lifecycle and nothing else.
 *
 * What was laid is noted in the configuration beside it ({@see self::LAID}) and taken out again before it is laid anew. It is kept there and not in this object
 * because `config:cache` writes down what a booted application holds: the next process then finds the note with the entries and is not misled into reading a
 * laid market as one of the file's.
 */
#[Singleton]
final class MarketRegister
{
    public const SWITCH = 'gcc.storefronts.register.enabled';

    /** On the entry of a market that is described by the register alone. */
    public const ADDED = 'added_to_the_register';

    /** On the entry of a market that was retired: what was sold there keeps its currency and its name, and nobody opens it again until it is restored. */
    public const RETIRED = 'retired';

    private const LAID = 'gcc.storefronts.register.laid';

    private const STOREFRONTS = 'gcc.storefronts.countries';

    private const DECIMALS = 'gcc.storefronts.currency.decimals';

    private const PHONES = 'gcc.storefronts.phone';

    private const POSTAL_CODES = 'gcc.storefronts.postal_code.markets';

    private const DEFAULT_LANGUAGES = 'gcc.storefronts.language.by_country';

    private const LANGUAGES = 'gcc.storefronts.language.lists_by_country';

    private const GATEWAYS = 'gcc.payments.capabilities.gateways';

    /** A market that starts with no customer and no movement keeps its own balances from its first one, so none is ever read from the riyals of another. */
    private const BALANCES_OF_THEIR_OWN = ['gcc.storefronts.market_accounts.answers_for', 'gcc.storefronts.market_accounts.writes_for'];

    private const PLACES_CHECKED = 'address.markets_whose_places_are_checked';

    public function __construct(
        private readonly MarketRepositoryInterface $markets,
        private readonly MarketRules $rules,
    ) {
    }

    public static function isEnabled(): bool
    {
        return (bool) config(self::SWITCH, false);
    }

    /** Whether this storefront is described by the register alone, which is what every market that was added from the panel is. */
    public static function added(string $storefront): bool
    {
        return (bool) (config(self::STOREFRONTS)[strtoupper(trim($storefront))][self::ADDED] ?? false);
    }

    /** @return list<string> the countries whose own shop was added from the panel, which no list written in the code can name */
    public static function addedCountries(): array
    {
        return array_keys(array_filter(
            (array) config(self::STOREFRONTS),
            static fn (array $entry): bool => ($entry[self::ADDED] ?? false) && !isset($entry['country']),
        ));
    }

    /** @return list<string> the currencies only markets that were added from the panel trade in */
    public static function addedCurrencies(): array
    {
        $entries = collect((array) config(self::STOREFRONTS))->groupBy(static fn (array $entry): int => (int) ($entry[self::ADDED] ?? false));

        return $entries->get(1, collect())->pluck('currency')->diff($entries->get(0, collect())->pluck('currency'))->unique()->values()->all();
    }

    /**
     * What the register calls this storefront in the language the reader is served in, which is the one `translate()` answers in, or null where it says nothing
     * and the platform's own list of countries is asked.
     */
    public static function nameOf(string $storefront): ?string
    {
        $entry = config(self::STOREFRONTS)[strtoupper(trim($storefront))] ?? [];
        $names = $entry['names'] ?? [];

        return ($names === [] ? null : $names[getDefaultLanguage()] ?? null) ?? (($entry[self::ADDED] ?? false) ? $entry['name'] : null);
    }

    /**
     * What an app is told about the name of a storefront: the name of a market it was released before, and the names the register gives by the languages the
     * apps know. An app keeps the list it was given, so every language is in it and none has to be asked for again. Nothing is told of a market the register
     * says nothing about, whose name the apps have.
     *
     * @return array{name?: string, names?: array<string, string>}
     */
    public static function toldToTheApps(string $storefront): array
    {
        $entry = config(self::STOREFRONTS)[strtoupper(trim($storefront))] ?? [];
        $names = [];

        foreach ((array) ($entry['names'] ?? []) as $locale => $name) {
            $names[AppLanguageCode::of((string) $locale)] ??= (string) $name;
        }

        return [
            ...($entry[self::ADDED] ?? false) ? ['name' => (string) $entry['name']] : [],
            ...$names === [] ? [] : ['names' => $names],
        ];
    }

    /** @return list<string> every name the register gives this storefront, in whichever language */
    public static function namesOf(string $storefront): array
    {
        $entry = config(self::STOREFRONTS)[strtoupper(trim($storefront))] ?? [];

        return array_values(array_unique([...array_filter([$entry['name'] ?? null]), ...array_values($entry['names'] ?? [])]));
    }

    public static function isRetired(string $storefront): bool
    {
        return (bool) (config(self::STOREFRONTS)[strtoupper(trim($storefront))][self::RETIRED] ?? false);
    }

    public function applyToConfig(): void
    {
        $this->takeOutWhatWasLaid();

        if (!self::isEnabled()) {
            return;
        }

        foreach ($this->rows() as $market) {
            $this->lay(market: $market);
        }
    }

    /**
     * The configuration as the file has it, without what a row laid over it: what a row is compared with and imported from.
     *
     * @return array<string, array<string, mixed>>
     */
    public function shippedStorefronts(): array
    {
        return $this->withoutTheRegister(fn (): array => (array) config(self::STOREFRONTS));
    }

    /**
     * Runs the callback over the configuration of the file alone, and puts back what was laid over it afterwards.
     *
     * @template TAnswer
     * @param callable(): TAnswer $read
     * @return TAnswer
     */
    public function withoutTheRegister(callable $read): mixed
    {
        $laid = (array) config(self::LAID);

        if ($laid === []) {
            return $read();
        }

        $touched = array_unique([self::LAID, ...array_map(static fn (array $entry): string => $entry['map'] ?? $entry['list'], $laid)]);
        $inForce = array_combine($touched, array_map(config(...), $touched));
        $this->takeOutWhatWasLaid();

        try {
            return $read();
        } finally {
            config($inForce);
        }
    }

    /** @return Collection<int, Market> none while the table is not there, whoever asks */
    public function rows(): Collection
    {
        try {
            return $this->markets->all();
        } catch (QueryException $theRegisterCouldNotBeRead) {
            if ($this->markets->tableExists()) {
                report($theRegisterCouldNotBeRead);
            }

            return collect();
        }
    }

    /**
     * Whether a market the configuration in force does not have may be one of the register, and so must not be answered for by another market's currency: the
     * register is on, where every market that exists was laid, or it is off and still holds the row, or it is there and cannot be read.
     */
    public function mayHold(string $storefront): bool
    {
        return self::isEnabled() || $this->answers(static fn (MarketRepositoryInterface $markets): bool => $markets->ofCode(code: $storefront) !== null);
    }

    /** The same of a currency whose decimals the configuration in force does not name. */
    public function mayTradeIn(string $currency): bool
    {
        return $this->answers(static fn (MarketRepositoryInterface $markets): bool => $markets->anyTradesIn(currency: $currency));
    }

    /** @param callable(MarketRepositoryInterface): bool $question answered yes where there is a register nobody can read */
    private function answers(callable $question): bool
    {
        try {
            return $question($this->markets);
        } catch (QueryException) {
            return $this->markets->tableExists();
        }
    }

    private function lay(Market $market): void
    {
        $storefronts = (array) config(self::STOREFRONTS);
        $code = (string) $market->code;
        $refusal = $this->rules->refusalToLay(market: $market, storefronts: $storefronts, decimals: (array) config(self::DECIMALS));

        if ($refusal !== null) {
            report(new MarketCouldNotBeLaid("The register's row of {$code} is not laid over the configuration: {$refusal}"));

            return;
        }

        isset($storefronts[$code])
            ? $this->layOverAShippedMarket(market: $market, shipped: $storefronts[$code])
            : $this->layAnAddedMarket(market: $market);

        $this->layLanguages(market: $market);

        if ($market->address_places === MarketRules::PLACES_FROM_THE_LIST) {
            $this->append(list: self::PLACES_CHECKED, code: (string) $market->country);
        }
    }

    /** @param array<string, mixed> $shipped */
    private function layOverAShippedMarket(Market $market, array $shipped): void
    {
        $this->put(map: self::STOREFRONTS, key: (string) $market->code, value: array_replace($shipped, [
            'name' => $market->name,
            'timezone' => $market->timezone,
        ], $this->saidOnlyWhereItIsSo(market: $market)));

        if ($market->code !== $market->country) {
            return;
        }

        $phone = config(self::PHONES)[$market->country] ?? null;

        if (is_array($phone) && is_array($market->phone)) {
            $this->put(map: self::PHONES, key: (string) $market->country, value: array_replace($phone, ['pattern' => $market->phone['pattern'] ?? null]));
        }

        $this->put(map: self::POSTAL_CODES, key: (string) $market->country, value: $market->postal_code_pattern);
    }

    private function layAnAddedMarket(Market $market): void
    {
        $country = (string) $market->country;
        $isTheCountrysOwnShop = $country === $market->code;

        $this->put(map: self::STOREFRONTS, key: (string) $market->code, value: [
            'path' => $market->path,
            'currency' => $market->currency,
            'active' => false,
            'name' => $market->name,
            'timezone' => $market->timezone,
            self::ADDED => true,
            ...$isTheCountrysOwnShop ? [] : ['country' => $country],
            ...$this->saidOnlyWhereItIsSo(market: $market),
        ]);

        if ($market->decimals !== MarketRules::DECIMALS_OF_MOST_CURRENCIES && !isset(config(self::DECIMALS)[$market->currency])) {
            $this->put(map: self::DECIMALS, key: (string) $market->currency, value: $market->decimals);
        }

        if (!$isTheCountrysOwnShop) {
            return;
        }

        if (is_array($market->phone)) {
            $this->put(map: self::PHONES, key: $country, value: $market->phone);
        }

        $this->put(map: self::POSTAL_CODES, key: $country, value: $market->postal_code_pattern);

        foreach (self::BALANCES_OF_THEIR_OWN as $list) {
            $this->append(list: $list, code: $country);
        }

        $this->askEveryGatewayAbout(country: $country);
    }

    /**
     * A gateway that is listed in the register of what providers confirmed is listed for the new country too, with nothing confirmed: a report then names what
     * is still to be obtained, and no gateway is taken to serve a country because it serves another one.
     */
    private function askEveryGatewayAbout(string $country): void
    {
        foreach ((array) config(self::GATEWAYS) as $gateway => $cells) {
            if (!is_array($cells) || $cells === [] || isset($cells[$country])) {
                continue;
            }

            $this->put(map: self::GATEWAYS . '.' . $gateway, key: $country, value: [
                'confirmed' => false,
                'provider' => null,
                'confirmed_on' => null,
                'currencies' => [],
                'methods' => (array) (reset($cells)['methods'] ?? []),
            ]);
        }
    }

    private function layLanguages(Market $market): void
    {
        if (is_string($market->default_language) && $market->default_language !== '') {
            $this->put(map: self::DEFAULT_LANGUAGES, key: (string) $market->code, value: $market->default_language);
        }

        if (is_array($market->languages) && $market->languages !== []) {
            $this->put(map: self::LANGUAGES, key: (string) $market->code, value: array_values($market->languages));
        }
    }

    /** @return array<string, mixed> */
    private function saidOnlyWhereItIsSo(Market $market): array
    {
        return array_filter(['names' => $market->names ?: null, self::RETIRED => $market->isRetired() ?: null]);
    }

    private function put(string $map, string $key, mixed $value): void
    {
        $entries = (array) config($map);
        $this->note(['map' => $map, 'key' => $key, 'had' => array_key_exists($key, $entries), 'value' => $entries[$key] ?? null]);
        config([$map => [...$entries, $key => $value]]);
    }

    private function append(string $list, string $code): void
    {
        $codes = (array) config($list);

        if (!in_array($code, $codes, true)) {
            $this->note(['list' => $list, 'code' => $code]);
            config([$list => [...$codes, $code]]);
        }
    }

    /** @param array<string, mixed> $entry */
    private function note(array $entry): void
    {
        config([self::LAID => [...(array) config(self::LAID), $entry]]);
    }

    private function takeOutWhatWasLaid(): void
    {
        $laid = (array) config(self::LAID);

        if ($laid === []) {
            return;
        }

        foreach (array_reverse($laid) as $entry) {
            isset($entry['list']) ? $this->takeOutOfTheList(entry: $entry) : $this->putBack(entry: $entry);
        }

        config([self::LAID => []]);
    }

    /** @param array{list: string, code: string} $entry */
    private function takeOutOfTheList(array $entry): void
    {
        config([$entry['list'] => array_values(array_diff((array) config($entry['list']), [$entry['code']]))]);
    }

    /** @param array{map: string, key: string, had: bool, value: mixed} $entry */
    private function putBack(array $entry): void
    {
        $entries = (array) config($entry['map']);

        if ($entry['had']) {
            $entries[$entry['key']] = $entry['value'];
        } else {
            unset($entries[$entry['key']]);
        }

        config([$entry['map'] => $entries]);
    }
}
