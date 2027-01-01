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
    /** The setting of an account that says which country's shop it sells in. */
    public const SELLS_IN = 'storefront_country';

    /**
     * @param array<string, mixed> $settings
     * @param array<string, mixed> $credentials
     * @param int|null $accountId the row this configuration was read from, null while the carrier has no such account
     * @param string $country the country the account belongs to, '' for the platform-wide one
     * @param list<string> $countriesWithTheirOwnAccount every country this carrier has an account of its own for, whoever's configuration this is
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
    ) {
    }

    /** The same account and keys, as one of its services sees it: with that service's address, and what else is said of it. @param array<string, mixed> $settings */
    public function seenWith(array $settings, ?string $baseUrl = null): self
    {
        return new self(
            provider: $this->provider, enabled: $this->enabled, baseUrl: $baseUrl === null ? $this->baseUrl : rtrim($baseUrl, '/'), settings: array_replace($this->settings, $settings),
            credentials: $this->credentials, accountId: $this->accountId, country: $this->country, countriesWithTheirOwnAccount: $this->countriesWithTheirOwnAccount,
        );
    }

    /** The account this configuration is of, to hand to whatever has to go on working under the same one. */
    public function account(): ProviderAccount
    {
        return $this->accountId === null
            ? ProviderAccount::ofCountry(provider: $this->provider, country: $this->country)
            : ProviderAccount::recorded(provider: $this->provider, id: $this->accountId, country: $this->country);
    }

    /** What this account's rows in the carrier's lists are kept under ({@see RowsOfAnAccount}). */
    public function listKey(): string
    {
        return $this->account()->listKey();
    }

    public function isFurther(): bool
    {
        return $this->account()->isFurther();
    }

    /** The shop a further account was opened for, as a person wrote it down. None is assumed, not even that of the country its goods lie in. */
    public function shopItSellsIn(): ?string
    {
        $shop = $this->string(self::SELLS_IN);

        return $this->isFurther() && $shop !== '' ? $shop : null;
    }

    /** How a console line or a check names this account: the carrier's code alone for the platform-wide one, as it always was. */
    public function name(): string
    {
        return $this->provider->code() . ($this->country === '' ? '' : '[' . $this->listKey() . ']');
    }

    /**
     * Do the goods this account reports belong in the shop of this country? A country's own account serves that country alone; the platform-wide
     * one serves every country that has no account of its own, which is every country where there is only one account. A further account serves the
     * one shop it was opened for, wherever its goods lie.
     */
    public function servesTheShopOf(string $country): bool
    {
        if ($this->isFurther()) {
            return $country === $this->shopItSellsIn();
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
