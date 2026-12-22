<?php

namespace Tests\Feature\PlatformAdmin;

use App\Models\PlatformAdminGrant;
use App\Services\Fulfillment\FulfillmentSchema;
use App\Services\Fulfillment\ProductSource;
use App\Services\Marketplace\SellerMarketScope;
use App\Services\PlatformAdmin\PlatformMarketConfiguration;
use App\Services\PlatformAdmin\PlatformMarketFigures;
use App\Services\PlatformAdmin\PlatformMarketOperations;
use App\Services\Staff\StaffCountryScope;
use App\Services\Storefront\StorefrontMarketRows;
use App\Services\Storefront\StorefrontShippingReadiness;
use App\Services\Theme\StorefrontThemeReadiness;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsPlatformStaffWorld;
use Tests\Support\SeedsPlatformMarketData;

/**
 * The three reads that complete the country drill-down beside the four lists: `GET /sellers`, `GET /logistics` and `GET /configuration`.
 *
 * ONE file because they are one shape, and the shape is the four rules the orders list settled and the three other lists followed:
 *
 *  - an answer is the COUNTS' OWN answer. A market's shops are the shops behind the products the market already reports, read from the same population,
 *    and where a product would ship from is `ProductSource`'s reading and not a second one;
 *  - NO PERSON. A shop is named by the trading name the storefront publishes and never by the seller's own name, the staff figures are counts, and the
 *    operator who paused a market is not in its state -- because what personal data a read of this API may show is an open owner decision (L-13);
 *  - the market is a QUERY PARAMETER held to the viewer's grant by `MarketSelector`, `all` is refused, and the staff country scope narrows it;
 *  - each read is a capability of its own, in `NOT_GIVEN_BY_DEFAULT`, so nobody acquired it because a release shipped.
 *
 * And one rule of their own, which the four lists did not need: **an absent record is SAID, never shown as a zero.** Most of what these three answer is
 * optional -- both scope tables, the campaign table's market column, the channel accounts -- and "this market has none" is a different fact from
 * "nothing here is kept per market". Only one of the two is a problem, and a zero reads as the first while meaning the second.
 */
class MarketOperationsTest extends PlatformAdminTestCase
{
    use BuildsPlatformStaffWorld;
    use SeedsPlatformMarketData;

    /** Each read, with the capability it needs. */
    private const READS = [
        'sellers' => PlatformAdminGrant::CAPABILITY_SELLERS,
        'logistics' => PlatformAdminGrant::CAPABILITY_LOGISTICS,
        'configuration' => PlatformAdminGrant::CAPABILITY_CONFIGURATION,
    ];

    private ?string $owner = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedMarketScenario();
    }

    // ---- sellers ----------------------------------------------------------------------------------------------------------------------

    public function test_a_market_lists_the_shops_that_sell_in_it_with_the_catalogue_each_holds_and_the_platform_s_own_apart(): void
    {
        DB::table('shops')->insert(['id' => 2, 'seller_id' => 10, 'author_type' => 'seller', 'name' => 'Approved shop']);

        $response = $this->ask('sellers', '?market=SA');

        $response->assertOk();
        $this->assertSame(
            [['seller_id' => 10, 'shop_id' => 2, 'shop_name' => 'Approved shop', 'status' => 'approved', 'live_products' => 2]],
            $response->json('data.sellers'),
        );
        $this->assertSame(4, $response->json('data.in_house_products'), 'the platform sells four of the market itself, and is not a shop of it');
        $this->assertSame(['SA', PlatformMarketFigures::PRODUCT_ATTRIBUTION], [$response->json('data.market'), $response->json('data.attribution')]);
        $this->assertSame(['page' => 1, 'per_page' => 25, 'has_more' => false, 'condition' => null, 'id' => null], $response->json('meta'));
    }

    public function test_a_shop_whose_products_are_not_live_sells_in_no_market(): void
    {
        // AE holds a pending shop's product (13), a deleted shop's (14), an unpublished one, an unapproved one and a digital one. One admin product is live.
        $response = $this->ask('sellers', '?market=AE');

        $response->assertOk();
        $this->assertSame([], $response->json('data.sellers'), 'a pending shop and a deleted one sell nothing, however many rows they own');
        $this->assertSame(1, $response->json('data.in_house_products'));
    }

    public function test_the_shops_of_a_market_and_its_products_are_the_same_population_read_twice(): void
    {
        foreach (['SA', 'AE', 'KW', 'QA', 'BH', 'OM'] as $market) {
            $vendors = $this->ask('sellers', '?market=' . $market);
            $products = $this->getJson(self::PREFIX . '/products?market=' . $market . '&per_page=50', $this->bearer($this->ownerToken()));

            $products->assertOk();
            $this->assertSame(
                count((array) $products->json('data.products')),
                array_sum(array_column((array) $vendors->json('data.sellers'), 'live_products')) + (int) $vendors->json('data.in_house_products'),
                "{$market}: every live product of the market belongs either to one of its shops or to the platform",
            );
        }
    }

    public function test_a_shop_that_sells_in_two_markets_is_in_both_lists_and_a_country_is_never_equated_with_a_seller(): void
    {
        $this->product(id: 40, country: 'KW', stock: 7, sellerId: 10);

        $this->assertSame([10], array_column((array) $this->ask('sellers', '?market=SA')->json('data.sellers'), 'seller_id'));
        $this->assertSame(
            [['seller_id' => 10, 'shop_id' => null, 'shop_name' => null, 'status' => 'approved', 'live_products' => 1]],
            $this->ask('sellers', '?market=KW')->json('data.sellers'),
            'the same shop, in the other market, with only that market\'s catalogue counted',
        );
    }

    public function test_the_shop_is_named_by_its_trading_name_and_the_seller_s_own_name_is_neither_shown_nor_read(): void
    {
        DB::table('shops')->insert(['id' => 2, 'seller_id' => 10, 'author_type' => 'seller', 'name' => 'Approved shop']);
        DB::table('sellers')->where('id', 10)->update(['f_name' => 'Fatimah', 'l_name' => 'Al-Harbi', 'email' => 'fatimah@example.test']);

        $statements = $this->statementsRunBy(function (): void {
            $body = strtolower((string) $this->ask('sellers', '?market=SA')->getContent());

            $this->assertStringContainsString('approved shop', $body, 'the trading name is published to every shopper, so it is shown');
            foreach (['fatimah', 'al-harbi', 'fatimah@example.test'] as $person) {
                $this->assertStringNotContainsString($person, $body, 'a list of shops never names the person behind one');
            }
        });

        foreach (['f_name', 'l_name', 'sellers.email'] as $column) {
            foreach ($statements as $sql) {
                $this->assertStringNotContainsString($column, $sql, "{$column} is not read either, and not only kept out of the answer");
            }
        }
    }

    public function test_the_staff_figures_say_how_many_hold_the_market_and_never_who(): void
    {
        $this->ownerToken();
        $this->buildStaffCountryTable();
        $this->switchStaffScopes(on: true);
        $saudiEmployee = $this->employeeWithGrant(staffCountries: ['SA']);
        $this->employeeWithGrant(staffCountries: ['KW']);
        $unrestricted = $this->employeeWithGrant(staffCountries: null);
        DB::table('admins')->where('id', $saudiEmployee['id'])->update(['name' => 'Fatimah Al-Harbi', 'email' => 'fatimah@example.test']);

        $saudi = $this->ask('sellers', '?market=SA')->json('data.allowed_staff.admin');

        $this->assertSame(
            ['recorded' => true, 'enforced' => true, 'scoped_to_this_market' => 1, 'reason' => null],
            array_diff_key($saudi, ['without_a_scope' => 0]),
        );
        $this->assertGreaterThanOrEqual(1, $saudi['without_a_scope'], 'the employees who reach every market are the figure that explains an empty one');
        $this->assertSame(0, $this->ask('sellers', '?market=QA')->json('data.allowed_staff.admin.scoped_to_this_market'));

        $body = strtolower((string) $this->ask('sellers', '?market=SA')->getContent());
        foreach (['fatimah', 'al-harbi', 'fatimah@example.test', (string) $saudiEmployee['id'], (string) $unrestricted['id']] as $person) {
            $this->assertStringNotContainsString('"' . $person . '"', $body, 'the figures count the people who hold a market and never name one');
        }
    }

    /** An employee is given a COUNTRY and works in every shop there, so a second shop is held by the employees of the country it stands in. */
    public function test_a_second_shop_is_held_by_the_employees_of_its_country(): void
    {
        config(['gcc.storefronts.countries.XA' => ['path' => 'sa-outlet', 'currency' => 'SAR', 'active' => true, 'country' => 'SA']]);
        $this->ownerToken();
        $this->buildStaffCountryTable();
        $this->switchStaffScopes(on: true);
        $this->employeeWithGrant(staffCountries: ['SA']);
        $this->employeeWithGrant(staffCountries: ['KW']);

        $this->assertSame(1, $this->ask('sellers', '?market=XA')->assertOk()->json('data.allowed_staff.admin.scoped_to_this_market'));
    }

    public function test_a_scope_switch_that_is_off_is_said_rather_than_reported_as_a_market_nobody_holds(): void
    {
        $this->buildStaffCountryTable();
        $this->switchStaffScopes(on: false);

        $answered = $this->ask('sellers', '?market=SA')->json('data.allowed_staff.admin');

        $this->assertSame([true, false, PlatformMarketOperations::NOT_ENFORCED], [$answered['recorded'], $answered['enforced'], $answered['reason']]);
        $this->assertSame(0, $answered['scoped_to_this_market'], 'the rows are still counted: they are there and nothing reads them');
    }

    public function test_a_scope_table_this_installation_does_not_keep_answers_a_reason_and_not_a_zero(): void
    {
        $this->assertFalse(Schema::hasTable(StaffCountryScope::TABLE), 'neither scope table is part of the world this API is tested in');
        $this->assertFalse(Schema::hasTable(SellerMarketScope::TABLE));

        $staff = $this->ask('sellers', '?market=SA')->json('data.allowed_staff');

        foreach (['admin', 'seller'] as $half) {
            $this->assertSame([false, false, PlatformMarketOperations::NOT_RECORDED], [$staff[$half]['recorded'], $staff[$half]['enforced'], $staff[$half]['reason']], $half);
        }
        $this->assertSame([null, null], [$staff['admin']['scoped_to_this_market'], $staff['admin']['without_a_scope']], 'null, because nobody is recorded either way');
        $this->assertSame([null, null], [$staff['seller']['shops_granted_this_market'], $staff['seller']['staff_granted_this_market']]);
    }

    public function test_a_shop_s_own_market_grant_counts_the_shop_apart_from_its_staff(): void
    {
        (require database_path('migrations/2026_12_10_100000_create_seller_market_scopes_table.php'))->up();
        config(['gcc.seller.market_scopes' => true]);
        DB::table(SellerMarketScope::TABLE)->insert([
            ['seller_id' => 10, 'staff_id' => SellerMarketScope::OWNER_STAFF_ID, 'country' => 'SA', 'created_at' => now(), 'updated_at' => now()],
            ['seller_id' => 10, 'staff_id' => 55, 'country' => 'SA', 'created_at' => now(), 'updated_at' => now()],
            ['seller_id' => 11, 'staff_id' => SellerMarketScope::OWNER_STAFF_ID, 'country' => 'KW', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $saudi = $this->ask('sellers', '?market=SA')->json('data.allowed_staff.seller');

        $this->assertSame(['recorded' => true, 'enforced' => true, 'shops_granted_this_market' => 1, 'staff_granted_this_market' => 1, 'reason' => null], $saudi);
        $this->assertSame(1, $this->ask('sellers', '?market=KW')->json('data.allowed_staff.seller.shops_granted_this_market'));
        $this->assertSame(0, $this->ask('sellers', '?market=QA')->json('data.allowed_staff.seller.shops_granted_this_market'));
    }

    public function test_the_biggest_holding_is_the_first_row_and_the_pages_walk_the_shops_once(): void
    {
        for ($seller = 20; $seller < 50; $seller++) {
            DB::table('sellers')->insert(['id' => $seller, 'f_name' => 'Shop ' . $seller, 'status' => 'approved', 'stock_limit' => 0, 'created_at' => now(), 'updated_at' => now()]);
            // Shop 20 holds one product, 21 holds two, and so on: the list must come back with the largest first.
            for ($held = 0; $held <= $seller - 20; $held++) {
                $this->product(id: $seller * 100 + $held, country: 'QA', stock: 3, sellerId: $seller);
            }
        }
        $walked = [];

        for ($page = 1; $page <= 3; $page++) {
            $response = $this->ask('sellers', '?market=QA&per_page=25&page=' . $page);
            $walked = array_merge($walked, (array) $response->json('data.sellers'));

            $this->assertSame($page < 2, $response->json('meta.has_more'), "page {$page} says whether there is another");
        }

        $ids = array_column($walked, 'seller_id');
        $this->assertCount(30, $ids, 'thirty shops, each once');
        $this->assertSame($ids, array_values(array_unique($ids)), 'no shop is on two pages');
        $this->assertSame(49, $ids[0], 'the shop holding most of the market is the first row');
        for ($at = 1; $at < count($walked); $at++) {
            $this->assertTrue(
                [-$walked[$at]['live_products'], $walked[$at]['seller_id']] > [-$walked[$at - 1]['live_products'], $walked[$at - 1]['seller_id']],
                "shop {$walked[$at]['seller_id']} is after {$walked[$at - 1]['seller_id']} in the walk, so it must hold less or be higher-numbered",
            );
        }
    }

    // ---- logistics --------------------------------------------------------------------------------------------------------------------

    public function test_whether_a_market_can_be_quoted_a_delivery_charge_is_the_selling_gate_s_own_verdict(): void
    {
        $response = $this->ask('logistics', '?market=SA');

        $response->assertOk();
        $this->assertSame([
            'methods_kept_per_market' => false,
            'has_methods_of_its_own' => null,
            'can_quote_a_delivery_charge' => true,
            'reason' => app(StorefrontShippingReadiness::class)->reasonFor('SA'),
            'asked_before_a_market_may_sell' => false,
        ], $response->json('data.delivery'));
        $this->assertSame('SA', $response->json('data.market'));
    }

    public function test_an_installation_that_records_no_fulfilment_source_says_nothing_rather_than_claiming_the_market_ships_in_house(): void
    {
        $this->assertNull($this->ask('logistics', '?market=SA')->json('data.fulfillment_sources'));
    }

    public function test_where_the_market_s_stock_would_ship_from_is_the_products_own_answer_and_a_forgotten_carrier_is_shown_as_unknown(): void
    {
        $this->recordFulfillmentSources();
        DB::table('products')->where('id', 5)->update(['fulfillment_provider' => 'a-carrier-nobody-configured']);

        $sources = $this->ask('logistics', '?market=SA')->json('data.fulfillment_sources');

        $this->assertSame(['in_house' => 5, 'unknown' => 1], $sources, 'five of the market ship in house and one names a carrier this installation has forgotten');
        $this->assertSame(
            ['unknown'],
            array_values(array_unique(array_column(array_filter(
                (array) $this->getJson(self::PREFIX . '/products?market=SA&per_page=50', $this->bearer($this->ownerToken()))->json('data.products'),
                static fn (array $product): bool => $product['id'] === 5,
            ), 'fulfillment_source'))),
            'the products list reads the same row the same way',
        );
    }

    // ---- configuration ----------------------------------------------------------------------------------------------------------------

    public function test_a_market_s_settings_and_activation_state_are_the_configuration_s_and_the_lifecycle_s_own(): void
    {
        $response = $this->ask('configuration', '?market=SA');

        $response->assertOk();
        $settings = $response->json('data.settings');
        $this->assertSame(['sa', 'SAR', true, false], [$settings['path'], $settings['currency'], $settings['active'], $settings['storefronts_enabled']]);
        $this->assertSame('active', $settings['lifecycle']['state'], 'the default storefront is active until a record says otherwise');
        $this->assertTrue($settings['lifecycle']['implicit'], 'and it says so: nothing was recorded for it');

        $emirati = $this->ask('configuration', '?market=AE')->json('data.settings');
        $this->assertSame(['ae', 'AED', false], [$emirati['path'], $emirati['currency'], $emirati['active']]);
        $this->assertSame('draft', $emirati['lifecycle']['state'], 'a market nobody activated is a draft, not Saudi');
    }

    public function test_the_operator_who_changed_a_market_s_state_and_the_message_written_for_its_shoppers_are_not_in_the_answer(): void
    {
        $body = strtolower((string) $this->ask('configuration', '?market=SA')->getContent());

        foreach (['changed_by', 'message', 'customer_message'] as $absent) {
            $this->assertStringNotContainsString($absent, $body, 'a configuration read names no person and repeats nothing written for shoppers');
        }
    }

    public function test_a_campaign_table_that_carries_no_market_says_so_and_a_market_s_own_coupons_are_counted_when_it_does(): void
    {
        $this->assertSame(
            ['recorded' => false, 'kept_per_market' => false, 'coupons_of_this_market' => null, 'reason' => PlatformMarketConfiguration::NOT_RECORDED],
            $this->ask('configuration', '?market=SA')->json('data.campaigns'),
        );

        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('title')->nullable();
        });
        $this->app->forgetScopedInstances();
        app(StorefrontMarketRows::class)->forget();
        $this->assertSame(
            ['recorded' => true, 'kept_per_market' => false, 'coupons_of_this_market' => null, 'reason' => PlatformMarketConfiguration::ONE_SET_FOR_THE_PLATFORM],
            $this->ask('configuration', '?market=SA')->json('data.campaigns'),
        );

        Schema::table('coupons', fn (Blueprint $table) => $table->string(StorefrontMarketRows::COLUMN, 2)->nullable());
        DB::table('coupons')->insert([
            ['title' => 'Saudi one', StorefrontMarketRows::COLUMN => 'SA'],
            ['title' => 'Saudi two', StorefrontMarketRows::COLUMN => 'SA'],
            ['title' => 'Kuwaiti', StorefrontMarketRows::COLUMN => 'KW'],
            // A coupon with no market is the DEFAULT storefront's, and is counted for no market's own total.
            ['title' => 'Of the platform', StorefrontMarketRows::COLUMN => null],
        ]);
        $this->app->forgetScopedInstances();
        app(StorefrontMarketRows::class)->forget();

        $this->assertSame(
            ['recorded' => true, 'kept_per_market' => true, 'coupons_of_this_market' => 2, 'reason' => null],
            $this->ask('configuration', '?market=SA')->json('data.campaigns'),
        );
        $this->assertSame(1, $this->ask('configuration', '?market=KW')->json('data.campaigns.coupons_of_this_market'));
        $this->assertSame(0, $this->ask('configuration', '?market=QA')->json('data.campaigns.coupons_of_this_market'));
    }

    public function test_the_legal_and_theme_verdicts_are_the_gates_own_and_say_how_many_texts_a_market_needs(): void
    {
        config([
            'gcc.storefronts.legal.required_documents' => ['terms', 'privacy'],
            'gcc.storefronts.legal.required_locales' => ['en', 'ar'],
            'gcc.storefronts.legal.grandfathered' => ['SA'],
        ]);

        $saudi = $this->ask('configuration', '?market=SA')->json('data.policies');
        $emirati = $this->ask('configuration', '?market=AE')->json('data.policies');

        $this->assertSame([true, true, 4], [$saudi['legal_ready'], $saudi['grandfathered'], $saudi['required_documents']], 'a grandfathered market keeps the texts it has always had');
        $this->assertSame([false, false, 4], [$emirati['legal_ready'], $emirati['grandfathered'], $emirati['required_documents']], 'and a market that is not grandfathered needs its four');

        $gate = app(StorefrontThemeReadiness::class);
        $this->assertSame(
            ['ready' => $gate->isReady('SA'), 'reason' => $gate->reasonFor('SA'), 'asked_before_a_market_may_sell' => false],
            $this->ask('configuration', '?market=SA')->json('data.theme'),
        );
    }

    public function test_customer_service_is_said_not_to_be_kept_per_market_which_is_a_fact_and_not_an_omission(): void
    {
        $this->assertSame(
            ['recorded' => false, 'reason' => PlatformMarketConfiguration::SUPPORT_IS_NOT_PER_MARKET],
            $this->ask('configuration', '?market=SA')->json('data.customer_service'),
        );
    }

    public function test_an_installation_with_no_channel_accounts_says_so_for_both_integrations(): void
    {
        $this->assertFalse(Schema::hasTable('sales_channel_accounts'));

        $integrations = $this->ask('configuration', '?market=SA')->json('data.integrations');

        $this->assertSame(
            ['recorded' => false, 'kept_per_market' => false, 'accounts' => null, 'enabled_accounts' => null, 'reason' => PlatformMarketConfiguration::NOT_RECORDED],
            $integrations['marketplace'],
        );
        $this->assertSame(
            ['recorded' => false, 'connected' => null, 'own_connection' => null, 'reason' => PlatformMarketConfiguration::NOT_RECORDED],
            $integrations['accounting'],
        );
    }

    public function test_a_marketplace_account_that_declares_another_market_is_not_counted_for_this_one(): void
    {
        $this->buildChannelAccounts();
        DB::table('sales_channel_accounts')->insert([
            ['channel' => 'trendyol', 'name' => 'Saudi, on', StorefrontMarketRows::COLUMN => 'SA', 'legal_entity_id' => null, 'enabled' => 1],
            ['channel' => 'noon', 'name' => 'Saudi, off', StorefrontMarketRows::COLUMN => 'SA', 'legal_entity_id' => null, 'enabled' => 0],
            ['channel' => 'noon', 'name' => 'Kuwaiti', StorefrontMarketRows::COLUMN => 'KW', 'legal_entity_id' => null, 'enabled' => 1],
        ]);

        $this->assertSame(
            ['recorded' => true, 'kept_per_market' => true, 'accounts' => 2, 'enabled_accounts' => 1, 'reason' => null],
            $this->ask('configuration', '?market=SA')->json('data.integrations.marketplace'),
            'an account that exists and is switched off is neither connected nor absent, so it is counted apart',
        );
        $this->assertSame(0, $this->ask('configuration', '?market=QA')->json('data.integrations.marketplace.accounts'));
    }

    public function test_the_books_a_market_s_figures_go_to_are_its_company_s_own_or_the_platform_wide_one_standing_in(): void
    {
        $this->buildChannelAccounts();
        DB::table('sales_channel_accounts')->insert([['channel' => 'odoo', 'name' => 'The platform\'s books', StorefrontMarketRows::COLUMN => null, 'legal_entity_id' => null, 'enabled' => 1]]);

        $this->assertSame(
            ['recorded' => true, 'connected' => true, 'own_connection' => false, 'reason' => null],
            $this->ask('configuration', '?market=SA')->json('data.integrations.accounting'),
            'a market with no company of its own recorded is served by the platform-wide connection, and the answer says it is not its own',
        );
    }

    // ---- the four rules, on all three -------------------------------------------------------------------------------------------------

    #[DataProvider('theThreeReads')]
    public function test_every_market_at_once_is_refused_the_way_the_orders_list_refuses_it(string $read): void
    {
        foreach (['', '?market=all', '?market=ALL'] as $query) {
            $response = $this->ask($read, $query);

            $response->assertStatus(422)->assertJsonPath('errors.0.code', 'one_market_only');
            $this->assertSame(
                $this->getJson(self::PREFIX . '/orders' . $query, $this->bearer($this->ownerToken()))->json('errors'),
                $response->json('errors'),
                'one answer for "every market at once", wherever it is asked for',
            );
        }
    }

    #[DataProvider('theThreeReads')]
    public function test_a_market_that_is_not_one_is_a_422_and_the_market_may_be_written_in_any_case(string $read): void
    {
        $refused = $this->ask($read, '?market=ZZ');
        $refused->assertStatus(422)->assertJsonPath('errors.0.code', 'invalid_market');
        $this->assertSame(['all', 'SA', 'AE', 'KW', 'QA', 'BH', 'OM'], $refused->json('errors.0.valid'));

        foreach (['sa', 'Sa', 'sA'] as $written) {
            $this->assertSame('SA', $this->ask($read, '?market=' . $written)->json('data.market'), $written);
        }
    }

    #[DataProvider('theThreeReads')]
    public function test_a_restricted_viewer_reads_their_own_market_and_is_refused_another(string $read): void
    {
        $token = $this->mintToken($this->platformAdmin(countries: ['KW'], grantOverrides: ['capabilities' => json_encode([self::READS[$read]])]));

        $this->ask($read, '?market=KW', $token)->assertOk();
        $this->ask($read, '?market=SA', $token)->assertStatus(403)->assertJsonPath('errors.0.code', 'market_not_allowed');
        $this->ask($read, '?market=sa', $token)->assertStatus(403);
    }

    #[DataProvider('theThreeReads')]
    public function test_the_staff_country_scope_narrows_this_read_as_it_narrows_the_others(string $read): void
    {
        $this->buildStaffCountryTable();
        $this->switchStaffScopes(on: true);
        $token = $this->mintToken($this->employeeWithGrant(
            grantCountries: ['SA', 'KW'],
            staffCountries: ['KW'],
            grantOverrides: ['capabilities' => json_encode([self::READS[$read]])],
        ));

        $this->ask($read, '?market=KW', $token)->assertOk();
        $this->ask($read, '?market=SA', $token)->assertStatus(403)->assertJsonPath('errors.0.code', 'market_not_allowed');
    }

    #[DataProvider('theThreeReads')]
    public function test_this_read_is_a_capability_a_grant_has_to_name(string $read): void
    {
        $capability = self::READS[$read];
        $this->assertContains($capability, PlatformAdminGrant::NOT_GIVEN_BY_DEFAULT);

        foreach ([$this->mintToken($this->platformAdmin()), $this->mintToken($this->platformAdmin(grantOverrides: ['capabilities' => json_encode(['overview'])]))] as $token) {
            $refused = $this->ask($read, '?market=SA', $token);

            $refused->assertStatus(403)->assertJsonPath('errors.0.code', 'capability_not_allowed');
            $this->assertSame($capability, $refused->json('errors.0.capability'), 'the refusal names the part of the API that is wanted');
        }

        $this->ask($read, '?market=SA', $this->mintToken($this->platformAdmin(grantOverrides: ['capabilities' => json_encode([$capability])])))->assertOk();
    }

    #[DataProvider('theThreeReads')]
    public function test_the_read_is_audited_with_the_market_that_was_asked_for_whether_it_is_answered_or_refused(string $read): void
    {
        $this->ask($read, '?market=KW')->assertOk();
        $answered = DB::table('platform_admin_audit_logs')->orderByDesc('id')->first();

        $this->assertSame([$read . '.view', 'KW'], [$answered->action, $answered->market]);

        $restricted = $this->mintToken($this->platformAdmin(countries: ['KW'], grantOverrides: ['capabilities' => json_encode([self::READS[$read]])]));
        $this->ask($read, '?market=SA', $restricted)->assertStatus(403);
        $refused = DB::table('platform_admin_audit_logs')->orderByDesc('id')->first();

        $this->assertSame([$read . '.view', 'SA'], [$refused->action, $refused->market], 'the trail says which market was asked for, which is the point of auditing a refusal');
    }

    public function test_a_page_of_shops_holds_at_most_fifty_and_a_page_that_is_not_a_page_is_the_default(): void
    {
        $this->assertSame(50, $this->ask('sellers', '?market=SA&per_page=500')->json('meta.per_page'), 'the ceiling is the ceiling, whatever was asked for');

        foreach (['0', '-1', 'two', '1.5'] as $asked) {
            $nonsense = $this->ask('sellers', '?market=SA&page=' . $asked . '&per_page=' . $asked);

            $nonsense->assertOk();
            $this->assertSame(['page' => 1, 'per_page' => 25], array_intersect_key((array) $nonsense->json('meta'), ['page' => 0, 'per_page' => 0]), "[{$asked}]");
        }
    }

    public function test_the_two_state_reads_carry_no_page_at_all_because_they_are_not_lists(): void
    {
        foreach (['logistics', 'configuration'] as $state) {
            $this->assertNull($this->ask($state, '?market=SA')->json('meta'), $state . ' answers a state, so there is no page to report');
        }
    }

    public function test_one_page_of_shops_is_two_statements_over_the_market_and_neither_is_per_row(): void
    {
        for ($seller = 20; $seller < 40; $seller++) {
            DB::table('sellers')->insert(['id' => $seller, 'f_name' => 'Shop ' . $seller, 'status' => 'approved', 'stock_limit' => 0, 'created_at' => now(), 'updated_at' => now()]);
            $this->product(id: $seller * 100, country: 'SA', stock: 3, sellerId: $seller);
        }

        $this->ask('sellers', '?market=SA')->assertOk();
        $this->app->forgetScopedInstances();
        $statements = $this->withoutAuditTrail($this->withoutSchemaChecks($this->statementsRunBy(fn () => $this->ask('sellers', '?market=SA')->assertOk())));
        // The page's own bound, as the other lists measure it: the authentication reads rows of its own with `limit 1`.
        $pages = array_values(array_filter($statements, static fn (string $sql): bool => str_contains($sql, 'limit 26')));
        $counts = array_values(array_filter($statements, static fn (string $sql): bool => str_contains($sql, 'count(') && str_contains($sql, 'storefront_country')));

        $this->assertCount(1, $pages, 'a page of shops is one statement: ' . implode(' | ', $statements));
        $this->assertStringContainsString('storefront_country', $pages[0], 'and it is bounded by the market');
        $this->assertCount(1, $counts, "and the platform's own products are one more, not one per shop: " . implode(' | ', $statements));
    }

    /** @return array<string, array{0: string}> */
    public static function theThreeReads(): array
    {
        return ['sellers' => ['sellers'], 'logistics' => ['logistics'], 'configuration' => ['configuration']];
    }

    private function ask(string $read, string $query = '', ?string $token = null): TestResponse
    {
        return $this->getJson(self::PREFIX . '/' . $read . $query, $this->bearer($token ?? $this->ownerToken()));
    }

    /** The column that says where a product ships from, added by its own migration, so that a world without it can be told apart. */
    private function recordFulfillmentSources(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->string(ProductSource::COLUMN)->nullable());
        FulfillmentSchema::flush();
    }

    /** The columns of a channel account this read touches: its channel, the market it declares, the company whose books it is and its switch. */
    private function buildChannelAccounts(): void
    {
        Schema::create('sales_channel_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('channel');
            $table->string('name')->nullable();
            $table->string(StorefrontMarketRows::COLUMN, 2)->nullable();
            $table->unsignedBigInteger('legal_entity_id')->nullable();
            $table->boolean('enabled')->default(false);
            $table->timestamps();
        });
        $this->app->forgetScopedInstances();
        app(StorefrontMarketRows::class)->forget();
    }

    /** The platform owner, with every capability: none of the three is one a grant holds by default. */
    private function ownerToken(): string
    {
        return $this->owner ??= $this->mintToken($this->platformAdminWithEveryCapability());
    }
}
