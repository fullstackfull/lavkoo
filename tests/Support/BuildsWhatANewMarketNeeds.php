<?php

namespace Tests\Support;

use App\Models\Product;
use App\Models\ShippingMethod;
use App\Models\ThemeVersion;
use App\Services\Markets\MarketConfirmations;
use App\Services\SalesChannels\Inventory\InventoryLocationMarket;
use App\Services\SalesChannels\Inventory\InventoryLocationService;
use App\Services\Storefront\LegalEntityRegistry;
use App\Services\Storefront\SellingCompanyWriter;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontContext;
use App\Services\Storefront\StorefrontCountry;
use App\Services\Storefront\StorefrontLegalReview;
use App\Services\Storefront\StorefrontPaymentMethods;
use App\Services\Storefront\StorefrontPreflight;
use App\Services\Storefront\StorefrontResolver;
use App\Services\Storefront\StorefrontShippingMethods;
use App\Services\Storefront\StorefrontTaxApproval;
use App\Services\Storefront\StorefrontTaxWriter;
use Closure;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * An empty platform with the register of markets on it, and each thing a new market needs before it sells, given one at a time and by the service that gives it
 * in production. Synthetic from end to end: the company, the tax and the confirmations are of a world that exists while the test runs.
 */
trait BuildsWhatANewMarketNeeds
{
    use BuildsStorefrontLegalDocuments;
    use BuildsTaxModuleWorld;
    use BuildsTheRegisterOfMarkets;
    use BuildsThemeWorld;
    use BuildsTranslations;

    private const TABLES_OF_A_NEW_MARKET = [
        'inventory_locations', 'shipping_methods', 'shipping_types', 'currencies', 'products', 'sellers', 'addon_settings', 'payment_gateway_accounts',
        'legal_entities', 'storefront_legal_documents', 'system_tax_setups', 'taxes', 'tax_additional_setups', 'order_taxes',
    ];

    protected function buildWhatANewMarketNeeds(): void
    {
        $this->beforeApplicationDestroyed(function (): void {
            $this->dropThemeWorld();
            array_map(Schema::dropIfExists(...), self::TABLES_OF_A_NEW_MARKET);
            StorefrontCatalog::flush();
        });
        array_map(Schema::dropIfExists(...), self::TABLES_OF_A_NEW_MARKET);
        $this->buildTheRegisterOfMarkets();
        $this->buildThemeWorld();
        $this->buildStorefrontLegalDocumentsTable();
        $this->createTaxModuleTables();
        TaxesTable::createOnceAndWiden();
        $this->buildTheShelvesTheMethodsAndTheProducts();
        $this->buildTranslationsTable();

        foreach (['2026_11_27_100000_create_legal_entities_table', '2026_11_28_100000_create_payment_gateway_accounts_table', '2027_03_12_100000_keep_the_account_of_a_replaced_merchant', '2027_03_21_100000_keep_what_a_provider_agreed_to_on_its_account'] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }

        DB::table('currencies')->insert(['name' => 'Riyal', 'symbol' => 'SR', 'code' => 'SAR', 'exchange_rate' => '3.75', 'status' => 1]);
        foreach (['currency_model' => 'multi_currency', 'system_default_currency' => '1', 'decimal_point_settings' => '3', 'cash_on_delivery' => '{"status":"1"}', 'digital_payment' => '{"status":"0"}', 'offline_payment' => '{"status":"0"}'] as $type => $value) {
            DB::table('business_settings')->updateOrInsert(['type' => $type], ['value' => $value]);
        }
        config([
            'gcc.storefronts.enabled' => true,
            'gcc.storefronts.currency.enabled' => true,
            'gcc.storefronts.legal_entities.enabled' => true,
            'gcc.storefronts.themes.enabled' => true,
        ]);
        $this->forgetWhatThePlatformRemembers();
    }

    protected function forgetWhatThePlatformRemembers(): void
    {
        Cache::flush();
        cacheRemoveByType(type: 'currencies');
        clearWebConfigCacheKeys();
        StorefrontCatalog::flush();
        app(LegalEntityRegistry::class)->flush();
        app(StorefrontShippingMethods::class)->forget();
        app(InventoryLocationMarket::class)->forget();
    }

    /** @return list<string> */
    protected function whatIsMissingIn(string $storefront): array
    {
        return app(StorefrontPreflight::class)->unmet(country: $storefront, currencyCode: StorefrontResolver::fromConfig()->currencyOf($storefront));
    }

    /**
     * @template TAnswer
     * @param callable(): TAnswer $callback what a shopper of this storefront would be answered, whether or not a shopper can reach it yet
     * @return TAnswer
     */
    protected function servedFrom(string $storefront, callable $callback): mixed
    {
        return (new StorefrontContext(
            country: StorefrontCountry::of($storefront),
            currency: StorefrontResolver::fromConfig()->currencyOf($storefront),
            storefrontsEnabled: true,
            storefront: $storefront,
        ))->serve(Closure::fromCallable($callback));
    }

    protected function giveItsCurrency(string $code): void
    {
        DB::table('currencies')->insert(['name' => $code, 'symbol' => $code, 'code' => $code, 'exchange_rate' => '1', 'status' => 1]);
        $this->forgetWhatThePlatformRemembers();
    }

    protected function giveItsCompany(string $country): void
    {
        app(SellingCompanyWriter::class)->write(country: $country, values: ['legal_name' => "Example {$country} Trading", 'invoice_series_key' => "INV-{$country}"], isActive: true, by: self::REGISTRAR);
    }

    protected function giveItsTax(string $country): void
    {
        app(StorefrontTaxWriter::class)->write(country: $country, type: StorefrontTaxWriter::ORDER_WISE, rates: [['name' => "VAT of {$country}", 'rate' => '14']], isIncluded: false, by: self::REGISTRAR);
        app(StorefrontTaxApproval::class)->approve(country: $country, decision: StorefrontTaxApproval::DECISION_SETUP, approvedBy: 'The tax adviser of the test world', reference: 'Opinion 1');
    }

    protected function giveItsLegalTexts(string $storefront): void
    {
        $this->publishRequiredLegalDocuments(country: $storefront, reviewed: false, activated: false);
    }

    protected function giveItsLegalReview(string $storefront): void
    {
        app(StorefrontLegalReview::class)->record(country: $storefront, reviewedBy: 'The counsel of the test world', reference: 'Opinion 2', reviewedOn: now()->subDay()->toDateString());
    }

    protected function giveItsCashOnDelivery(string $storefront): void
    {
        $this->confirm(kind: StorefrontPaymentMethods::CASH_ON_DELIVERY, storefront: $storefront);
    }

    protected function giveItsShipping(string $storefront): int
    {
        $method = ShippingMethod::query()->withoutGlobalScopes()->insertGetId(['creator_id' => 1, 'creator_type' => 'admin', 'title' => "Courier of {$storefront}", 'cost' => 50, 'status' => 1, 'storefront_country' => $storefront]);
        $this->confirm(kind: MarketConfirmations::SHIPPING, storefront: $storefront, shippingMethodId: $method);

        return $method;
    }

    protected function giveItsShelf(string $storefront): void
    {
        app(InventoryLocationService::class)->ensureOwnWarehouseFor($storefront);
    }

    protected function giveItsProduct(string $storefront): void
    {
        Product::query()->withoutGlobalScopes()->insert(['name' => "Product of {$storefront}", 'slug' => 'product-of-' . strtolower($storefront), 'added_by' => 'admin', 'product_type' => 'physical', 'status' => 1, 'storefront_country' => $storefront]);
    }

    protected function giveThePlatformATheme(): ThemeVersion
    {
        $version = $this->givePublishedVersion(theme: $this->giveTheme(name: 'The first theme', active: true), revision: 1, spacerHeight: 10);
        $this->forgetWhatTheThemeResolverLearnt();

        return $version;
    }

    protected function confirm(string $kind, string $storefront, ?int $shippingMethodId = null): void
    {
        app(MarketConfirmations::class)->record(
            kind: $kind, storefront: $storefront, confirmedBy: 'The courier of the test world', reference: 'Contract 3', confirmedOn: now()->subDay()->toDateString(),
            by: self::REGISTRAR, shippingMethodId: $shippingMethodId,
        );
    }

    private function buildTheShelvesTheMethodsAndTheProducts(): void
    {
        $this->createOnce('inventory_locations', static function (Blueprint $table): void {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('name', 160);
            $table->unsignedBigInteger('seller_id')->default(0);
            $table->string('type', 24);
            $table->string('provider', 32)->nullable();
            $table->unsignedBigInteger('sales_channel_account_id')->nullable();
            $table->string('marketplace_id', 32)->nullable();
            $table->string('source_of_truth', 16);
            $table->boolean('storefront_sellable')->default(false);
            $table->json('publishable_channels')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('storefront_country', 2)->nullable();
            $table->unsignedBigInteger('legal_entity_id')->nullable();
            $table->timestamps();
        });
        $this->createOnce('shipping_methods', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('creator_id')->nullable();
            $table->string('creator_type', 24)->nullable();
            $table->string('title')->nullable();
            $table->float('cost')->default(0);
            $table->string('duration')->nullable();
            $table->boolean('status')->default(true);
            $table->string('storefront_country', 2)->nullable();
            $table->timestamps();
        });
        $this->createOnce('currencies', static function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->string('symbol')->nullable();
            $table->string('code')->nullable();
            $table->string('exchange_rate')->default('1');
            $table->boolean('status')->default(true);
            $table->timestamps();
        });
        $this->createOnce('products', static function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->string('slug')->nullable();
            $table->string('added_by')->nullable();
            $table->string('product_type')->nullable();
            $table->unsignedBigInteger('brand_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->integer('status')->default(1);
            $table->boolean('request_status')->default(1);
            $table->string('storefront_country', 2)->nullable();
            $table->timestamps();
        });
        $this->createOnce('sellers', static function (Blueprint $table): void {
            $table->id();
            $table->string('status')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });
        $this->createOnce('addon_settings', static function (Blueprint $table): void {
            $table->string('id', 36)->primary();
            $table->string('key_name')->nullable();
            $table->text('live_values')->nullable();
            $table->text('test_values')->nullable();
            $table->string('settings_type')->nullable();
            $table->string('mode')->default('test');
            $table->integer('is_active')->default(0);
            $table->text('additional_data')->nullable();
            $table->timestamps();
        });
    }

    /** A world that sells already has some of these tables, with more columns than are asked for here. */
    private function createOnce(string $table, Closure $columns): void
    {
        if (!Schema::hasTable($table)) {
            Schema::create($table, $columns);
        }
    }
}
