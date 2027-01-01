<?php

namespace Tests\Feature\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use ReflectionClassConstant;
use RuntimeException;
use Tests\Support\BuildsAddressSchema;
use Tests\Support\BuildsApiAddressSchema;
use Tests\Support\BuildsApiConfigWorld;
use Tests\Support\BuildsAuditLogTable;
use Tests\Support\BuildsGuestUsersTable;
use Tests\Support\BuildsNotificationsTable;
use Tests\Support\BuildsPlatformAdminWorld;
use Tests\Support\BuildsReturnDumpTables;
use Tests\Support\BuildsSellerLedgerWorld;
use Tests\Support\BuildsSellerWithdrawSchema;
use Tests\Support\BuildsSeoRedirectRules;
use Tests\Support\BuildsThemeWorld;
use Tests\Support\BuildsWalletAndVendorLedgerSchema;
use Tests\Support\CapturesTableState;
use Tests\Support\EmptiesTheWholeDatabase;
use Tests\TestCase;

/**
 * Every migration of this programme that changes a table the INSTALLATION owns applies, rolls back to what stood before it and applies again,
 * with rows in the tables (axis-M: "the database can be rolled back").
 *
 * {@see EveryNewTableAppliesAndRollsBackTest} walks the migrations that make a table and {@see EveryColumnAddedToOurOwnTablesRollsBackTest}
 * those that alter a table this programme made. What neither can run is an ALTER of `orders` or `products`: the tables came with the
 * installation dump, which this repository does not hold. The builders under tests/Support draw those tables for the rest of the suite, and
 * the tables the platform's own migrations make are made by them, so that is where these migrations are walked. The proof has the builders'
 * limit: the columns are inferred, and the rows are one per table.
 *
 * **What a migration does decides, not what it is called.** One that makes a table is run here too, in its place in the order, and is held to
 * the same rules when it also changes a table that was already standing: the first walk has no such table, so that half is skipped there.
 *
 * **Nothing has to be entered here for a new migration to be walked.** The set is what is left of `database/migrations` after the second
 * walk's own registers and the two below, so one that is dated tomorrow is applied, compared and rolled back by the next run. It fails by
 * name when the table it alters is not in this world, and when its `down()` can refuse and no line says what it refuses for.
 *
 * **The two registers below can only shrink.** `ROLLED_BACK_ELSEWHERE` names the test that rolls a migration back in the world of its own
 * feature, and that test is read; one that only sees a `down()` refuse is no such test, and its migration is walked here. `HAS_NO_WAY_BACK`
 * holds the migrations whose `down()` is empty on purpose, and each is run here to show that it leaves the database as it found it. The
 * counts are pinned, so neither becomes the way to file a new migration.
 */
class EveryColumnAddedToTheInstallationsTablesRollsBackTest extends TestCase
{
    use BuildsAddressSchema;
    use BuildsApiAddressSchema;
    use BuildsApiConfigWorld;
    use BuildsAuditLogTable;
    use BuildsGuestUsersTable;
    use BuildsNotificationsTable;
    use BuildsPlatformAdminWorld;
    use BuildsReturnDumpTables;
    use BuildsSellerLedgerWorld;
    use BuildsSellerWithdrawSchema;
    use BuildsSeoRedirectRules;
    use BuildsThemeWorld;
    use BuildsWalletAndVendorLedgerSchema;
    use CapturesTableState;
    use EmptiesTheWholeDatabase;

    /** The programme's first migration; what is dated before it is the platform's own. */
    private const THE_PROGRAMME_STARTS_AT = '2026_11_05_100000';

    /** @var array<string, string> migration => the test, under tests/, whose down() of it goes through in the world of its own feature */
    private const ROLLED_BACK_ELSEWHERE = [
        '2026_11_05_100100_add_fulfillment_provider_to_products_table' => 'Feature/Fulfillment/MigrationsTest.php',
        '2026_11_07_100100_add_unified_address_columns_to_shipping_addresses_table' => 'Feature/Address/AddressDataLayerTest.php',
        '2026_11_25_100000_add_storefront_country_to_products' => 'Feature/Storefront/StorefrontCatalogTest.php',
        '2026_11_26_100000_add_storefront_snapshot_to_orders_table' => 'Feature/Storefront/OrderStorefrontSnapshotTest.php',
        '2026_11_27_100000_add_order_currency_to_order_money_rows' => 'Feature/Storefront/OrderMoneyRowCurrencyTest.php',
        '2026_11_27_100100_add_legal_entity_to_orders_table' => 'Feature/Storefront/LegalEntityRegistryTest.php',
        '2026_11_27_100200_add_legal_entity_to_products_table' => 'Feature/Storefront/ProductLegalEntityTest.php',
        '2026_12_01_100000_add_storefront_country_to_coupons_table' => 'Feature/Storefront/CouponStorefrontMigrationTest.php',
        '2026_12_03_100000_add_order_money_to_refund_tables' => 'Feature/Storefront/RefundOrderMoneyTest.php',
        '2026_12_04_100000_add_payment_account_to_refund_tables' => 'Feature/Storefront/RefundPaymentAccountRecordTest.php',
        '2026_12_04_100000_add_storefront_country_to_themes_table' => 'Feature/Storefront/StorefrontThemeMigrationTest.php',
        '2026_12_05_100000_add_attribution_to_wallet_and_loyalty_ledgers' => 'Feature/Loyalty/APointsConversionNamesItsCounterpartTest.php',
        '2026_12_05_100000_add_original_payment_to_refund_transactions_table' => 'Feature/Storefront/RefundPayoutTest.php',
        '2026_12_12_100000_add_country_unique_codes_to_products' => 'Feature/Catalog/ProductCodeIndexTest.php',
        '2026_12_22_100000_add_storefront_country_to_shipping_methods' => 'Feature/Storefront/ShippingMethodStorefrontTest.php',
        '2027_01_11_100000_add_storefront_to_email_templates_table' => 'Feature/Notifications/AMarketsOwnEmailTemplateTest.php',
        '2027_02_09_100000_add_storefront_country_to_robots_meta_contents_table' => 'Feature/Storefront/ThePageMetaBelongsToOneMarketTest.php',
        '2027_02_21_113700_add_canonical_phone_to_users_table'
            => 'Feature/Migrations/TheTwoCustomerColumnsAreAddedOnceAndKeptWhileTheyHoldSomethingTest.php',
        '2027_02_21_113800_add_the_adding_shop_to_users_table'
            => 'Feature/Migrations/TheTwoCustomerColumnsAreAddedOnceAndKeptWhileTheyHoldSomethingTest.php',
        '2027_03_01_100000_add_invoice_series_unique_key_to_legal_entities_table' => 'Feature/Storefront/OneInvoiceSeriesPerCompanyTest.php',
        '2027_03_28_100000_find_the_products_of_a_market' => 'Feature/Performance/TheProductsOfAMarketAreFoundByItTest.php',
        '2027_03_31_120000_keep_the_sign_ins_of_the_apps_as_digests' => 'Feature/Security/TheSignInOfAnAppIsKeptAsADigestTest.php',
        '2027_04_03_100000_carry_three_decimals_on_purchase_orders' => 'Feature/Inventory/WhatTheGoodsCostComesWithThemTest.php',
        '2027_05_05_100000_lead_the_old_address_of_a_category_to_its_page' => 'Feature/Storefront/ARenamedPageIsFoundAtItsOldAddressTest.php',
        '2027_05_05_100000_mend_two_openings_of_the_ready_made_themes' => 'Feature/Theme/AShopsOwnCopyOfAReadyThemeIsMendedTest.php',
    ];

    /** @var array<string, string> migration => why its down() gives nothing back */
    private const HAS_NO_WAY_BACK = [
        '2026_11_06_100000_widen_order_details_delivery_status_for_fulfillment' => 'narrowing the column again would cut off a status in use',
        '2026_11_06_100100_widen_order_details_variation_for_fulfillment' => 'a varchar(255) again would cut off options in use',
        '2026_11_26_100000_purge_customer_and_delivery_man_reset_proofs' => 'the rows were codes in flight, which had to stop working',
        '2026_11_26_100100_purge_seller_reset_proofs' => 'the rows were codes in flight, which had to stop working',
        '2026_11_26_100200_clear_seller_remember_tokens' => 'the tokens were credentials that had to stop working',
        '2026_11_30_120000_widen_orders_transaction_ref' => 'narrowing the column again would cut off payment references',
        '2027_03_25_100000_let_four_amounts_reach_a_million' => 'the narrow columns would cut every amount that needed the room',
        '2027_03_26_100000_keep_one_page_of_each_platform_policy' => 'the copies it takes away were empty or the same as the page that stays',
        '2027_03_27_100000_let_two_empty_fields_be_empty_again' => 'refusing an empty field again would refuse rows already written',
        '2027_03_31_110000_keep_no_password_in_a_payment' => 'the passwords it takes out of old payments are not to come back',
        '2027_05_05_100100_write_down_what_the_wallet_gave_back_before' => 'it writes down what had happened; taking the lines away would lose it again',
        '2027_05_05_110000_let_every_shop_keep_the_barcode_of_an_article' => 'two shops may hold one barcode since, which the older index would refuse',
    ];

    /**
     * The migrations whose `down()` refuses while the column it would drop still says something, and one thing it can say.
     *
     * @var array<string, list<array{table: string, column: string, value: int|string}>>
     */
    private const REFUSES_WHILE_IT_IS_USED = [
        '2026_11_27_100300_add_legal_entity_to_vendor_ledger_entries_table' => [
            ['table' => 'vendor_ledger_entries', 'column' => 'legal_entity_id', 'value' => 1],
        ],
        '2026_12_05_120000_create_customer_market_balance_accounts' => [
            ['table' => 'wallet_transactions', 'column' => 'storefront_country', 'value' => 'KW'],
            ['table' => 'loyalty_point_transactions', 'column' => 'storefront_country', 'value' => 'KW'],
        ],
        '2026_12_21_100000_add_source_market_to_return_shipments' => [
            ['table' => 'return_shipments', 'column' => 'source_country', 'value' => 'KW'],
        ],
        '2026_12_22_100100_add_storefront_country_to_category_shipping_costs' => [
            ['table' => 'category_shipping_costs', 'column' => 'storefront_country', 'value' => 'KW'],
        ],
        '2026_12_26_100000_add_storefront_country_to_redirects_table' => [
            ['table' => 'redirects', 'column' => 'storefront_country', 'value' => 'KW'],
        ],
        '2026_12_29_100000_create_audit_logs_and_name_the_market_each_line_concerns' => [
            ['table' => 'audit_logs', 'column' => 'storefront_country', 'value' => 'KW'],
            ['table' => 'audit_logs', 'column' => 'legal_entity_id', 'value' => 1],
        ],
        '2027_01_10_100000_add_storefront_to_notification_messages_table' => [
            ['table' => 'notification_messages', 'column' => 'storefront_country', 'value' => 'KW'],
        ],
        '2027_01_21_100001_add_eligible_items_to_coupons_table' => [
            ['table' => 'coupons', 'column' => 'eligible_items', 'value' => '{"brand_ids":[1]}'],
        ],
        '2027_01_24_100001_add_company_and_currency_to_admin_wallets_table' => [
            ['table' => 'admin_wallets', 'column' => 'legal_entity_id', 'value' => 1],
            ['table' => 'admin_wallets', 'column' => 'currency_code', 'value' => 'KWD'],
        ],
        '2027_02_11_100000_add_storefront_country_to_error_logs_table' => [
            ['table' => 'error_logs', 'column' => 'storefront_country', 'value' => 'KW'],
        ],
        '2027_02_20_100000_add_market_and_assignee_to_support_tickets_table' => [
            ['table' => 'support_tickets', 'column' => 'storefront_country', 'value' => 'KW'],
            ['table' => 'support_tickets', 'column' => 'assigned_admin_id', 'value' => 1],
        ],
        '2027_02_21_100000_add_secret_hash_to_guest_users_table' => [
            ['table' => 'guest_users', 'column' => 'secret_hash', 'value' => 'a-digest'],
        ],
        '2027_03_02_101600_add_commission_given_back_to_refund_transactions_table' => [
            ['table' => 'refund_transactions', 'column' => 'commission_given_back', 'value' => 1],
        ],
        '2027_03_08_100200_add_currency_code_to_withdraw_requests_table' => [
            ['table' => 'withdraw_requests', 'column' => 'currency_code', 'value' => 'KWD'],
        ],
        '2027_03_09_110000_add_storefront_country_to_payment_requests_table' => [
            ['table' => 'payment_requests', 'column' => 'storefront_country', 'value' => 'KW'],
        ],
        '2027_03_14_100000_add_legal_entity_to_settlements_and_payouts' => [
            ['table' => 'vendor_settlements', 'column' => 'legal_entity_id', 'value' => 1],
            ['table' => 'vendor_payout_requests', 'column' => 'legal_entity_id', 'value' => 1],
        ],
        '2027_03_15_100000_let_a_shops_accounts_and_papers_name_their_market' => [
            ['table' => 'vendor_withdraw_method_infos', 'column' => 'country', 'value' => 'KW'],
            ['table' => 'seller_verification_documents', 'column' => 'country', 'value' => 'KW'],
            ['table' => 'vendor_bank_change_logs', 'column' => 'country', 'value' => 'KW'],
            ['table' => 'vendor_payout_requests', 'column' => 'country', 'value' => 'KW'],
        ],
        '2027_03_19_100000_let_a_points_row_name_its_currency' => [
            ['table' => 'loyalty_point_transactions', 'column' => 'currency_code', 'value' => 'KWD'],
        ],
        '2027_03_20_100000_let_the_settings_rows_of_a_shop_name_their_market' => [
            ['table' => 'offline_payment_methods', 'column' => 'storefront_country', 'value' => 'KW'],
            ['table' => 'withdrawal_methods', 'column' => 'storefront_country', 'value' => 'KW'],
            ['table' => 'add_fund_bonus_categories', 'column' => 'storefront_country', 'value' => 'KW'],
            ['table' => 'delivery_country_codes', 'column' => 'storefront_country', 'value' => 'KW'],
            ['table' => 'delivery_zip_codes', 'column' => 'storefront_country', 'value' => 'KW'],
            ['table' => 'analytic_scripts', 'column' => 'storefront_country', 'value' => 'KW'],
        ],
    ];

    private const BUILD_ITS_TABLE = 'build the table it alters (a builder in tests/Support, or TABLES_THE_PLATFORM_MIGRATES), or enter it in the '
        . 'second walk if the table is one this programme makes';

    /** The platform's own migrations that make a table one of ours alters, so that table is production's and not a drawing of it. */
    private const TABLES_THE_PLATFORM_MIGRATES = [
        '2016_06_01_000002_create_oauth_access_tokens_table',
        '2021_10_02_190207_create_cart_shippings_table',
        '2021_10_07_184442_create_phone_or_email_verifications_table',
        '2022_02_14_114359_create_refund_requests_table',
        '2022_02_15_121410_create_refund_transactions_table',
        '2022_03_13_121514_create_category_shipping_costs_table',
        '2022_04_06_020313_create_subscriptions_table',
        '2022_05_12_104247_create_wallet_transactions_table',
        '2022_05_14_063309_create_loyalty_point_transactions_table',
        '2022_10_18_130938_create_delivery_zip_codes_table',
        '2022_10_18_130956_create_delivery_country_codes_table',
        '2022_10_20_164712_create_delivery_man_transactions_table',
        '2023_02_02_113330_create_product_tag_table',
        '2023_04_17_095721_create_shop_followers_table',
        '2023_08_03_105256_create_offline_payment_methods_table',
        '2023_08_12_102355_create_add_fund_bonus_categories_table',
        '2023_10_07_182714_create_notification_messages_table',
        '2024_06_12_105137_create_error_logs_table',
        '2024_10_01_131352_create_restock_products_table',
        '2024_10_01_132315_create_restock_product_customers_table',
        '2024_11_04_162929_create_analytic_scripts_table',
        '2025_05_27_202411_create_vendor_withdraw_method_infos_table',
        '2025_07_24_104352_create_order_details_rewards_table',
        '2026_01_11_211839_create_order_edit_histories_table',
        '2026_01_22_153441_update_category_shipping_costs_table',
    ];

    protected function tearDown(): void
    {
        $this->emptyEveryTable();

        parent::tearDown();
    }

    /** Every migration left over is walked below, so what has to be held is that nothing slips into a register, or stays in one it has left. */
    public function test_a_migration_is_walked_here_unless_it_is_listed_by_name_with_its_reason(): void
    {
        $programme = $this->migrationsOfTheProgramme();
        $listed = [...array_keys(self::ROLLED_BACK_ELSEWHERE), ...array_keys(self::HAS_NO_WAY_BACK)];

        $this->assertGreaterThanOrEqual(140, count($programme), 'almost no migration was found, so the walk reads the wrong directory');
        $this->assertSame([], array_values(array_diff($listed, $programme)), 'a register names a migration that is not there');
        $this->assertSame([], array_values(array_intersect($listed, $this->walkedInOurOwnTables())), 'the second walk has it: one line is enough');
        $this->assertSame([], array_values(array_diff(array_keys(self::REFUSES_WHILE_IT_IS_USED), $this->walkedHere())));

        $this->assertLessThanOrEqual(25, count(self::ROLLED_BACK_ELSEWHERE), 'let the walk have the new migration instead of listing it');
        $this->assertLessThanOrEqual(12, count(self::HAS_NO_WAY_BACK), 'a migration with no way back is an owner\'s decision, not a line here');

        foreach (self::ROLLED_BACK_ELSEWHERE as $migration => $test) {
            $source = (string) @file_get_contents(base_path('tests/' . $test));

            $this->assertStringContainsString($migration, $source, "{$test} does not name {$migration} any more");
            $this->assertStringContainsString('->down()', $source, "{$test} rolls nothing back, so nothing does this for {$migration}");
        }
    }

    public function test_each_of_them_applies_rolls_back_to_what_stood_before_it_and_applies_again(): void
    {
        // A migration may write the moment it runs, and it is applied twice here: a second that passes in between is no difference.
        $this->freezeSecond();
        $this->buildTheInstallationsTables();
        $everything = $this->tablesOfThisDatabase();
        $atTheStart = $this->stateOf($everything);

        foreach ($this->walkedHere() as $name) {
            $tables = $this->tablesNamedIn($name, $everything);
            $migration = $this->migration($name);
            $before = $this->stateOf($tables);

            $migration->up();
            $after = $this->stateOf($tables);

            if ($before === $after && $this->makesATable($name)) {
                $this->assertItAltersNoTableThisWorldHasNotGot($name);

                continue;
            }

            $this->assertNotSame($before, $after, "{$name} changed no table of this world: " . self::BUILD_ITS_TABLE);
            $this->assertItIsWrittenDownWhatItRefusesFor($name);
            $this->assertNothingThatStoodWasChanged($before, $after, $name);

            $migration->down();
            $this->assertSame($before, $this->stateOf($tables), "{$name} did not roll back to what stood before it");

            $migration->up();
            $this->assertSame(
                $this->withoutTheRowsItWrote($after, $before),
                $this->withoutTheRowsItWrote($this->stateOf($tables), $before),
                "{$name} did not come back the same, so a release that was rolled back cannot go forward again",
            );
        }

        foreach (array_reverse($this->walkedHere()) as $name) {
            $this->migration($name)->down();
        }

        $keptOnPurpose = array_keys($this->registerOf(EveryNewTableAppliesAndRollsBackTest::class, 'KEPT_ON_PURPOSE'));
        $this->assertSame([], array_values(array_diff($this->tablesOfThisDatabase(), $everything, $keptOnPurpose)));
        $this->assertSame($atTheStart, $this->stateOf($everything), 'all of them rolled back, newest first, is not the database they started from');
    }

    public function test_a_way_back_that_would_lose_what_was_written_refuses_and_leaves_everything_as_it_was(): void
    {
        $this->buildTheInstallationsTables();
        $everything = $this->tablesOfThisDatabase();

        foreach (self::REFUSES_WHILE_IT_IS_USED as $name => $uses) {
            $migration = $this->migration($name);
            $before = $this->stateOf($everything);
            $migration->up();
            $unused = $this->stateOf($everything);

            foreach ($this->inEveryMarket(uses: $uses) as ['table' => $table, 'column' => $column, 'value' => $value]) {
                $this->assertGreaterThan(0, DB::table($table)->update([$column => $value]), "{$table} holds no row");
                $inUse = $this->stateOf($everything);

                $refusal = null;
                try {
                    $migration->down();
                } catch (RuntimeException $refused) {
                    $refusal = $refused->getMessage();
                }

                $this->assertNotNull($refusal, "{$name} dropped {$table}.{$column} while it said \"{$value}\"");
                $this->assertSame($inUse, $this->stateOf($everything), "{$name} refused and had already changed something");

                DB::table($table)->update([$column => null]);
                $this->assertSame($unused, $this->stateOf($everything));
            }

            $migration->down();
            $this->assertSame($before, $this->stateOf($everything), "{$name} does not roll back once nothing uses its column");
        }
    }

    /**
     * A use that names a market is asked of each of the five that are not the default one, so that a way back is refused for any of them (M2-V5).
     *
     * @param list<array{table: string, column: string, value: string}> $uses
     * @return list<array{table: string, column: string, value: string}>
     */
    private function inEveryMarket(array $uses): array
    {
        return array_merge(...array_map(static fn (array $use): array => array_map(
            static fn (string $value): array => ['value' => $value] + $use,
            $use['value'] === 'KW' ? ['AE', 'QA', 'KW', 'BH', 'OM'] : [$use['value']],
        ), $uses));
    }

    public function test_a_migration_with_no_way_back_leaves_the_database_as_it_is_when_it_is_rolled_back(): void
    {
        $this->buildTheInstallationsTables();

        foreach (array_keys(self::HAS_NO_WAY_BACK) as $name) {
            $migration = $this->migration($name);
            $migration->up();
            $applied = $this->stateOf($this->tablesOfThisDatabase());

            $migration->down();
            $this->assertSame($applied, $this->stateOf($this->tablesOfThisDatabase()), "{$name} is listed as having no way back and changed something");

            $migration->up();
            $this->assertSame($applied, $this->stateOf($this->tablesOfThisDatabase()), "{$name} cannot be applied again after its rollback");
        }
    }

    /** As `tests/Fixtures/whole-shop-structure.json` has it: no migration makes this table, and production has it without a unique key. */
    private function createTheTableOfProductFigures(): void
    {
        Schema::create('product_metrics', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('product_id');
            foreach (['sales_30d', 'views_30d', 'carted_30d', 'wishlist_count'] as $count) {
                $table->unsignedInteger($count)->default(0);
            }
            $table->decimal('rating', 4, 2)->default(0);
            $table->timestamp('computed_at')->nullable();
            $table->timestamps();
        });
    }

    /** The tables that came with the dump, as the rest of the suite draws them, and one row in each. */
    private function buildTheInstallationsTables(): void
    {
        $this->emptyEveryTable();
        $this->buildCoreSchema();

        foreach (self::TABLES_THE_PLATFORM_MIGRATES as $name) {
            $this->migration($name)->up();
        }

        $this->buildDailyOperationsTables();
        $this->createApiStoreTables();
        $this->buildApiConfigWorld();
        $this->createTheNotificationsTableOnce();
        $this->createLegacyAddressTables();
        $this->createSellerLedgerTables();
        $this->createThePayoutRequestsTable();
        $this->createTheBankChangeLogsTable();
        $this->createTheVerificationDocumentsTable();
        $this->createTheSettlementsTable(namesTheCompany: false);
        $this->createTheWithdrawalTables();
        $this->createReturnDumpTables(hasItsLaterColumns: false);
        $this->buildAuditLogTable();
        $this->createTheRedirectTableOfTheSeoScreens();
        $this->createGuestUsersTable(keepsSecrets: false);
        $this->buildThemeWorld(withCountryColumn: false);
        $this->createTheThemeAssetsTable();
        $this->createTheTableOfProductFigures();
        (require database_path('installation-tables/2026_08_09_700007_create_warehouses_table.php'))->up();
        (require database_path('installation-tables/2026_08_10_800020_create_delivery_syria_parcels_table.php'))->up();

        Schema::withoutForeignKeyConstraints(function (): void {
            foreach ($this->tablesOfThisDatabase() as $table) {
                if (DB::table($table)->doesntExist()) {
                    DB::table($table)->insert($this->aRowOf($table));
                }
            }
        });
    }

    /** @return array<string, int|float|string> a value in every column, so that a rollback which loses or moves one is seen */
    private function aRowOf(string $table): array
    {
        $row = [];

        foreach (Schema::getColumns($table) as $column) {
            if ($column['auto_increment']) {
                continue;
            }

            $type = strtolower($column['type']);
            $row[$column['name']] = match (true) {
                preg_match("/^enum\('([^']*)'/", $type, $first) === 1 => $first[1],
                str_contains($type, 'int') => 1,
                preg_match('/decimal|numeric|double|float|real/', $type) === 1 => 1.5,
                // MariaDB calls a json column longtext and still refuses what is not json, so a text says something both would take.
                str_contains($type, 'json'), str_contains($type, 'text') => '{}',
                str_contains($type, 'time') => '2026-11-01 10:00:00',
                str_contains($type, 'date') => '2026-11-01',
                default => 'ab',
            };
        }

        return $row;
    }

    /** @return list<string> every migration of this programme, in the order a release runs them */
    private function migrationsOfTheProgramme(): array
    {
        return collect(glob(database_path('migrations/*.php')) ?: [])
            ->map(static fn (string $path): string => basename($path, '.php'))
            ->filter(static fn (string $name): bool => $name >= self::THE_PROGRAMME_STARTS_AT)
            ->sort()
            ->values()
            ->all();
    }

    /** @return list<string> */
    private function walkedHere(): array
    {
        return array_values(array_diff(
            $this->migrationsOfTheProgramme(),
            $this->walkedInOurOwnTables(),
            array_keys(self::ROLLED_BACK_ELSEWHERE),
            array_keys(self::HAS_NO_WAY_BACK),
        ));
    }

    /** @return list<string> what the second walk rolls back, read from its registers so that no name is kept in two places */
    private function walkedInOurOwnTables(): array
    {
        $secondWalk = EveryColumnAddedToOurOwnTablesRollsBackTest::class;

        return array_map(
            static fn (string $file): string => basename($file, '.php'),
            [...$this->registerOf($secondWalk, 'REACHES_OUR_OWN_TABLES'), ...array_keys($this->registerOf($secondWalk, 'CHANGES_A_TYPE_NOT_A_COLUMN'))],
        );
    }

    /**
     * @param class-string $walk
     * @return array<int|string, string>
     */
    private function registerOf(string $walk, string $register): array
    {
        return (new ReflectionClassConstant($walk, $register))->getValue();
    }

    /** As the first walk decides it, so that what is let through here is what is walked there. */
    private function makesATable(string $name): bool
    {
        return str_contains($name, 'create_');
    }

    /** A migration skips a table that is not there, so one that makes a table and altered none here may have altered one this world lacks. */
    private function assertItAltersNoTableThisWorldHasNotGot(string $name): void
    {
        $source = $this->sourceOf($name);
        preg_match_all('/Schema::table\(\s*([^,]+),/', $source, $altered);

        foreach (array_unique($altered[1]) as $table) {
            if (str_starts_with($table, 'self::')) {
                preg_match('/const ' . substr($table, strlen('self::')) . "\s*=\s*('[^']+')/", $source, $constant);
                $table = $constant[1] ?? $table;
            }

            $this->assertTrue(
                Schema::hasTable(trim($table, "'\"")),
                "{$name} also alters {$table}, and changed no table that stood: " . self::BUILD_ITS_TABLE,
            );
        }
    }

    private function assertItIsWrittenDownWhatItRefusesFor(string $name): void
    {
        $this->assertSame(
            str_contains((string) strstr($this->sourceOf($name), 'function down('), 'throw new'),
            isset(self::REFUSES_WHILE_IT_IS_USED[$name]),
            "{$name}: REFUSES_WHILE_IT_IS_USED holds exactly the migrations whose down() can refuse, with what it refuses for",
        );
    }

    /** The platform's older migrations are named classes, and PHP takes a name once per process. */
    private function migration(string $name): Migration
    {
        $class = '\\' . Str::studly(implode('_', array_slice(explode('_', $name), 4)));

        if (class_exists($class, false)) {
            return new $class();
        }

        $migration = require database_path("migrations/{$name}.php");

        return $migration instanceof Migration ? $migration : new $class();
    }

    private function sourceOf(string $name): string
    {
        return (string) file_get_contents(database_path("migrations/{$name}.php"));
    }

    /**
     * The tables a migration names, so that each step reads those and not the whole database four times over. What it might do to one it does
     * not name is seen at the end, where every table is compared with the start. One that names none is held against all of them, unless it
     * makes a table: most of those touch nothing that stood, and the end is where one that does is seen.
     *
     * @param list<string> $everything
     * @return list<string>
     */
    private function tablesNamedIn(string $name, array $everything): array
    {
        $source = $this->sourceOf($name);
        $named = array_values(array_filter($everything, static fn (string $table): bool => preg_match("/['\"]{$table}['\"]/", $source) === 1));

        return $named === [] && !$this->makesATable($name) ? $everything : $named;
    }

    /**
     * @param array<string, array{columns: array<string, mixed>, indexes: array<string, mixed>, rows: list<array<string, mixed>>}> $before
     * @param array<string, array{columns: array<string, mixed>, indexes: array<string, mixed>, rows: list<array<string, mixed>>}> $after
     */
    private function assertNothingThatStoodWasChanged(array $before, array $after, string $name): void
    {
        foreach ($before as $table => $stood) {
            $this->assertSame(
                $stood['columns'],
                array_intersect_key($after[$table]['columns'], $stood['columns']),
                "{$name} changed a column of {$table} that was there before it",
            );
            $this->assertSame(
                $stood['indexes'],
                array_intersect_key($after[$table]['indexes'], $stood['indexes']),
                "{$name} changed an index of {$table} that was there before it",
            );

            $rows = array_column($after[$table]['rows'], null, 'id');
            foreach ($stood['rows'] as $row) {
                $this->assertSame($row, array_intersect_key($rows[$row['id']] ?? [], $row), "{$name} changed a row of {$table} that was there before it");
            }
        }
    }

    /**
     * A setting a migration writes is written again under a new id, so of the rows only those that stood before it are compared.
     *
     * @param array<string, array{rows: list<array<string, mixed>>}> $state
     * @param array<string, array{rows: list<array<string, mixed>>}> $before
     * @return array<string, array<string, mixed>>
     */
    private function withoutTheRowsItWrote(array $state, array $before): array
    {
        foreach ($state as $table => $facts) {
            $stood = array_column($before[$table]['rows'], 'id');
            $written = array_filter($facts['rows'], static fn (array $row): bool => !in_array($row['id'], $stood, true));

            $state[$table]['rows'] = array_values(array_diff_key($facts['rows'], $written));
            $state[$table]['rows it wrote'] = count($written);
        }

        return $state;
    }
}
