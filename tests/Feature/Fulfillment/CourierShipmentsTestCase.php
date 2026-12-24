<?php

namespace Tests\Feature\Fulfillment;

use App\Enums\Fulfillment\MappingStatus;
use App\Enums\Fulfillment\ProviderCode;
use App\Models\ProviderCity;
use App\Models\ProviderFulfillment;
use App\Models\ProviderProductMapping;
use App\Services\Fulfillment\FieldMapStore;
use App\Services\Fulfillment\FulfillmentSchema;
use App\Services\Fulfillment\OrderItemOwnershipSnapshotter;
use App\Services\Fulfillment\ProviderCityCountry;
use App\Services\Fulfillment\ProviderConnectionManager;
use App\Services\Fulfillment\Providers\M5azn\M5aznFieldMaps;
use App\Services\Fulfillment\Providers\TorodPoint\TorodFieldMaps;
use App\Services\Fulfillment\Support\ArabicText;
use App\Services\Fulfillment\Support\ProviderAccount;
use App\Services\Fulfillment\Support\WhatACourierIsPaidIn;
use App\Services\Storefront\OrderStorefrontSnapshot;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\Fulfillment\AnswersAsBothCouriers;

/**
 * Base for the tests that follow a shipment through its WHOLE life with both couriers: placed, routed, sent, picked, asked about, labelled,
 * cancelled, delivered, and looked for when its creation was never answered.
 *
 * Everything is driven the way an installation drives it -- the scheduled commands, the webhook address and the panel's own routes -- with
 * the real adapters, the tables as the shipped migrations leave them, and only the two carriers' HTTP faked. There is no queue worker, so
 * the sweeps do the work themselves.
 *
 * It starts as every installation is: one account per carrier, the platform-wide one, which is the Saudi company's. openTheKuwaitiShop() lets
 * Kuwait sell, and openTheKuwaitiAccounts() gives it an account of its own with each carrier, where everything two accounts can have in
 * common is the same on purpose: the numbers of their items and of their cities. Only a reader that knows whose list it is reading tells
 * them apart.
 */
abstract class CourierShipmentsTestCase extends AdminPagesTestCase
{
    use AnswersAsBothCouriers;

    /** What the tables have gained since the two migrations the base class runs, oldest first. */
    private const LATER_MIGRATIONS = [
        '2026_11_25_100000_add_storefront_country_to_products.php',
        '2026_11_26_100000_add_storefront_snapshot_to_orders_table.php',
        '2026_12_14_100000_carry_three_decimals_on_provider_fulfillment_money.php',
        '2026_12_23_100000_add_country_to_provider_credentials_and_cities.php',
        '2027_01_02_100000_add_market_and_account_to_provider_fulfillment_items.php',
        ...self::ACCOUNT_MIGRATIONS,
    ];

    /** The two that let a shipment name the account it was sent under and keep the lists of two accounts apart. */
    private const ACCOUNT_MIGRATIONS = [
        '2027_02_22_100000_record_the_account_a_shipment_is_sent_under.php',
        '2027_02_22_100100_keep_each_accounts_lists_apart.php',
    ];

    /** The product each carrier ships here, and what that carrier calls it. */
    protected const PRODUCTS = [
        'm5azn' => ['product' => 11, 'external_id' => '1947201', 'external_sku' => 'VC1000'],
        'torod_point' => ['product' => 12, 'external_id' => '1421521', 'external_sku' => '13222'],
    ];

    /** The product each carrier ships from Kuwait. That account numbers its items from the same beginning, so the numbers are the Saudi ones. */
    protected const KUWAITI_PRODUCTS = ['m5azn' => 21, 'torod_point' => 22];

    protected const KUWAITI_COMPANY = '965';

    protected const KUWAITI_SECRETS = [
        'm5azn_email' => 'm5-seller-kw@secret.test',
        'm5azn_password' => 'm5-pass-KUWAIT-2',
        'torod_username' => 'wh-user-KUWAIT',
        'torod_password' => 'wh-pass-KUWAIT-7',
        'lastmile_email' => 'lm-user-kw@secret.test',
        'lastmile_password' => 'lm-pass-KUWAIT-7',
        'webhook_secret' => 'hook-secret-kuwait-5678',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-03-01 10:00:00');
        $this->runTheLaterMigrations();
        config(['queue.default' => 'sync']);

        $this->completeTheSaudiAccounts();
        $this->bothCouriersAnswer();
    }

    private function runTheLaterMigrations(): void
    {
        foreach (self::LATER_MIGRATIONS as $file) {
            (require database_path('migrations/' . $file))->up();
        }
        $this->askForTheColumnsAgain();
    }

    /** The code is there and its two migrations have not run yet, as on every installation between a release and its migration. */
    protected function beforeTheAccountMigrations(): void
    {
        foreach (array_reverse(self::ACCOUNT_MIGRATIONS) as $file) {
            (require database_path('migrations/' . $file))->down();
        }
        $this->askForTheColumnsAgain();
    }

    private function askForTheColumnsAgain(): void
    {
        FulfillmentSchema::flush();
        app(ProviderCityCountry::class)->forget();
        app()->forgetInstance(OrderStorefrontSnapshot::class);
        app()->forgetInstance(ProviderConnectionManager::class);
    }

    /** The two accounts every installation has, with everything a real send, a stock sync and a status poll wait for. */
    private function completeTheSaudiAccounts(): void
    {
        $this->enableProvider(ProviderCode::M5azn, [
            'product_sync_enabled' => true, 'inventory_sync_enabled' => true, 'platform_name' => 'Pharmacy KSA', 'status_map' => ['shipped' => 'in_transit'],
        ]);
        $this->enableProvider(ProviderCode::TorodPoint, [
            'webhooks_enabled' => true, 'product_sync_enabled' => true, 'inventory_sync_enabled' => true, 'cod_collection_method' => 'CASH',
            'stock_field_confirmed_at' => now()->toDateTimeString(), 'stock_field_confirmed_path' => 'quantity',
        ]);

        $this->verifyTheFieldMaps();
        $this->saveTheProofOfTheInvoiceNumber(company: '714', country: null);
        $this->cityOfTheCarrier(externalId: '41125', arabic: 'الرياض', english: 'Riyadh', region: '1335', country: '');
        $this->productsOfThisStore();
    }

    private function verifyTheFieldMaps(string $country = ProviderConnectionManager::PLATFORM_WIDE): void
    {
        $sellerProduct = ['id' => 1947201, 'name' => 'Vitamin C 1000mg', 'sku' => 'VC1000', 'quantity' => 40];
        $sellerOrder = ['id' => '9001', 'platform_order_id' => '1', 'status' => 'shipped'];
        $warehouseProduct = ['id' => 1421521, 'name' => 'Sun Block', 'sku' => '13222', 'quantity' => 25];
        $warehouseOrder = ['invoiceNumber' => '1-TP1', 'barcode' => 'O7140001', 'status' => 'CREATED'];

        foreach ([
            [ProviderCode::M5azn, M5aznFieldMaps::CATALOG, ['id' => 'id', 'name' => 'name', 'sku' => 'sku', 'stock' => 'quantity'], $sellerProduct],
            [ProviderCode::M5azn, M5aznFieldMaps::INVENTORY, ['id' => 'id', 'stock' => 'quantity'], $sellerProduct],
            [ProviderCode::M5azn, M5aznFieldMaps::ORDERS, ['reference' => 'id', 'external_order_id' => 'platform_order_id', 'status' => 'status'], $sellerOrder],
            [ProviderCode::TorodPoint, TorodFieldMaps::PRODUCTS, ['id' => 'id', 'name' => 'name', 'sku' => 'sku', 'stock' => 'quantity'], $warehouseProduct],
            [ProviderCode::TorodPoint, TorodFieldMaps::ORDERS, ['invoice_number' => 'invoiceNumber', 'reference' => 'barcode', 'status' => 'status'], $warehouseOrder],
        ] as [$provider, $capability, $paths, $record]) {
            $maps = app(FieldMapStore::class)->forAccount(ProviderAccount::ofCountry(provider: $provider, country: $country));
            $maps->save($provider, $capability, $paths, null);
            $this->assertSame([], $maps->verify($provider, $capability, [$record], array_keys($paths)), "the {$capability} map of {$provider->value} reads its sample");
        }
    }

    /** What a master administrator records once the warehouse was seen to give our invoice number back, for the account it was seen under. */
    protected function saveTheProofOfTheInvoiceNumber(string $company, ?string $country, ?string $baseUrl = null): void
    {
        $connections = app(ProviderConnectionManager::class);
        $connections->save(provider: ProviderCode::TorodPoint, enabled: null, baseUrl: null, settings: ['invoice_round_trip' => [
            'confirmed_at' => now()->toDateTimeString(), 'confirmed_by' => 1, 'confirmed_by_name' => 'Owner',
            'evidence' => 'The provider confirmed in writing that the invoice number comes back (test fixture).',
            'invoice_path' => 'invoiceNumber', 'company_id' => $company, 'base_url' => $baseUrl ?? $connections->config(ProviderCode::TorodPoint, $country)->baseUrl,
        ]], country: $country);
    }

    protected function cityOfTheCarrier(string $externalId, string $arabic, string $english, string $region, string $country): void
    {
        ProviderCity::create([
            'provider' => ProviderCode::TorodPoint->value, 'external_id' => $externalId, 'name_ar' => $arabic, 'name_en' => $english, 'region_external_id' => $region,
            'normalized_ar' => ArabicText::normalize($arabic), 'normalized_en' => ArabicText::normalize($english), ProviderCityCountry::COLUMN => $country,
        ]);
    }

    private function productsOfThisStore(): void
    {
        foreach (ProviderCode::cases() as $provider) {
            $this->mappedProduct(provider: $provider, productId: self::PRODUCTS[$provider->value]['product']);
        }
        $this->catalogueOf = [
            self::SECRETS['m5azn_email'] => [['id' => 1947201, 'name' => 'Vitamin C 1000mg', 'sku' => 'VC1000', 'quantity' => 40]],
            '714' => [['id' => 1421521, 'name' => 'Sun Block', 'sku' => '13222', 'quantity' => 25]],
        ];
    }

    /** Kuwait's own account with each carrier: its own keys, its own servers, its own company number, its own currency, its own lists. */
    protected function openTheKuwaitiAccounts(): void
    {
        $live = ['dispatch_enabled' => true, 'auto_dispatch' => true, 'dry_run' => false, 'product_sync_enabled' => true, 'inventory_sync_enabled' => true];
        $theirs = $live + ['storefront_country' => 'KW', WhatACourierIsPaidIn::SETTLEMENT_CURRENCIES => ['KWD']];
        $this->saveTheKuwaitiAccount(ProviderCode::M5azn, 'https://m5azn.ae', $theirs + [
            'platform_name' => 'Lavkoo Kuwait', 'status_map' => ['shipped' => 'in_transit'], 'country_code' => 'KW', 'country_name' => 'Kuwait',
        ], ['email' => self::KUWAITI_SECRETS['m5azn_email'], 'password' => self::KUWAITI_SECRETS['m5azn_password']]);
        $this->saveTheKuwaitiAccount(ProviderCode::TorodPoint, 'https://kuwait-wh.logestechs.com/api', $theirs + [
            'company_id' => self::KUWAITI_COMPANY, 'lastmile_base_url' => 'https://kuwait-lm.logestechs.com/api', 'webhooks_enabled' => true, 'cod_collection_method' => 'CASH',
            'stock_field_confirmed_at' => now()->toDateTimeString(), 'stock_field_confirmed_path' => 'quantity',
        ], [
            'fulfillment_username' => self::KUWAITI_SECRETS['torod_username'], 'fulfillment_password' => self::KUWAITI_SECRETS['torod_password'],
            'lastmile_email' => self::KUWAITI_SECRETS['lastmile_email'], 'lastmile_password' => self::KUWAITI_SECRETS['lastmile_password'],
            'webhook_secret' => self::KUWAITI_SECRETS['webhook_secret'],
        ]);

        $this->verifyTheFieldMaps('KW');
        $this->saveTheProofOfTheInvoiceNumber(company: self::KUWAITI_COMPANY, country: 'KW');
        $this->cityOfTheCarrier(externalId: '41125', arabic: 'السالمية', english: 'Salmiya', region: '77', country: 'KW');
        foreach (ProviderCode::cases() as $provider) {
            $this->mappedProduct(provider: $provider, productId: self::KUWAITI_PRODUCTS[$provider->value], product: ['storefront_country' => 'KW'], mapping: ['country' => 'KW']);
        }
        $this->catalogueOf[self::KUWAITI_SECRETS['m5azn_email']] = [['id' => 1947201, 'name' => 'Omega 3', 'sku' => 'VC1000', 'quantity' => 7]];
        $this->catalogueOf[self::KUWAITI_COMPANY] = [['id' => 1421521, 'name' => 'Lip Balm', 'sku' => '13222', 'quantity' => 9]];
    }

    /**
     * The Kuwaiti storefront, selling in dinars, on routes both carriers are declared to serve. The platform's rule for what a courier is paid
     * in is switched to the order's own market, as it has to be for a second currency.
     */
    protected function openTheKuwaitiShop(): void
    {
        config([
            'gcc.storefronts.enabled' => true,
            'gcc.storefronts.currency.enabled' => true,
            'gcc.storefronts.countries.KW.active' => true,
            'fulfillment.settlement_currency' => WhatACourierIsPaidIn::THE_ORDERS_MARKET,
        ]);
        foreach (ProviderCode::cases() as $provider) {
            config([
                "fulfillment.providers.{$provider->value}.routes" => ['SA:SA', 'KW:KW'],
                "fulfillment.providers.{$provider->value}.cash_on_delivery_routes" => ['SA:SA', 'KW:KW'],
            ]);
        }
        DB::table('currencies')->insert(['id' => 3, 'name' => 'Kuwaiti Dinar', 'code' => 'KWD', 'symbol' => 'KWD', 'exchange_rate' => 1, 'status' => 1]);
        cache()->flush();
        $this->askForTheColumnsAgain();
    }

    /**
     * @param array<string, mixed> $settings
     * @param array<string, string> $secrets
     */
    private function saveTheKuwaitiAccount(ProviderCode $provider, string $baseUrl, array $settings, array $secrets): void
    {
        app(ProviderConnectionManager::class)->save(provider: $provider, enabled: true, baseUrl: $baseUrl, settings: $settings, secrets: $secrets, country: 'KW');
    }

    /** A product of ours that this carrier ships, matched by a person to what the carrier calls it. */
    protected function mappedProduct(ProviderCode $provider, int $productId, array $product = [], array $mapping = []): ProviderProductMapping
    {
        $this->makeProduct($productId, $provider, $product);

        return ProviderProductMapping::create($mapping + [
            'provider' => $provider->value, 'product_id' => $productId, 'variant_key' => '', 'external_id' => self::PRODUCTS[$provider->value]['external_id'],
            'external_variant_id' => '', 'external_sku' => self::PRODUCTS[$provider->value]['external_sku'], 'status' => MappingStatus::Approved,
            'stock_source' => 'provider_sync',
        ]);
    }

    /** One order of two of that carrier's product, with its ownership frozen, waiting for the sweep that routes and sends it. */
    protected function placedOrder(ProviderCode $provider, int $orderId, bool $cash = false, array $order = [], ?int $productId = null, float $lineTotal = 60): int
    {
        $productId ??= self::PRODUCTS[$provider->value]['product'];
        $this->makeOrder($orderId, $order + ['order_amount' => $lineTotal] + ($cash ? ['payment_status' => 'unpaid', 'payment_method' => 'cash_on_delivery'] : []));
        $this->addLine($orderId, $productId, 2, $lineTotal, $provider);

        $mapping = ProviderProductMapping::where('provider', $provider->value)->where('product_id', $productId)->firstOrFail();
        DB::table('provider_fulfillment_items')->where('order_id', $orderId)->update([
            'mapping_id' => $mapping->id, 'external_product_id' => $mapping->external_id, 'external_sku' => $mapping->external_sku,
        ]);

        return $orderId;
    }

    /**
     * One order of a storefront, as its checkout leaves it: the order in that shop's own money, and its line frozen by the real snapshot, which
     * is what chooses the account. The parcel goes to the same country unless another address is given.
     */
    protected function orderOf(string $market, ProviderCode $provider, int $orderId, bool $cash = false, float $total = 60, array $order = [], ?int $productId = null): int
    {
        $itsOwnMoney = $market === 'KW' ? ['currency_code' => 'KWD', 'currency_rate' => 1] : [];
        $this->makeOrder($orderId, $order + $itsOwnMoney + ['storefront_country' => $market, 'order_amount' => $total]
            + ($market === 'KW' ? ['shipping_address_data' => json_encode(self::anAddressInKuwait())] : [])
            + ($cash ? ['payment_status' => 'unpaid', 'payment_method' => 'cash_on_delivery'] : []));
        $this->aLineOf($market, $provider, $orderId, $total, $productId);

        return $orderId;
    }

    /** One line of a storefront's order, of two of that carrier's product unless another is given. */
    protected function aLineOf(string $market, ProviderCode $provider, int $orderId, float $total, ?int $productId = null): void
    {
        $productId ??= $market === 'KW' ? self::KUWAITI_PRODUCTS[$provider->value] : self::PRODUCTS[$provider->value]['product'];

        app(OrderItemOwnershipSnapshotter::class)->capture(
            orderId: $orderId,
            orderDetailId: $this->addLine($orderId, $productId, 2, $total),
            product: (array) DB::table('products')->find($productId),
            variant: null,
            quantity: 2,
            unitPrice: $total / 2,
            netAmount: $total,
            lineTax: 0,
            taxModel: 'include',
        );
    }

    /** @return array<string, string> */
    protected static function anAddressInKuwait(): array
    {
        return ['contact_person_name' => 'Noura Alsabah', 'phone' => '+96550123456', 'address' => 'Block 4, Street 12', 'city' => 'السالمية', 'country' => 'KW', 'email' => 'noura@example.test'];
    }

    // ---- the steps of a shipment's life, each through the door an installation uses ---------------------------------------------------

    protected function sweep(): void
    {
        $this->artisan('fulfillment:recover')->assertSuccessful();
    }

    /** The next run that finds what was left for it: a stored webhook, a creation nobody answered. */
    protected function theNextSweep(): void
    {
        $this->travel(3)->minutes();
        $this->sweep();
    }

    protected function poll(): void
    {
        $this->artisan('fulfillment:poll')->assertSuccessful();
    }

    protected function shipmentOf(int $orderId, ProviderCode $provider): ProviderFulfillment
    {
        return $this->fulfillmentFor($orderId, $provider) ?? $this->fail("order {$orderId} was never routed to {$provider->value}");
    }

    /** The warehouse says the parcel is packed, which is how we learn the barcode of its package. */
    protected function theWarehousePacked(ProviderFulfillment $shipment, string $secret): TestResponse
    {
        $record = $this->warehouseRecordOf($shipment->reference);

        return $this->postJson("/api/fulfillment-webhooks/torod-point/{$secret}/fulfillment", ['status' => 'PACKED', 'barcode' => $record['barcode'], 'packageBarcode' => $record['package']]);
    }

    /** The last-mile API says the parcel reached this status, in the words of its documented webhook. */
    protected function theCarrierReports(string $status, ProviderFulfillment $shipment, string $secret, array $body = []): TestResponse
    {
        $record = $this->warehouseRecordOf($shipment->reference);
        $this->theParcelIsNow($shipment->reference, $status);

        return $this->postJson("/api/fulfillment-webhooks/torod-point/{$secret}/lastmile", $body + [
            'packageId' => 368200054, 'newStatus' => $status, 'barcode' => $record['package'], 'cod' => $record['cod'],
            'invoiceNumber' => $record['barcode'], 'time' => now()->getTimestampMs(),
        ]);
    }

    protected function printTheLabel(ProviderFulfillment $shipment): TestResponse
    {
        return $this->post(route('admin.fulfillment-providers.fulfillments.label', ['id' => $shipment->id]));
    }

    protected function press(string $action, ProviderFulfillment $shipment, array $form = []): TestResponse
    {
        return $this->post(route('admin.fulfillment-providers.fulfillments.action', ['id' => $shipment->id, 'action' => $action]), $form);
    }

    /**
     * What one step sent to the carriers, and how often it asked the database.
     *
     * @return array{requests: list<array{method: string, url: string, headers: array<string, string>, body: string}>, queries: int}
     */
    protected function during(callable $step): array
    {
        $sentBefore = count($this->wire);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $step();
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        return ['requests' => array_slice($this->wire, $sentBefore), 'queries' => $queries];
    }
}
