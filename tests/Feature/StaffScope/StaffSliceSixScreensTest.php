<?php

namespace Tests\Feature\StaffScope;

use App\Enums\Fulfillment\ProviderCode;
use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Http\Middleware\ScopeIntegrationsToStaffCountries;
use App\Models\Admin;
use App\Http\Controllers\Admin\Fulfillment\ProviderFulfillmentController;
use App\Http\Controllers\Admin\OperationalCosts\ReportController;
use App\Models\ChannelListingDraft;
use App\Services\Fulfillment\ProviderConnectionManager;
use App\Services\OperationalCosts\Sales\SaleDocument;
use App\Services\SalesChannels\ChannelAccountService;
use App\Services\Staff\StaffCostRoutes;
use App\Services\Staff\StaffCountryScope;
use App\Services\Staff\StaffIntegrationRoutes;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use ReflectionClass;
use ReflectionMethod;
use Tests\Feature\SalesChannels\AdminPagesTestCase;
use Tests\Support\BuildsStaffScopeWorld;

/**
 * Slice 6 of the staff country scopes through the real route table (GCC-14c; G-08, G-09): the sales channels, the fulfilment providers, the
 * payment-gateway monitor and the operational costs.
 *
 * It is built on the sales-channel page harness rather than on the staff-scope one, because these screens need their real tables (built from
 * the real migrations) and their real views; what it overrides is the middleware list, so the sign-in check and the module permission of each
 * route stay ON and the scope middleware the controllers register runs where it really runs -- after `SubstituteBindings`, which is the whole
 * difficulty of this slice: `$request->route('account')` hands back a MODEL and not digits.
 *
 * **Every refusal is asserted twice**: once for the restricted employee, who must be answered like for something that does not exist, and once
 * for an employee of the same role with no country, who must still be served. A 404 on its own cannot tell a guard from a URL that was never
 * there.
 *
 * The world. Products: 1 is Saudi, 2 is Kuwaiti. Accounts: 71 sells in Saudi Arabia, 72 in Kuwait, 73 names two countries' marketplaces and so
 * sells in NO market. Channel listings: 81 is the Kuwaiti account's and unlinked (`product_id` null, which is the state the mapping screen
 * exists for), 82 is the Saudi account's, 83 is the no-market account's. Drafts: 84 of the Saudi product, 85 of the Kuwaiti one. Channel orders:
 * 86 of the Kuwaiti account, 87 of the Saudi one. Warehouses: 88 is Kuwaiti, 89 Saudi, 90 unmarked (so the default storefront's, which is Saudi
 * Arabia). Routing rules: 91 names the Kuwaiti product, 92 names Saudi Arabia, 93 names neither and decides for every market. Cost layers: 94
 * of the Saudi product, 95 of the Kuwaiti one. Orders 101 (Saudi product) and 102 (Kuwaiti); provider shipments 96 of order 102 and 97 of order
 * 101. Employees: 41 holds the three modules of this slice and is restricted to Kuwait, 42 holds the same role and is restricted to nothing.
 */
class StaffSliceSixScreensTest extends AdminPagesTestCase
{
    use BuildsStaffScopeWorld;

    private const KUWAIT_HAND = 41;

    private const UNRESTRICTED_HAND = 42;

    private const SAUDI_HAND = 43;

    /** The scope middleware is what this file is about, so the two guards in front of it stay on. */
    protected function middlewareToDisable(): array
    {
        return [
            ActivationCheckMiddleware::class, Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();

        (require database_path('migrations/2026_11_25_100000_add_storefront_country_to_products.php'))->up();
        // The payment monitor's own table, so that the unrestricted twin of its refusal reaches the controller instead of a missing table.
        (require database_path('migrations/2026_11_08_100001_create_myfatoorah_payment_attempts_table.php'))->up();
        $this->runStaffScopeMigration();

        $this->insertStaffProduct(id: 1, country: 'SA');
        $this->insertStaffProduct(id: 2, country: 'KW');

        $this->buildChannelAccounts();
        $this->buildChannelRows();
        $this->buildWarehousesAndCosts();
        $this->buildOrdersAndProviderShipments();

        DB::table('admin_roles')->insert(['id' => 40, 'name' => 'Channels, costs and integrations', 'module_access' => json_encode(['sales_channels', 'operational_costs', '3rd_party_setup']), 'status' => 1]);
        DB::table('admins')->insert([
            ['id' => self::KUWAIT_HAND, 'name' => 'Kuwait hand', 'email' => 'fortyone@example.test', 'admin_role_id' => 40],
            ['id' => self::UNRESTRICTED_HAND, 'name' => 'Every market', 'email' => 'fortytwo@example.test', 'admin_role_id' => 40],
            ['id' => self::SAUDI_HAND, 'name' => 'Saudi hand', 'email' => 'fortythree@example.test', 'admin_role_id' => 40],
        ]);
    }

    private function buildChannelAccounts(): void
    {
        $saudi = $this->trendyolAccount(sellerId: 'SA-SELLER');
        $kuwait = app(ChannelAccountService::class)->create(
            ['channel' => 'trendyol', 'name' => 'Trendyol Kuwait', 'external_account_id' => 'KW-SELLER', 'currency' => 'KWD', 'settings' => ['storefront_code' => 'KW', 'integration_name' => 'PharmacyHub', 'carrier_codes' => []]],
            ['api_key' => 'key-kw-123', 'api_secret' => 'secret-kw-789'],
            adminId: 1,
        );
        // Two countries' marketplaces: `ChannelAccountCountry` answers none, so the account belongs to no market and to no restricted employee.
        $both = app(ChannelAccountService::class)->create(
            ['channel' => 'amazon', 'name' => 'Amazon Gulf', 'external_account_id' => 'A2SELLER', 'currency' => 'SAR', 'settings' => ['region' => 'eu', 'marketplace_ids' => ['A17E79C6D8DWNP', 'A2VIGQ35RCS4UG']]],
            ['lwa_client_id' => 'amzn1.application-oa2-client.test', 'lwa_client_secret' => 'client-secret-xyz', 'refresh_token' => 'Atzr|refresh-token-abc'],
            adminId: 1,
        );

        DB::table('sales_channel_accounts')->where('id', $saudi->id)->update(['id' => 71]);
        DB::table('sales_channel_accounts')->where('id', $kuwait->id)->update(['id' => 72]);
        DB::table('sales_channel_accounts')->where('id', $both->id)->update(['id' => 73]);
    }

    private function buildChannelRows(): void
    {
        DB::table('sales_channel_product_mappings')->insert([
            ['id' => 81, 'account_id' => 72, 'product_id' => null, 'listing_key' => 'kw-listing', 'status' => 'unmapped'],
            ['id' => 82, 'account_id' => 71, 'product_id' => 1, 'listing_key' => 'sa-listing', 'status' => 'mapped'],
            ['id' => 83, 'account_id' => 73, 'product_id' => null, 'listing_key' => 'gulf-listing', 'status' => 'unmapped'],
        ]);

        DB::table('channel_listing_drafts')->insert([
            ['id' => 84, 'account_id' => 71, 'sales_channel' => 'trendyol', 'product_id' => 1, 'variant_key' => '', 'state' => 'draft', 'payload' => '{}'],
            ['id' => 85, 'account_id' => 72, 'sales_channel' => 'trendyol', 'product_id' => 2, 'variant_key' => '', 'state' => 'draft', 'payload' => '{}'],
        ]);

        DB::table('external_order_mappings')->insert([
            ['id' => 86, 'account_id' => 72, 'sales_channel' => 'trendyol', 'external_order_id' => 'KW-1', 'status' => 'new'],
            ['id' => 87, 'account_id' => 71, 'sales_channel' => 'trendyol', 'external_order_id' => 'SA-1', 'status' => 'new'],
        ]);

        DB::table('external_order_lines')->insert([
            ['id' => 51, 'mapping_id' => 86, 'external_line_id' => 'KW-1-1', 'quantity' => 1, 'quantity_returned' => 1, 'product_id' => 2, 'status' => 'open'],
            ['id' => 52, 'mapping_id' => 87, 'external_line_id' => 'SA-1-1', 'quantity' => 1, 'quantity_returned' => 1, 'product_id' => 1, 'status' => 'open'],
        ]);

        DB::table('fulfillment_routing_rules')->insert([
            ['id' => 91, 'name' => 'Kuwaiti product', 'product_id' => 2, 'country' => null, 'action' => 'monitor_only', 'priority' => 100, 'is_active' => 1],
            ['id' => 92, 'name' => 'Saudi destination', 'product_id' => null, 'country' => 'SA', 'action' => 'monitor_only', 'priority' => 100, 'is_active' => 1],
            ['id' => 93, 'name' => 'Every market', 'product_id' => null, 'country' => null, 'action' => 'monitor_only', 'priority' => 100, 'is_active' => 1],
        ]);
    }

    private function buildWarehousesAndCosts(): void
    {
        DB::table('inventory_locations')->insert([
            ['id' => 88, 'code' => 'KW-1', 'name' => 'Kuwait shelf', 'type' => 'own_warehouse', 'source_of_truth' => 'manual', 'seller_id' => 0, 'is_active' => 1, 'storefront_sellable' => 1, 'storefront_country' => 'KW'],
            ['id' => 89, 'code' => 'SA-1', 'name' => 'Saudi shelf', 'type' => 'own_warehouse', 'source_of_truth' => 'manual', 'seller_id' => 0, 'is_active' => 1, 'storefront_sellable' => 1, 'storefront_country' => 'SA'],
            ['id' => 90, 'code' => 'OLD-1', 'name' => 'Unmarked shelf', 'type' => 'own_warehouse', 'source_of_truth' => 'manual', 'seller_id' => 0, 'is_active' => 1, 'storefront_sellable' => 1, 'storefront_country' => null],
        ]);

        DB::table('inventory_cost_layers')->insert([
            ['id' => 94, 'product_id' => 1, 'inventory_location_id' => 89, 'source_type' => 'opening_balance', 'dedupe_key' => 'layer-94', 'quantity_received' => 1, 'quantity_remaining' => 1, 'unit_cost' => 10, 'currency' => 'SAR', 'received_at' => now()],
            ['id' => 95, 'product_id' => 2, 'inventory_location_id' => 88, 'source_type' => 'opening_balance', 'dedupe_key' => 'layer-95', 'quantity_received' => 1, 'quantity_remaining' => 1, 'unit_cost' => 20, 'currency' => 'SAR', 'received_at' => now()],
        ]);
    }

    private function buildOrdersAndProviderShipments(): void
    {
        DB::table('orders')->insert([
            ['id' => 101, 'seller_is' => 'admin', 'seller_id' => 1, 'order_status' => 'delivered'],
            ['id' => 102, 'seller_is' => 'admin', 'seller_id' => 1, 'order_status' => 'delivered'],
        ]);
        DB::table('order_details')->insert([
            ['order_id' => 101, 'product_id' => 1],
            ['order_id' => 102, 'product_id' => 2],
        ]);

        DB::table('provider_fulfillments')->insert([
            ['id' => 96, 'order_id' => 102, 'provider' => 'torod_point', 'generation' => 1, 'reference' => '102-TP1', 'idempotency_key' => '102-TP1', 'status' => 'pending'],
            ['id' => 97, 'order_id' => 101, 'provider' => 'torod_point', 'generation' => 1, 'reference' => '101-TP1', 'idempotency_key' => '101-TP1', 'status' => 'pending'],
        ]);
    }

    private function asKuwaitHand(): static
    {
        return $this->asHandOf(adminId: self::KUWAIT_HAND, countries: ['KW']);
    }

    private function asSaudiHand(): static
    {
        return $this->asHandOf(adminId: self::SAUDI_HAND, countries: ['SA']);
    }

    /** The same switch and the same role, no country: the employee every refusal is measured against. */
    private function asUnrestrictedHand(): static
    {
        $this->switchStaffScopesOn();

        return $this->signInAsStaff(adminId: self::UNRESTRICTED_HAND);
    }

    /** @param list<string> $countries */
    private function asHandOf(int $adminId, array $countries): static
    {
        $this->switchStaffScopesOn();
        $held = DB::table('admin_country_scopes')->where('admin_id', $adminId)->pluck('country')->all();
        $this->giveCountries(adminId: $adminId, countries: array_values(array_diff($countries, $held)));

        return $this->signInAsStaff(adminId: $adminId);
    }

    // ---- the channel listings: the ACCOUNT carries the market, not the product -----------------------------------------------------------

    public function test_a_channel_listing_of_an_account_of_another_market_cannot_be_ignored(): void
    {
        $this->asKuwaitHand()->post(route('admin.sales-channels.products.ignore', 82))->assertNotFound();
        $this->assertSame('mapped', DB::table('sales_channel_product_mappings')->where('id', 82)->value('status'));

        $this->asUnrestrictedHand()->post(route('admin.sales-channels.products.ignore', 82))->assertRedirect();
        $this->assertSame('ignored', DB::table('sales_channel_product_mappings')->where('id', 82)->value('status'));
    }

    public function test_a_channel_listing_of_an_account_that_names_no_market_is_refused(): void
    {
        $this->asKuwaitHand()->post(route('admin.sales-channels.products.ignore', 83))->assertNotFound();
        $this->asSaudiHand()->post(route('admin.sales-channels.products.ignore', 83))->assertNotFound();
        $this->assertSame('unmapped', DB::table('sales_channel_product_mappings')->where('id', 83)->value('status'));

        $this->asUnrestrictedHand()->post(route('admin.sales-channels.products.ignore', 83))->assertRedirect();
        $this->assertSame('ignored', DB::table('sales_channel_product_mappings')->where('id', 83)->value('status'));
    }

    public function test_an_unlinked_listing_of_the_employees_own_account_is_still_theirs_to_work_with(): void
    {
        $this->asKuwaitHand()->post(route('admin.sales-channels.products.ignore', 81))->assertRedirect();

        $this->assertSame('ignored', DB::table('sales_channel_product_mappings')->where('id', 81)->value('status'));
    }

    public function test_linking_a_listing_to_a_product_of_another_market_is_refused_and_writes_nothing(): void
    {
        $this->asKuwaitHand()->post(route('admin.sales-channels.products.link', 81), ['product_id' => 1])->assertNotFound();

        $this->assertNull(DB::table('sales_channel_product_mappings')->where('id', 81)->value('product_id'));

        $this->asKuwaitHand()->post(route('admin.sales-channels.products.link', 81), ['product_id' => 2])->assertRedirect();

        $this->assertSame(2, (int) DB::table('sales_channel_product_mappings')->where('id', 81)->value('product_id'));
    }

    public function test_the_channel_listings_list_holds_only_the_accounts_of_the_employees_markets(): void
    {
        $listings = $this->asKuwaitHand()->get(route('admin.sales-channels.products.index'))->assertOk()->viewData('listings');

        $this->assertSame([81], $listings->pluck('id')->all());

        $everyMarket = $this->asUnrestrictedHand()->get(route('admin.sales-channels.products.index'))->assertOk()->viewData('listings');

        $this->assertSame([83, 82, 81], $everyMarket->pluck('id')->all());
    }

    // ---- the channel orders: the account again, because `order_id` is null until we fulfil one -------------------------------------------

    public function test_a_channel_order_of_another_markets_account_cannot_be_opened_or_routed(): void
    {
        $this->asKuwaitHand()->get(route('admin.sales-channels.orders.show', 87))->assertNotFound();
        $this->asKuwaitHand()->post(route('admin.sales-channels.orders.route', 87))->assertNotFound();

        $this->asUnrestrictedHand()->get(route('admin.sales-channels.orders.show', 87))->assertOk();
    }

    public function test_the_channel_orders_list_holds_only_the_employees_accounts(): void
    {
        $orders = $this->asKuwaitHand()->get(route('admin.sales-channels.orders.index'))->assertOk()->viewData('orders');

        $this->assertSame([86], $orders->pluck('id')->all());
    }

    // ---- our product going out: the draft follows the product --------------------------------------------------------------------------

    public function test_a_listing_draft_of_another_markets_product_cannot_be_withdrawn(): void
    {
        $this->asKuwaitHand()->post(route('admin.sales-channels.listings.withdraw', 84))->assertNotFound();
        $this->assertSame('draft', DB::table('channel_listing_drafts')->where('id', 84)->value('state'));

        $this->asUnrestrictedHand()->post(route('admin.sales-channels.listings.withdraw', 84))->assertRedirect();
        $this->assertNotSame('draft', DB::table('channel_listing_drafts')->where('id', 84)->value('state'));
    }

    public function test_the_channel_screen_of_a_product_of_another_market_cannot_be_opened(): void
    {
        $this->asKuwaitHand()->get(route('admin.sales-channels.listings.show', 1))->assertNotFound();
        $this->asUnrestrictedHand()->get(route('admin.sales-channels.listings.show', 1))->assertOk();
    }

    /**
     * The drafts a listing screen lists are the drafts of ONE product, and the rule has already judged that product -- so the row scope on
     * `ChannelListingDraft` is reached by no screen of this slice, and the teeth check is what showed it: taking the scope off failed
     * nothing. It is kept because the table's rows carry a market through their product and the next screen to list them across products
     * would otherwise ship unnarrowed, and it is asserted here directly rather than left as coverage a screen test does not actually give.
     */
    public function test_a_draft_query_of_a_narrowed_request_reaches_only_the_employees_products(): void
    {
        $this->asKuwaitHand()->get(route('admin.sales-channels.listings.show', 2))->assertOk();

        app(StaffCountryScope::class)->bind(request: request(), admin: Admin::query()->findOrFail(self::KUWAIT_HAND));

        $this->assertSame([85], ChannelListingDraft::query()->orderBy('id')->pluck('id')->all());
    }

    // ---- the warehouse itself, which is what `coversEveryInventoryLocation()` was built for ---------------------------------------------

    public function test_the_channel_stock_screen_lists_only_the_employees_warehouses(): void
    {
        $locations = $this->asKuwaitHand()->get(route('admin.sales-channels.inventory.index'))->assertOk()->viewData('locations');

        $this->assertSame([88], $locations->pluck('id')->all());

        // The twin sees the Kuwaiti shelf, the Saudi one and the unmarked one -- and the platform's own unmarked locations besides, which is
        // why this is a containment and not an equality: what matters is that the three the restricted employee was narrowed to one of are
        // all there for an employee who is narrowed to none.
        $everyMarket = $this->asUnrestrictedHand()->get(route('admin.sales-channels.inventory.index'))->assertOk()->viewData('locations');

        $this->assertSame([88, 89, 90], array_values(array_intersect($everyMarket->pluck('id')->all(), [88, 89, 90])));
    }

    public function test_the_channel_stock_screen_refuses_a_warehouse_of_another_market(): void
    {
        $this->asKuwaitHand()->post(route('admin.sales-channels.inventory.locations.channels', 89), ['channels' => []])->assertNotFound();
        $this->asUnrestrictedHand()->post(route('admin.sales-channels.inventory.locations.channels', 89), ['channels' => []])->assertRedirect();
    }

    public function test_an_unmarked_warehouse_is_the_default_storefronts_and_only_its_employee_reaches_it(): void
    {
        $this->asKuwaitHand()->post(route('admin.sales-channels.inventory.locations.channels', 90), ['channels' => []])->assertNotFound();
        $this->asSaudiHand()->post(route('admin.sales-channels.inventory.locations.channels', 90), ['channels' => []])->assertRedirect();
    }

    // ---- calling a marketplace is an account's connection ------------------------------------------------------------------------------

    public function test_a_sync_of_an_account_of_another_market_is_refused(): void
    {
        $this->asKuwaitHand()->post(route('admin.sales-channels.accounts.sync', [71, 'listings']))->assertNotFound();
        $this->asUnrestrictedHand()->post(route('admin.sales-channels.accounts.sync', [71, 'listings']))->assertRedirect();
    }

    // ---- the routing rules -------------------------------------------------------------------------------------------------------------

    public function test_a_routing_rule_of_another_markets_product_cannot_be_toggled(): void
    {
        $this->asKuwaitHand()->post(route('admin.sales-channels.routing.rules.toggle', 92))->assertNotFound();
        $this->assertSame(1, (int) DB::table('fulfillment_routing_rules')->where('id', 92)->value('is_active'));

        $this->asUnrestrictedHand()->post(route('admin.sales-channels.routing.rules.toggle', 92))->assertRedirect();
        $this->assertSame(0, (int) DB::table('fulfillment_routing_rules')->where('id', 92)->value('is_active'));
    }

    public function test_a_rule_that_names_neither_a_product_nor_a_country_decides_for_every_market_and_is_refused(): void
    {
        $this->asKuwaitHand()->post(route('admin.sales-channels.routing.rules.toggle', 93))->assertNotFound();
        $this->asSaudiHand()->post(route('admin.sales-channels.routing.rules.toggle', 93))->assertNotFound();
        $this->assertSame(1, (int) DB::table('fulfillment_routing_rules')->where('id', 93)->value('is_active'));

        $this->asUnrestrictedHand()->post(route('admin.sales-channels.routing.rules.toggle', 93))->assertRedirect();
        $this->assertSame(0, (int) DB::table('fulfillment_routing_rules')->where('id', 93)->value('is_active'));
    }

    public function test_a_rule_of_the_employees_own_product_is_theirs_to_toggle(): void
    {
        $this->asKuwaitHand()->post(route('admin.sales-channels.routing.rules.toggle', 91))->assertRedirect();

        $this->assertSame(0, (int) DB::table('fulfillment_routing_rules')->where('id', 91)->value('is_active'));
    }

    // ---- the channel taxonomy map ------------------------------------------------------------------------------------------------------

    public function test_a_taxonomy_mapping_of_another_market_cannot_be_recorded_or_forgotten(): void
    {
        $this->buildTheTaxonomyTable();
        $saudiMapping = $this->recordedMapping(market: 'SA');

        $this->asKuwaitHand()->post(route('admin.sales-channels.taxonomy.forget', $saudiMapping))->assertNotFound();
        $this->asKuwaitHand()->post(route('admin.sales-channels.taxonomy.store'), $this->mappingForm(market: 'SA'))->assertNotFound();

        $this->assertSame(1, DB::table('channel_taxonomy_mappings')->count(), 'a Kuwaiti hand wrote what Saudi listings are sent as');
    }

    public function test_a_mapping_that_names_no_market_answers_everywhere_and_is_refused_to_every_markets_hand(): void
    {
        $this->buildTheTaxonomyTable();
        $everyMarket = $this->recordedMapping(market: '');

        $this->asKuwaitHand()->post(route('admin.sales-channels.taxonomy.forget', $everyMarket))->assertNotFound();
        $this->asSaudiHand()->post(route('admin.sales-channels.taxonomy.forget', $everyMarket))->assertNotFound();
        $this->asKuwaitHand()->post(route('admin.sales-channels.taxonomy.store'), $this->mappingForm(market: ''))->assertNotFound();
        $this->assertSame(1, DB::table('channel_taxonomy_mappings')->count());

        $this->asUnrestrictedHand()->post(route('admin.sales-channels.taxonomy.forget', $everyMarket))->assertRedirect();
        $this->assertSame(0, DB::table('channel_taxonomy_mappings')->count(), 'an employee of every market may still forget it');
    }

    public function test_a_mapping_of_the_employees_own_market_is_theirs_to_record_and_to_forget(): void
    {
        $this->buildTheTaxonomyTable();
        if (!Schema::hasTable('brands')) {
            Schema::create('brands', static function (Blueprint $table): void {
                $table->id();
                $table->string('name')->nullable();
            });
        }
        DB::table('brands')->updateOrInsert(['id' => 7], ['name' => 'Panadol']);

        $this->asKuwaitHand()->post(route('admin.sales-channels.taxonomy.store'), $this->mappingForm(market: 'KW'))->assertRedirect();
        $recorded = (int) DB::table('channel_taxonomy_mappings')->where('market', 'KW')->value('id');
        $this->assertGreaterThan(0, $recorded);

        $this->asKuwaitHand()->post(route('admin.sales-channels.taxonomy.forget', $recorded))->assertRedirect();
        $this->assertSame(0, DB::table('channel_taxonomy_mappings')->count());
    }

    /** The map's own table, built by its own migration: the installation dump this repository does not hold is where it would come from. */
    private function buildTheTaxonomyTable(): void
    {
        if (!Schema::hasTable('channel_taxonomy_mappings')) {
            (require database_path('migrations/2027_02_03_100000_create_channel_taxonomy_mappings_table.php'))->up();
        }
    }

    private function recordedMapping(string $market): int
    {
        return (int) DB::table('channel_taxonomy_mappings')->insertGetId([
            'channel' => 'trendyol',
            'market' => $market,
            'kind' => 'product_type',
            'local_id' => '41',
            'remote_id' => '1234',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** @return array<string, string> */
    private function mappingForm(string $market): array
    {
        return ['channel' => 'trendyol', 'kind' => 'brand', 'market' => $market, 'local_id' => '7', 'remote_id' => 'B0ABC'];
    }

    // ---- the fulfilment providers ------------------------------------------------------------------------------------------------------

    public function test_a_provider_shipment_of_another_markets_order_cannot_be_opened(): void
    {
        $this->asKuwaitHand()->get(route('admin.fulfillment-providers.fulfillments.show', 97))->assertNotFound();
        $this->asUnrestrictedHand()->get(route('admin.fulfillment-providers.fulfillments.show', 97))->assertOk();
    }

    public function test_the_provider_shipment_queue_holds_only_the_employees_orders(): void
    {
        $shipments = $this->asKuwaitHand()->get(route('admin.fulfillment-providers.fulfillments.index'))->assertOk()->viewData('fulfillments');

        $this->assertSame([96], $shipments->pluck('id')->all());
    }

    /**
     * Every action of the screen and not one of them: releasing, linking, marking delivered or cancelled and sending again all change the
     * shipment, and `refresh` asks the provider about it. The form each needs is complete, so what refuses is the scope and not a validator.
     */
    public function test_no_action_on_a_provider_shipment_of_another_markets_order_reaches_it(): void
    {
        $completeForm = ['reason' => 'Checked with the provider', 'reference' => 'WH-97'];

        foreach (ProviderFulfillmentController::ACTIONS as $action) {
            $this->asKuwaitHand()
                ->post(route('admin.fulfillment-providers.fulfillments.action', ['id' => 97, 'action' => $action]), $completeForm)
                ->assertNotFound();
        }

        $this->assertSame('pending', $this->shipmentStatus(id: 97));
        $this->assertSame(0, DB::table('provider_fulfillment_events')->count(), 'a refused action writes nothing into the history either');

        $this->asUnrestrictedHand()
            ->post(route('admin.fulfillment-providers.fulfillments.action', ['id' => 97, 'action' => 'cancel']))
            ->assertRedirect();

        $this->assertSame('cancelled', $this->shipmentStatus(id: 97));
    }

    public function test_the_provider_shipment_of_the_employees_own_order_is_theirs_to_act_on(): void
    {
        $this->asKuwaitHand()->post(route('admin.fulfillment-providers.fulfillments.action', ['id' => 96, 'action' => 'cancel']))->assertRedirect();

        $this->assertSame('cancelled', $this->shipmentStatus(id: 96));
        $this->assertSame('pending', $this->shipmentStatus(id: 97), 'and the shipment of the other market did not move with it');
    }

    /** A label is fetched with the platform's own credentials every time it is asked for, so the refusal comes before the provider is called. */
    public function test_the_label_of_another_markets_shipment_is_refused_before_the_provider_is_asked(): void
    {
        $label = $this->torodHoldsALabelFor(shipmentId: 97);

        $this->asKuwaitHand()->post(route('admin.fulfillment-providers.fulfillments.label', 97))->assertNotFound();
        Http::assertNothingSent();

        $this->asUnrestrictedHand()->post(route('admin.fulfillment-providers.fulfillments.label', 97))->assertRedirect($label);
        Http::assertSentCount(1);
    }

    /**
     * The callback log is the providers' traffic for the whole platform. It is refused and not narrowed, so holding the market of the row it
     * shows (Kuwait, order 102) or the default storefront's own (Saudi Arabia) opens it to nobody.
     */
    public function test_the_provider_callback_log_is_refused_to_a_restricted_employee_whatever_their_market(): void
    {
        DB::table('provider_api_logs')->insert([
            'provider' => 'torod_point', 'operation' => 'lastmile_status', 'provider_fulfillment_id' => 96, 'correlation_id' => 'slice-six-96',
            'method' => 'GET', 'url' => 'https://provider.example.test/packages/96', 'response_status' => 200, 'success' => 1, 'created_at' => now(),
        ]);

        $this->asKuwaitHand()->get(route('admin.fulfillment-providers.logs'))->assertNotFound();
        $this->asSaudiHand()->get(route('admin.fulfillment-providers.logs'))->assertNotFound();

        $logs = $this->asUnrestrictedHand()->get(route('admin.fulfillment-providers.logs'))->assertOk()->viewData('logs');

        $this->assertSame([96], $logs->pluck('provider_fulfillment_id')->all());
    }

    private function shipmentStatus(int $id): string
    {
        return (string) DB::table('provider_fulfillments')->where('id', $id)->value('status');
    }

    /** Torod Point switched on and faked, with one label ready for this shipment. */
    private function torodHoldsALabelFor(int $shipmentId): string
    {
        config(['fulfillment.enabled' => true, 'fulfillment.external_writes_enabled' => true]);
        app(ProviderConnectionManager::class)->save(
            provider: ProviderCode::TorodPoint,
            enabled: true,
            baseUrl: null,
            settings: ['company_id' => '714'],
            secrets: ['lastmile_email' => 'lastmile@example.test', 'lastmile_password' => 'lastmile-pass-slice-six'],
        );
        DB::table('provider_fulfillments')->where('id', $shipmentId)->update(['provider_secondary_reference' => 'PKG-' . $shipmentId]);

        $label = 'https://labels.s3.amazonaws.com/' . $shipmentId . '.pdf';
        Http::fake(['https://apisv2.logestechs.com/api/guests/714/packages/pdf' => Http::response(['url' => $label])]);

        return $label;
    }

    public function test_the_provider_hub_itself_is_refused_to_a_restricted_employee(): void
    {
        $this->asKuwaitHand()->get(route('admin.fulfillment-providers.index'))->assertNotFound();
        $this->asKuwaitHand()->get(route('admin.fulfillment-providers.show', 'm5azn'))->assertNotFound();
        $this->asSaudiHand()->post(route('admin.fulfillment-providers.rotate-secret', 'm5azn'))->assertNotFound();
        $this->asSaudiHand()->post(route('admin.fulfillment-providers.sync', ['provider' => 'm5azn', 'task' => 'products']))->assertNotFound();

        $this->asUnrestrictedHand()->get(route('admin.fulfillment-providers.index'))->assertOk();
    }

    /** The one list a provider has here is the platform-wide account's, and it holds the products of every country without an account of its own. */
    public function test_the_lists_of_a_providers_platform_wide_account_are_refused_to_a_restricted_employee(): void
    {
        foreach (['admin.fulfillment-providers.m5azn.products', 'admin.fulfillment-providers.torod.matching'] as $list) {
            $this->asKuwaitHand()->get(route($list))->assertNotFound();
            $this->asSaudiHand()->get(route($list))->assertNotFound();
        }

        $this->asUnrestrictedHand()->get(route('admin.fulfillment-providers.m5azn.products'))->assertOk();
    }

    // ---- the payment-gateway monitor, which can be told apart by nothing ---------------------------------------------------------------

    public function test_the_payment_monitor_is_refused_to_a_restricted_employee(): void
    {
        $this->asKuwaitHand()->get(route('admin.third-party.payment-method.myfatoorah.index'))->assertNotFound();
        $this->asSaudiHand()->get(route('admin.third-party.payment-method.myfatoorah.index'))->assertNotFound();

        // The unrestricted twin, which is what tells a guard from a URL that was never there. Its own page cannot be RENDERED here -- it
        // reads the gateway's `addon_settings` row, and the inferred core schema of these suites has no such table -- so the twin is
        // measured on the refund action against an attempt that EXISTS: the 404 above is then this file's guard and nothing else, since
        // without the guard the controller refuses the amount and redirects.
        DB::table('myfatoorah_payment_attempts')->insert([
            'id' => 31, 'payment_request_id' => 'req-31', 'external_identifier' => 'ext-31', 'expected_amount' => 10,
            'expected_currency' => 'SAR', 'status' => 'created', 'mode' => 'test',
        ]);

        $this->asKuwaitHand()->post(route('admin.third-party.payment-method.myfatoorah.attempts.refund', 31), ['amount' => 1])->assertNotFound();
        $this->asUnrestrictedHand()->post(route('admin.third-party.payment-method.myfatoorah.attempts.refund', 31), ['amount' => 1])->assertRedirect();
    }

    // ---- the operational costs ---------------------------------------------------------------------------------------------------------

    public function test_a_cost_layer_of_another_markets_product_cannot_be_opened(): void
    {
        $this->asKuwaitHand()->get(route('admin.operational-costs.product-costs.show', 94))->assertNotFound();
        $this->asUnrestrictedHand()->get(route('admin.operational-costs.product-costs.show', 94))->assertOk();
    }

    public function test_the_cost_layer_list_holds_only_the_employees_products(): void
    {
        $layers = $this->asKuwaitHand()->get(route('admin.operational-costs.product-costs.index'))->assertOk()->viewData('layers');

        $this->assertSame([95], $layers->pluck('id')->all());
    }

    public function test_the_cost_overview_and_the_profit_list_are_refused_rather_than_shown_as_one_markets(): void
    {
        $this->asKuwaitHand()->get(route('admin.operational-costs.index'))->assertNotFound();
        $this->asKuwaitHand()->get(route('admin.operational-costs.profit.index'))->assertNotFound();
        $this->asKuwaitHand()->get(route('admin.operational-costs.profit.export'))->assertNotFound();

        // The twin of each refusal, the EXPORT included: without it a 404 from a page that is simply broken reads as a guard doing its
        // job, and the export is the one of the three that leaves the panel as a file (G-10).
        $this->asUnrestrictedHand()->get(route('admin.operational-costs.index'))->assertOk();
        $this->asUnrestrictedHand()->get(route('admin.operational-costs.profit.index'))->assertOk();
        $this->asUnrestrictedHand()->get(route('admin.operational-costs.profit.export'))->assertOk();
    }

    public function test_a_profit_page_of_an_order_of_another_market_is_refused(): void
    {
        $this->asKuwaitHand()->get(route('admin.operational-costs.profit.order', [SaleDocument::SUBJECT_ORDER, 101]))->assertNotFound();
        $this->asKuwaitHand()->get(route('admin.operational-costs.profit.order', [SaleDocument::SUBJECT_CHANNEL_ORDER, 87]))->assertNotFound();
    }

    public function test_the_return_queue_holds_only_the_lines_of_the_employees_channel_orders(): void
    {
        $lines = $this->asKuwaitHand()->get(route('admin.operational-costs.returns.index'))->assertOk()->viewData('lines');

        $this->assertSame([51], $lines->pluck('id')->all());
    }

    public function test_a_return_decision_on_a_line_of_another_markets_channel_order_is_refused(): void
    {
        $decision = ['units_restocked' => 1, 'units_written_off' => 0, 'token' => 'staff-slice-six'];

        $this->asKuwaitHand()->post(route('admin.operational-costs.returns.decide', 52), $decision)->assertNotFound();
        $this->asUnrestrictedHand()->post(route('admin.operational-costs.returns.decide', 52), $decision)->assertRedirect();
    }

    public function test_a_cost_entry_names_the_goods_of_the_employees_markets_and_keeps_the_number_of_the_others(): void
    {
        DB::table('products')->where('id', 1)->update(['name' => 'Saudi goods']);
        DB::table('products')->where('id', 2)->update(['name' => 'Kuwaiti goods']);
        DB::table('operational_cost_entries')->insert([
            'id' => 61, 'dedupe_key' => 'entry-61', 'slot_key' => 'entry-61', 'subject_type' => 'shipment', 'subject_id' => 1, 'period_date' => '2026-11-10', 'cost_component' => 'shipping',
            'cost_class' => 'fulfillment', 'state' => 'actual', 'amount' => 10, 'currency' => 'SAR', 'source' => 'invoice',
        ]);
        DB::table('operational_cost_allocations')->insert(array_map(static fn (int $product): array => [
            'entry_id' => 61, 'target_type' => 'product', 'target_id' => $product, 'product_id' => $product, 'basis' => 'quantity', 'basis_value' => 1, 'share' => 0.5, 'amount' => 5, 'currency' => 'SAR',
        ], [1, 2]));
        $entry = route('admin.operational-costs.entries.show', 61);

        $this->asKuwaitHand()->get($entry)->assertOk()->assertSee('Kuwaiti goods')->assertDontSee('Saudi goods')->assertSee('#1');
        $this->asUnrestrictedHand()->get($entry)->assertOk()->assertSee('Kuwaiti goods')->assertSee('Saudi goods');
    }

    public function test_recording_a_cost_in_a_warehouse_of_another_market_is_refused(): void
    {
        $cost = ['product_id' => 2, 'location_id' => 89, 'quantity' => 1, 'unit_cost' => 5, 'currency' => 'SAR', 'source_type' => 'purchase', 'confirm_separate_purchase' => 1];

        $this->asKuwaitHand()->post(route('admin.operational-costs.product-costs.store'), $cost)->assertNotFound();

        $this->assertSame(2, DB::table('inventory_cost_layers')->count());
    }

    // ---- the accounts themselves (H2-06) -------------------------------------------------------------------------------------------------

    public function test_the_hub_shows_only_the_accounts_of_the_employees_markets(): void
    {
        $cards = $this->asKuwaitHand()->get(route('admin.sales-channels.index'))->assertOk()->viewData('cards');

        $this->assertSame([72], array_map(static fn (array $card): int => (int) $card['account']->id, $cards));

        $everyMarket = $this->asUnrestrictedHand()->get(route('admin.sales-channels.index'))->assertOk()->viewData('cards');

        $this->assertSame([71, 72, 73], array_map(static fn (array $card): int => (int) $card['account']->id, $everyMarket));
    }

    public function test_an_account_of_another_market_cannot_be_opened_switched_on_or_edited(): void
    {
        $this->asKuwaitHand()->get(route('admin.sales-channels.accounts.show', 71))->assertNotFound();
        $this->asKuwaitHand()->post(route('admin.sales-channels.accounts.toggle', ['account' => 71, 'action' => 'disable']))->assertNotFound();
        $this->asKuwaitHand()->post(route('admin.sales-channels.accounts.update', 71), $this->newTrendyolAccountForm(storefront: 'KW'))->assertNotFound();
        $saudi = DB::table('sales_channel_accounts')->where('id', 71)->first(['enabled', 'storefront_country']);
        $this->assertSame(1, (int) $saudi->enabled, 'the Saudi connection was not switched off from Kuwait');
        $this->assertSame('SA', $saudi->storefront_country, 'and it was not moved to another market either');

        $this->asUnrestrictedHand()->get(route('admin.sales-channels.accounts.show', 71))->assertOk();
    }

    public function test_an_account_that_names_no_market_belongs_to_no_restricted_employee(): void
    {
        $this->asKuwaitHand()->get(route('admin.sales-channels.accounts.show', 73))->assertNotFound();
        $this->asSaudiHand()->get(route('admin.sales-channels.accounts.show', 73))->assertNotFound();

        $this->asUnrestrictedHand()->get(route('admin.sales-channels.accounts.show', 73))->assertOk();
    }

    public function test_the_employees_own_account_is_theirs_to_open_and_switch_on(): void
    {
        $this->asKuwaitHand()->get(route('admin.sales-channels.accounts.show', 72))->assertOk();
        $this->asKuwaitHand()->post(route('admin.sales-channels.accounts.toggle', ['account' => 72, 'action' => 'enable']))->assertRedirect();

        $this->assertSame(1, (int) DB::table('sales_channel_accounts')->where('id', 72)->value('enabled'));
    }

    public function test_an_account_is_created_only_for_a_market_the_employee_works_with(): void
    {
        $before = DB::table('sales_channel_accounts')->count();

        $this->asKuwaitHand()->post(route('admin.sales-channels.accounts.store'), $this->newTrendyolAccountForm(storefront: 'SA'))->assertNotFound();
        $this->assertSame($before, DB::table('sales_channel_accounts')->count(), 'nothing was created');

        $this->asKuwaitHand()->post(route('admin.sales-channels.accounts.store'), $this->newTrendyolAccountForm(storefront: 'KW'))->assertRedirect();

        $this->assertSame('KW', DB::table('sales_channel_accounts')->where('external_account_id', '9999999')->value('storefront_country'));
    }

    public function test_an_account_of_no_market_may_not_be_created_by_a_restricted_employee_and_may_by_an_unrestricted_one(): void
    {
        $this->asKuwaitHand()->post(route('admin.sales-channels.accounts.store'), $this->newTrendyolAccountForm(storefront: ''))->assertNotFound();
        $this->assertNull(DB::table('sales_channel_accounts')->where('external_account_id', '9999999')->value('id'));

        $this->asUnrestrictedHand()->post(route('admin.sales-channels.accounts.store'), $this->newTrendyolAccountForm(storefront: ''))->assertRedirect();

        $this->assertSame('', DB::table('sales_channel_accounts')->where('external_account_id', '9999999')->value('storefront_country'));
    }

    /** @return array<string, mixed> */
    private function newTrendyolAccountForm(string $storefront): array
    {
        return [
            'channel' => 'trendyol', 'name' => 'A new connection', 'environment' => 'production', 'seller_id' => 0, 'external_account_id' => '9999999', 'currency' => 'SAR',
            'settings' => [
                'storefront_code' => $storefront, 'integration_name' => 'PharmacyHub', 'accept_language' => 'ar', 'torod_reference_field' => 'order_number',
                'auto_link_exact_barcode' => 0, 'prices_include_tax' => 1, 'route_cod_orders' => 0, 'carrier_codes' => '',
            ],
            'secrets' => ['api_key' => 'key-new-123', 'api_secret' => 'secret-new-789'],
        ];
    }

    // ---- the registries themselves ----------------------------------------------------------------------------------------------------

    public function test_the_cost_reports_and_their_four_downloads_are_refused_rather_than_handed_over_as_one_markets(): void
    {
        $this->asKuwaitHand()->get(route('admin.operational-costs.reports.index'))->assertNotFound();
        $this->asUnrestrictedHand()->get(route('admin.operational-costs.reports.index'))->assertOk();

        foreach (ReportController::REPORTS as $report) {
            $this->asKuwaitHand()->get(route('admin.operational-costs.reports.export', $report))->assertNotFound();
            $this->asUnrestrictedHand()->get(route('admin.operational-costs.reports.export', $report))->assertOk();
        }
    }

    /**
     * The courier verification run and its evidence file. The RUN is the discriminating pair: a restricted employee is answered like
     * something that does not exist, where the unrestricted twin reaches the controller and is told the provider is not configured. The
     * DOWNLOAD cannot be told apart that way -- a run that does not exist is a 404 of the controller's own -- so it is read off the route
     * table instead, which is what the gateway slice learned to do: running a middleware by hand proves what the guard decides and nothing
     * about whether anything asks it.
     */
    public function test_a_courier_verification_run_and_its_evidence_file_are_refused_to_a_restricted_employee(): void
    {
        $this->asKuwaitHand()->post(route('admin.fulfillment-providers.verification.run', 'm5azn'))->assertNotFound();
        $this->asUnrestrictedHand()->post(route('admin.fulfillment-providers.verification.run', 'm5azn'))->assertRedirect();

        $this->asKuwaitHand()->get(route('admin.fulfillment-providers.verification.download', ['m5azn', 'anyrun']))->assertNotFound();

        foreach (['admin.fulfillment-providers.verification.run', 'admin.fulfillment-providers.verification.download'] as $name) {
            $this->assertContains(
                ScopeIntegrationsToStaffCountries::class,
                Route::getRoutes()->getByName($name)->gatherMiddleware(),
                $name . ' hands over the evidence of a run without the scope middleware in front of it',
            );
        }
    }

    public function test_every_public_action_of_every_covered_controller_has_a_rule(): void
    {
        $without = [];

        foreach ([...StaffIntegrationRoutes::controllers(), ...StaffCostRoutes::controllers()] as $controller) {
            $rules = StaffCostRoutes::rulesOf(controller: $controller) ?: StaffIntegrationRoutes::rulesOf(controller: $controller);

            foreach ((new ReflectionClass($controller))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                if ($method->getDeclaringClass()->getName() === $controller && !$method->isConstructor() && !isset($rules[$method->getName()])) {
                    $without[] = $controller . '::' . $method->getName();
                }
            }
        }

        $this->assertSame([], $without, 'an action of a covered controller has no rule, so a restricted employee is refused it: ' . implode(', ', $without));
    }

    /**
     * The registries hold every controller of the slice and nothing else, so an addition to either is a deliberate one.
     *
     * The counts, and why they are what they are: ten and four when the slice was built; H2-06 put the sales-channel hub and the account
     * pages under the integration registry (+2); G-10 put the live-verification controller under it as well (+1) and added one to the cost
     * registry. Thirteen and five. G1-12 then put Odoo's four controllers under the integration registry (+4) -- the connection, the
     * mapping, the outbox and the reconciliation, judged since by the company whose books they are -- so seventeen and five. H2-08 to H2-10
     * then added the channel taxonomy screen (+1), the one surface that can WRITE what a channel calls our categories, brands and product
     * types: eighteen and five. The fulfilment-provider HUB then came in (+1) -- it had been in no registry and carried no middleware at all,
     * while the four screens hanging off it each carried one -- so nineteen and five. D2-08 then added the three pages of the same groups that
     * had no rule (+3): what waits for a person, the calls and events of the channels, and Delivery Syria. Twenty-two and five.
     *
     * The number is no longer in this test's NAME. It used to be, and it was wrong -- it said sixteen while the registries held fourteen --
     * because a count in a name is not checked by anything and goes stale the first time somebody adds a controller. The assertions are the
     * count; the name says what the test is for.
     */
    public function test_the_two_registries_name_every_controller_of_the_slice(): void
    {
        $this->assertCount(66, StaffIntegrationRoutes::controllers());
        $this->assertCount(11, StaffCostRoutes::controllers());
    }
}
