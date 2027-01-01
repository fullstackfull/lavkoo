<?php

namespace App\Services\Fulfillment\Providers\Aramex;

use App\Services\Fulfillment\ConfiguredProvider;
use App\Services\Fulfillment\Contracts\ProviderIdentity;
use App\Services\Fulfillment\ProviderConnectionManager;
use App\Services\Fulfillment\Support\ProviderConfig;
use RuntimeException;

/**
 * One account of Aramex as this shop keeps it.
 *
 * The country the account was opened in, its entity and the service bought on it are written by themselves. None of them is read out of the currency, the
 * market or the destination of an order, and where one is missing it is named as missing and nothing is put in its place. The same goes for the words of
 * the contract whose values Aramex gives with an agreement and the published contract does not list: the service for cash, the number of the label, the
 * units, the meaning of each code of tracking.
 */
final readonly class AramexAccount
{
    public const CODE = 'aramex';
    public const LIVE = 'live';
    public const TEST = 'test';
    public const SECRETS = ['user_name', 'password', 'account_pin'];

    /** Aramex's own way: the number is asked for first and the shipment is made under it, so a lost answer can be looked for. */
    public const NUMBER_FIRST = 'number_first';
    /** The number comes with the answer. Lose that answer and nobody here can look it up, so a person has to. */
    public const NUMBER_WITH_THE_ANSWER = 'number_with_the_answer';

    /** What a shipment cannot be written without. */
    private const TERMS = ['product_group', 'product_type', 'payment_type', 'weight_unit'];

    public function __construct(public ProviderConfig $config)
    {
    }

    public static function identity(): ProviderIdentity
    {
        return ConfiguredProvider::fromConfig(self::CODE) ?? throw new RuntimeException("'aramex' is not declared in config/fulfillment.php.");
    }

    public static function ofCountry(string $country): self
    {
        $config = app(ProviderConnectionManager::class)->config(self::identity(), $country);

        // The account of another country, or of the whole platform, never stands in for one that was not opened.
        return new self($config->country === $country ? $config : new ProviderConfig(provider: self::identity(), enabled: false, baseUrl: '', settings: [], credentials: [], country: $country));
    }

    public function isOpen(AramexSwitch $switch): bool
    {
        return $this->config->enabled && filter_var(((array) $this->config->get('switches'))[$switch->value] ?? false, FILTER_VALIDATE_BOOLEAN);
    }

    public function environment(): string
    {
        return $this->config->string('environment') === self::LIVE ? self::LIVE : self::TEST;
    }

    /** Where the services of this account answer, or null: the contract names the live address alone, and the one for tests is given by Aramex. */
    public function address(): ?string
    {
        $live = (string) config('fulfillment.providers.' . self::CODE . '.environments.' . self::LIVE);
        if ($this->environment() === self::LIVE) {
            return $live;
        }
        $given = rtrim($this->config->baseUrl, '/');
        $parts = parse_url($given) ?: [];
        $host = strtolower((string) ($parts['host'] ?? ''));
        $isTheirs = collect(['aramex.net', 'aramex.com'])->contains(static fn (string $domain): bool => $host === $domain || str_ends_with($host, '.' . $domain));

        return $isTheirs && ($parts['scheme'] ?? '') === 'https' && !isset($parts['user']) && strcasecmp($given, $live) !== 0 ? $given : null;
    }

    public function entity(): string
    {
        return strtoupper($this->config->string('account_entity'));
    }

    /** The country Aramex opened the account in. It may be another than the one the shop stands in, or the one the parcel goes to. */
    public function country(): string
    {
        return strtoupper($this->config->string('account_country_code'));
    }

    public function term(string $name): ?string
    {
        return $this->config->string($name) ?: null;
    }

    public function numberWay(): string
    {
        return $this->config->string('number_way') === self::NUMBER_WITH_THE_ANSWER ? self::NUMBER_WITH_THE_ANSWER : self::NUMBER_FIRST;
    }

    /** Only a road that was written down by name is open, a domestic one too. `EG:*` opens nothing. */
    public function opensTheRoad(string $from, string $to): bool
    {
        return in_array("{$from}:{$to}", array_map(strtoupper(...), $this->config->list('roads')), true) && ($from === $to || $this->isOpen(AramexSwitch::International));
    }

    /**
     * Where parcels of this account are collected. A place where somebody else packs (`packed_by_another`) says whether a waybill of this account is
     * accepted there (`accepts_our_waybill`); until it does, none is made for it, because the one who packs makes their own.
     *
     * @return array<string, mixed>|null
     */
    public function place(string $code): ?array
    {
        $place = collect((array) $this->config->get('pickup_places'))->first(static fn (mixed $place): bool => is_array($place) && ($place['code'] ?? null) === $code);

        return $place !== null && filter_var($place['is_used'] ?? false, FILTER_VALIDATE_BOOLEAN) ? $place : null;
    }

    /** @return list<string> what has to be written before anything can be asked at all */
    public function missing(): array
    {
        $missing = array_values(array_filter(self::SECRETS, fn (string $secret): bool => !$this->config->hasSecret($secret)));
        foreach (['account_number', 'account_entity', 'account_country_code'] as $setting) {
            if ($this->config->string($setting) === '') {
                $missing[] = $setting;
            }
        }

        return $this->address() === null ? [...$missing, 'test_address'] : $missing;
    }

    /** @return list<string> what has to be written before a shipment can be made on this account */
    public function missingForAShipment(bool $withCash = false, bool $isMeasured = false): array
    {
        $terms = [...self::TERMS, ...($withCash ? ['cash_service_code'] : []), ...($isMeasured ? ['length_unit'] : [])];

        return [...$this->missing(), ...array_values(array_filter($terms, fn (string $term): bool => $this->term($term) === null))];
    }

    /** `ClientInfo` of the contract, in its order. */
    public function signature(): array
    {
        $version = $this->config->string('api_version');

        return [
            'UserName' => $this->config->secret('user_name'),
            'Password' => $this->config->secret('password'),
            ...($version === '' ? [] : ['Version' => $version]),
            'AccountNumber' => $this->config->string('account_number'),
            'AccountPin' => $this->config->secret('account_pin'),
            'AccountEntity' => $this->entity(),
            'AccountCountryCode' => $this->country(),
        ];
    }
}
