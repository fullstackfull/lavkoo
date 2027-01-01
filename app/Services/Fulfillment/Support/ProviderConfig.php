<?php

namespace App\Services\Fulfillment\Support;

use App\Services\Fulfillment\Contracts\ProviderIdentity;

/**
 * A provider's configuration as loaded for one operation: non-secret settings plus decrypted secrets.
 *
 * Secrets are reachable only through secret()/hasSecret(); they are excluded from var_dump/print_r
 * (`__debugInfo`) and from `toDisplayArray()`, the only shape the admin UI and logs may receive.
 */
final class ProviderConfig
{
    /** The setting of a further account that lists the countries of the shops it may sell in. */
    public const SELLS_IN = 'sells_in';

    /**
     * @param array<string, mixed> $settings
     * @param array<string, mixed> $credentials
     * @param int|null $accountId the row this configuration was read from, null while the carrier has no such account
     * @param string $country the country the account belongs to, '' for the platform-wide one
     * @param list<string> $countriesWithTheirOwnAccount every country this carrier has an account of its own for, whoever's configuration this is
     * @param bool $isFurther whether its country has another account that serves by default, so that this one is named by its id alone
     * @param bool $hasFurtherAccounts whether this carrier has any such account, whoever's configuration this is
     */
    public function __construct(
        public readonly ProviderIdentity $provider,
        public readonly bool $enabled,
        public readonly string $baseUrl,
        private readonly array $settings,
        private readonly array $credentials,
        public readonly ?int $accountId = null,
        public readonly string $country = '',
        public readonly array $countriesWithTheirOwnAccount = [],
        public readonly bool $isFurther = false,
        public readonly bool $hasFurtherAccounts = false,
    ) {
    }

    /** The account this configuration is of, to hand to whatever has to go on working under the same one. */
    public function account(): ProviderAccount
    {
        return match (true) {
            $this->accountId === null => ProviderAccount::ofCountry(provider: $this->provider, country: $this->country),
            $this->isFurther => ProviderAccount::further(provider: $this->provider, id: $this->accountId, country: $this->country),
            default => ProviderAccount::recorded(provider: $this->provider, id: $this->accountId, country: $this->country),
        };
    }

    /** What this account's rows in the carrier's lists are kept under ({@see RowsOfAnAccount}). */
    public function listKey(): string
    {
        return $this->account()->listKey();
    }

    /**
     * The shops a further account was allowed to sell in, as a person wrote them down. None is assumed, not even the country its goods lie in.
     *
     * @return list<string>
     */
    public function shopsItSellsIn(): array
    {
        return $this->isFurther ? $this->list(self::SELLS_IN) : [];
    }

    /** How a console line or a check names this account: the carrier's code alone for the platform-wide one, as it always was. */
    public function name(): string
    {
        return $this->provider->code() . ($this->country === '' ? '' : '[' . $this->listKey() . ']');
    }

    /**
     * Do the goods this account reports belong in the shop of this country? A country's own account serves that country alone; the platform-wide
     * one serves every country that has no account of its own, which is every country where there is only one account. A further account serves the
     * shops a person named for it, wherever its goods lie.
     */
    public function servesTheShopOf(string $country): bool
    {
        if ($this->isFurther) {
            return in_array($country, $this->shopsItSellsIn(), true);
        }

        return $this->country !== '' ? $country === $this->country : !in_array($country, $this->countriesWithTheirOwnAccount, true);
    }

    /** Is this the only account the carrier has, whose goods are every shop's? */
    public function servesEveryShop(): bool
    {
        return $this->country === '' && $this->countriesWithTheirOwnAccount === [];
    }

    /**
     * What a row written beside a call keeps of its account: the id of a country's own account, and nothing for the platform-wide one, which is
     * how an empty column has been read since before there was a second account.
     */
    public function idOfACountrysOwnAccount(): ?int
    {
        return $this->country === '' ? null : $this->accountId;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->settings[$key] ?? $default;
    }

    public function string(string $key, string $default = ''): string
    {
        $value = $this->settings[$key] ?? null;

        return is_scalar($value) ? trim((string) $value) : $default;
    }

    public function int(string $key, ?int $default = null): ?int
    {
        $value = $this->settings[$key] ?? null;

        return is_numeric($value) ? (int) $value : $default;
    }

    public function bool(string $key, bool $default = false): bool
    {
        $value = $this->settings[$key] ?? null;

        return $value === null ? $default : filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    /** @return list<string> */
    public function list(string $key): array
    {
        $value = $this->settings[$key] ?? [];

        return is_array($value) ? array_values(array_filter(array_map('strval', $value), static fn (string $item): bool => $item !== '')) : [];
    }

    public function secret(string $key): ?string
    {
        $value = $this->credentials[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    public function hasSecret(string $key): bool
    {
        return $this->secret($key) !== null;
    }

    /** @return array<string, mixed> */
    public function settings(): array
    {
        return $this->settings;
    }

    /** Safe for the UI and logs: settings only, plus which secrets are present (never their values). */
    public function toDisplayArray(): array
    {
        return [
            'provider' => $this->provider->code(),
            'enabled' => $this->enabled,
            'base_url' => $this->baseUrl,
            'settings' => $this->settings,
            'secrets_configured' => array_map(static fn ($value): bool => is_string($value) && $value !== '', $this->credentials),
        ];
    }

    public function __debugInfo(): array
    {
        return ['provider' => $this->provider->code(), 'enabled' => $this->enabled, 'credentials' => '[hidden]'];
    }
}
