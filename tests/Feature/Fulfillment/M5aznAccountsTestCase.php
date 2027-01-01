<?php

namespace Tests\Feature\Fulfillment;

use App\Enums\Fulfillment\ProviderCode;
use App\Services\Fulfillment\FulfillmentSchema;
use App\Services\Fulfillment\ProviderConnectionManager;
use App\Services\Fulfillment\Providers\M5azn\M5aznAdapter;
use App\Services\Fulfillment\Support\ProviderAccount;
use App\Services\Fulfillment\Support\ProviderConfig;

/** M5AZN with the tables as the shipped migrations leave them, so that it can have more accounts than one. Simulator only. */
abstract class M5aznAccountsTestCase extends M5aznTestCase
{
    /** What the tables have gained since the two migrations the base class runs, oldest first. */
    private const LATER_MIGRATIONS = [
        '2026_11_25_100000_add_storefront_country_to_products.php',
        '2026_11_26_100000_add_storefront_snapshot_to_orders_table.php',
        '2026_12_14_100000_carry_three_decimals_on_provider_fulfillment_money.php',
        '2026_12_23_100000_add_country_to_provider_credentials_and_cities.php',
        '2027_01_02_100000_add_market_and_account_to_provider_fulfillment_items.php',
        '2027_02_22_100000_record_the_account_a_shipment_is_sent_under.php',
        '2027_02_22_100100_keep_each_accounts_lists_apart.php',
        '2027_09_11_100000_let_a_carrier_have_several_accounts_in_a_country.php',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (self::LATER_MIGRATIONS as $file) {
            (require database_path('migrations/' . $file))->up();
        }
        FulfillmentSchema::flush();
        app()->forgetInstance(ProviderConnectionManager::class);
    }

    protected function open(string $country, ?string $address = null): void
    {
        app(ProviderConnectionManager::class)->save(
            provider: ProviderCode::M5azn,
            enabled: true,
            baseUrl: $address,
            settings: [],
            secrets: ['email' => "seller-{$country}@example.test", 'password' => "pw-{$country}"],
            country: $country,
        );
    }

    /** A further account of a branch, as a person would set it up: its own sign-in, its own money and the shops it may sell in. */
    protected function openFurther(string $country, string $key, string $currency, array $sellsIn, array $settings = []): ProviderAccount
    {
        $connections = app(ProviderConnectionManager::class);
        $account = $connections->openFurther(provider: ProviderCode::M5azn, country: $country, key: $key, catalogueCurrency: $currency, settlementCurrencies: [$currency]);
        $connections->forAccount($account)->save(
            provider: ProviderCode::M5azn,
            enabled: true,
            baseUrl: null,
            settings: $settings + [ProviderConfig::SELLS_IN => $sellsIn],
            secrets: ['email' => "seller-{$key}@example.test", 'password' => "pw-{$key}"],
        );

        return $account;
    }

    protected function adapterOf(string $country): M5aznAdapter
    {
        return $this->adapter()->forAccount($this->configOf($country)->account());
    }

    protected function configOf(string $country): ProviderConfig
    {
        $account = ProviderAccount::ofCountry(provider: ProviderCode::M5azn, country: $country);

        return app(ProviderConnectionManager::class)->forAccount($account)->config(ProviderCode::M5azn);
    }
}
