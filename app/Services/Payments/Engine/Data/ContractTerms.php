<?php

namespace App\Services\Payments\Engine\Data;

use Illuminate\Support\Arr;

/** What a contract with a gateway names. An empty list is a thing the contract does not speak of, and it narrows nothing. */
final readonly class ContractTerms
{
    /**
     * @param list<string> $markets shops it may sell in; one in another country than the contract's own has to be named here
     * @param list<string> $orderCountries
     * @param list<string> $displayCurrencies
     * @param list<string> $channels
     * @param list<string> $domains
     * @param list<string> $appIds
     * @param list<string> $products
     * @param list<string> $languages
     * @param list<string> $silentCurrencies the one currency an answer of the provider is taken to speak of where it names none
     */
    public function __construct(
        public array $markets = [],
        public array $orderCountries = [],
        public array $displayCurrencies = [],
        public array $channels = [],
        public array $domains = [],
        public array $appIds = [],
        public array $products = [],
        public array $languages = [],
        public array $silentCurrencies = [],
    ) {
    }

    /** @param array<string, mixed>|null $written under the names of the constructor or in snake case */
    public static function of(?array $written): self
    {
        $list = static function (string $name, callable $as) use ($written): array {
            $given = $written[$name] ?? $written[str($name)->snake()->value()] ?? [];
            $clean = array_values(array_unique(array_filter(array_map(static fn (mixed $one): string => $as(trim((string) $one)), Arr::wrap($given)))));
            sort($clean);

            return $clean;
        };

        return new self(
            markets: $list('markets', strtoupper(...)),
            orderCountries: $list('orderCountries', strtoupper(...)),
            displayCurrencies: $list('displayCurrencies', strtoupper(...)),
            channels: $list('channels', strtolower(...)),
            domains: $list('domains', self::host(...)),
            appIds: $list('appIds', strval(...)),
            products: $list('products', strval(...)),
            languages: $list('languages', strtolower(...)),
            silentCurrencies: $list('silentCurrencies', strtoupper(...)),
        );
    }

    /** @return array<string, list<string>> what it speaks of, as it is stored */
    public function toArray(): array
    {
        $kept = [];
        foreach (array_filter(get_object_vars($this)) as $name => $list) {
            $kept[str($name)->snake()->value()] = $list;
        }

        return $kept;
    }

    /** @param string $site the domain of a page or the id of an app */
    public function covers(string $site, bool $isAnApp): bool
    {
        return $isAnApp
            ? $this->appIds === [] || in_array($site, $this->appIds, true)
            : $this->domains === [] || in_array(self::host($site), $this->domains, true);
    }

    private static function host(string $written): string
    {
        $host = strtolower((string) (parse_url(str_contains($written, '//') ? $written : '//' . $written, PHP_URL_HOST) ?: $written));

        return str_starts_with($host, 'www.') ? substr($host, 4) : $host;
    }
}
