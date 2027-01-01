<?php

namespace App\Services\Fulfillment;

use App\Services\Catalog\ProductCodeScope;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The storefront country whose catalogue a fulfilment provider's connection works against (GCC-14b slice 3, B-05).
 *
 * A warehouse holds the boxes of one country. Until this class, every provider's items were matched against the default storefront's products,
 * whichever country the connection actually served — so a Kuwaiti warehouse's SKU could be suggested as a Saudi product, and the same code in
 * both countries would have resolved to the wrong one.
 *
 * What a connection's country is, in order:
 *
 * 1. its own `storefront_country` setting, when that names a configured country;
 * 2. the country setting the provider already had (M5AZN's `country_code`, which it sends to its own API), when that names a configured one;
 * 3. the default storefront's, which is what every connection used before.
 *
 * A connection whose settings name a country the platform has **no storefront for** serves no catalogue of ours: nothing is suggested for it,
 * because every suggestion would be another country's product. That is `servesNoCatalogueOfOurs()`, and it reads the **same chain** as the list
 * above, `country_code` included — read only the first setting there and an Egyptian warehouse's SKU would go on being matched against the Saudi
 * catalogue, which is the thing this class exists to prevent.
 *
 * A carrier can hold an account per country (H1-11), and then none of that is a question for the account of ONE country: it serves that country,
 * whatever its settings name, because the country is what makes it a separate account. The list above is how the PLATFORM-WIDE account's country
 * is found, and `ofAccount()` is the one place that says so for both.
 *
 * Dormant with the country-scoped codes switch: with it off every answer is null and nothing is narrowed, exactly as before. `ofAccount()` is not
 * dormant: whose account a parcel is sent on, and what country it leaves from, does not depend on how product codes are scoped.
 */
final class ProviderStorefrontCountry
{
    private const TABLE = 'integration_settings';

    /** The setting a connection keeps its storefront country under, and the provider's own country setting to fall back on. */
    private const OWN_SETTING = 'storefront_country';

    private const FALLBACK_SETTINGS = ['country_code'];

    public function __construct(private readonly ProductCodeScope $codeScope)
    {
    }

    /**
     * The country an account is the account of, and its goods leave from: the one its row belongs to, else the one its settings name, else the
     * default storefront's.
     *
     * @param string $country the country of the account's row, '' for the platform-wide one
     * @param array<string, mixed> $settings what the account keeps
     */
    public static function ofAccount(string $country, array $settings): string
    {
        return $country !== '' ? $country : (self::configuredCountryOf($settings) ?? StorefrontResolver::fromConfig()->defaultCountry());
    }

    /**
     * The country to narrow a provider's product lookups to, or null while the scope does not apply.
     *
     * @param string $account the country whose own account is asked about, '' for the platform-wide one
     */
    public function of(?string $provider, string $account = ''): ?string
    {
        $default = $this->codeScope->countryOfProviderProducts();
        if ($default === null || $account !== '') {
            return $default === null ? null : $account;
        }

        return self::configuredCountryOf($this->settingsOf($provider)) ?? $default;
    }

    /**
     * Whether the connection says it serves a country the platform has no storefront for, so no product of ours can be its item.
     *
     * It asks the same settings in the same order as `of()`, so the two cannot disagree about what a connection serves. A connection that
     * names nothing serves the default storefront's country and is not cut off, and neither is a country's own account: it was opened for a
     * country this platform has a shop in.
     *
     * @param string $account the country whose own account is asked about, '' for the platform-wide one
     */
    public function servesNoCatalogueOfOurs(?string $provider, string $account = ''): bool
    {
        if ($account !== '' || $this->codeScope->countryOfProviderProducts() === null) {
            return false;
        }

        $settings = $this->settingsOf($provider);

        return self::namedCountries($settings) !== [] && self::configuredCountryOf($settings) === null;
    }

    /**
     * The accounts a provider has, each by the country it is the account of: '' for the platform-wide one, which every provider has whether or not
     * it was set up, then the countries with one of their own.
     *
     * @return non-empty-list<string>
     */
    public static function accountsOf(string $provider): array
    {
        $countries = self::rowsOf($provider)->filter(static fn (object $row): bool => ($row->account_key ?? '') === '')->map(static fn (object $row): string => (string) ($row->country ?? ''))->filter()->unique()->sort();

        return ['', ...$countries->values()->all()];
    }

    /**
     * The country the connection's own settings name, or null when they name none the platform has a storefront for.
     *
     * For what happened on the connection and belongs to no order: `of()` answers the default storefront for a connection that names nothing, which
     * narrows a product lookup safely and would be a guess about whose event it was. It does not wait for the country-scoped codes either: what a
     * connection serves is a fact about the connection.
     */
    public function namedBy(?string $provider): ?string
    {
        return self::configuredCountryOf($this->settingsOf($provider));
    }

    /** @param array<string, mixed> $settings */
    private static function configuredCountryOf(array $settings): ?string
    {
        // Every configured country, whoever is signed in: what an account serves does not depend on which countries an employee may see.
        $configured = StorefrontResolver::fromConfig()->configuredCountries();
        foreach (self::namedCountries($settings) as $named) {
            if (in_array($named, $configured, true)) {
                return $named;
            }
        }

        return null;
    }

    /** @return array<string, mixed> what the PLATFORM-WIDE account keeps, read once however many of its settings a question needs */
    private function settingsOf(?string $provider): array
    {
        $row = self::rowsOf($provider)->first(static fn (object $row): bool => ($row->country ?? '') === '');
        $settings = json_decode((string) ($row->settings ?? ''), true);

        return is_array($settings) ? $settings : [];
    }

    /**
     * One row per account. A table from before a carrier could have an account per country names none, and all it holds is platform-wide.
     *
     * @return Collection<int, object>
     */
    private static function rowsOf(?string $provider): Collection
    {
        return $provider === null || $provider === '' || !Schema::hasTable(self::TABLE)
            ? collect()
            : DB::table(self::TABLE)->where('provider', $provider)->orderBy('id')->get();
    }

    /**
     * The countries the connection's settings name, in the order they are read: its own storefront country first, then the provider's own
     * country setting. A setting that is absent or empty names nothing and is skipped, so the next one still decides.
     *
     * @param array<string, mixed> $settings
     * @return list<string>
     */
    private static function namedCountries(array $settings): array
    {
        $named = [];
        foreach ([self::OWN_SETTING, ...self::FALLBACK_SETTINGS] as $setting) {
            $country = isset($settings[$setting]) && is_scalar($settings[$setting]) ? strtoupper(trim((string) $settings[$setting])) : '';
            if ($country !== '') {
                $named[] = $country;
            }
        }

        return $named;
    }
}
