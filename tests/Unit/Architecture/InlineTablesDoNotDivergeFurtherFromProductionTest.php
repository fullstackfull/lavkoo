<?php

namespace Tests\Unit\Architecture;

use Tests\Support\ColumnTypeFidelity;
use Tests\TestCase;

/**
 * The tables a single test file builds inline may not drift FURTHER from production than they already have.
 *
 * ## Why a census rather than an inventory
 *
 * `HarnessColumnTypesMatchProductionTest` asks of the shared fixtures in `tests/Support`: does every column have
 * production's own type? Since 2026-12-05 the answer there is yes for every type the scanner reads, and its named
 * inventory is empty. Its docblock has always said what it does NOT read: the tables a test file builds inline, in its
 * own `Schema::create`, which carry exactly the same risk -- `products.meta_title` and `meta_description`, two of the
 * three mistakes that guard was written for, were inline.
 *
 * Measured on 2026-12-05 with that guard's own rules: **322 divergences over 119 files**, the largest single file
 * holding 40. An inventory naming each with its reason, as the shared guard does, would be 322 entries nobody reads,
 * and closing them is 119 files of work that cannot be one increment. So this one is a CENSUS: what each file diverges
 * by today, asserted file by file. A count that rises fails, a file that appears fails, and a file that is cleaned
 * must be taken out -- so the backlog can only shrink, and today's state cannot grow quietly while it does.
 *
 * ## What the 322 are, by what each would change
 *
 * The four sorts that could change what a test proves, rather than only how much room it has:
 *
 *  - **93 `unsignedBigInteger` where production declares a four-byte `integer`. CLOSED on 2026-12-14.** The fixture
 *    stores 2,147,483,648 where production refuses it, so a test written to prove a large id survives proves it of a
 *    column that is not there. This is the same group that was 65 declarations in the shared fixtures and was closed
 *    there, one of them carrying the note `// 2023_06_05_115153: an integer, not an unsignedBigInteger`. By 2026-12-14
 *    other passes had taken it to 88, over 28 files and 23 columns -- every one of them a foreign key or a reference
 *    (`stock_clearance_products.product_id` and `.setup_id` 8 each, `users.referred_by` 8,
 *    `digital_product_publishing_houses` 12 across its two columns) -- and all 88 now say `integer`. Thirteen of those
 *    files diverged in nothing else and left the census; fifteen rows came down.
 *
 *    Narrowing a fixture to match production cuts BOTH ways, and the direction matters. Both edges were put to a
 *    MariaDB 10.11 server by hand under `STRICT_ALL_TABLES`, not assumed: an `int(11)` takes 2,147,483,647 and refuses
 *    2,147,483,648 with `ERROR 1264 (22003) Out of range value for column 'product_id' at row 1`, while a
 *    `bigint(20) unsigned` takes that same value and refuses -7 with the identical error. So after the change the
 *    fixture refuses the id production refuses, and ACCEPTS the negative id production accepts, because production's
 *    `integer` is signed and the fixture's `unsignedBigInteger` was not. Measured before the change rather than hoped:
 *    no test in the 28 files inserts an id of ten digits or more, and none writes a negative one, so nothing in the
 *    tree depended on either edge. The 53 test files that build or inherit these tables were run with
 *    `DB_STRICT_TESTS=1` -- 1,376 tests, 7,971 assertions, 0 failures, 9 skipped -- on SQLite, not on the server: see
 *    the correction at the end of this docblock, and the real-engine figure there.
 *
 *    **What this does not do is fix production.** These 23 columns are four-byte signed references to parents whose own
 *    `id()` is an eight-byte unsigned `bigIncrements`, so a parent id above 2,147,483,647 cannot be stored in the child
 *    at all, and a real foreign-key constraint between the two could not be declared on MySQL. That is a shape the
 *    platform has carried since each table was created; no row is near the ceiling and nothing is broken today, so it
 *    is recorded here as measured and left to the owner, not altered -- changing those columns is a production
 *    migration, which this programme does not take on its own.
 *  - **34 `decimal` where production declares a `string`, 23 `unsignedBigInteger` where it declares a `string`, 7
 *    `integer` and 3 `double` likewise.** A strict server refuses the non-numeric value the varchar takes (1366) and a
 *    lenient one stores 0; the platform has both behaviours live, which is owner item 13's `carts.customer_id`.
 *  - **31 `text` and 1 `longText` where production declares `json`. CLOSED on 2026-12-14.** MySQL validates a `json`
 *    column and refuses what does not parse; a text takes anything, so a test could build a row production would
 *    reject. All 32 declarations now say `json`, over 20 files and 19 columns, the widest being
 *    `withdraw_requests.withdrawal_method_fields` (5 files), `chattings.attachment` and `reviews.attachment` (3 each).
 *    Eight of those files diverged in nothing else and left this census; twelve rows came down.
 *
 *    The 56 test files that build or inherit those tables were run with `DB_STRICT_TESTS=1` -- **1,122 tests, 9,305
 *    assertions, 0 failures** -- and that run was recorded here as MariaDB and **was not**: see the correction at the
 *    end of this docblock. MariaDB does declare a `json` column as `longtext ... CHECK (json_valid(...))` and does
 *    refuse a value that does not parse (`ERROR 4025`), which was checked by hand on the server itself and still
 *    stands; what did not stand was the suite run. All 137 files of the round's four groups were re-run on the real
 *    engine afterwards, this file's columns among them.
 *
 *    **The group costs more than room, and this is the one bullet with a defect behind it.** A `json` column does not
 *    keep an object's keys in the order they were written: MySQL 8 sorts them by length and then by value, while
 *    SQLite's `json` is TEXT and MariaDB's is a checked LONGTEXT, so both keep the bytes. An assertion that compares a
 *    decoded object to a literal therefore passes on two engines and fails on the third. That is the whole of round
 *    20's one CI red -- `SellerStatusAccessTest::test_an_approved_seller_signing_in_on_the_app_is_given_the_setup_guide`
 *    on `shops.setup_guide_app`, job 151756523708 of run 49318815231, where `'add_new_product' => 0` moved from second
 *    place to fourth. A test that reads one of these columns must sort the keys or name them one at a time; it may not
 *    assert a whole object in a written order.
 *  - **27 `integer` and 11 more where production declares `boolean` or `tinyInteger`, and 1 the other way. CLOSED on
 *    2026-12-14**, 42 declarations over 25 files: 27 `integer` -> `boolean`, 11 `integer` -> `tinyInteger`, 2
 *    `tinyInteger` -> `integer`, 1 `boolean` -> `integer`, 1 `unsignedInteger` -> `tinyInteger`. The widest columns
 *    were `admins.status` (9 sites), `notification_messages.status` (4) and the two clearance `is_active` (3 each).
 *    Nothing truncates -- a MySQL `boolean` IS a `TINYINT(1)` and holds 2, put to the server by hand: it takes 2 and
 *    127, refuses 128 and -129 with `ERROR 1264 (22003) Out of range value`, and takes -128 -- but a signed `int(11)`
 *    takes 128 where the production column will not, so a count proved against the old fixture was not proved against
 *    production. The columns in this group that count rather than flag (`users.login_hit_count`,
 *    `refund_requests.approved_count`, two `otp_hit_count`) are the ones that could have exceeded 127; the 54 files
 *    that build or inherit these tables were run with `DB_STRICT_TESTS=1` to find out -- 1,263 tests, 12,928
 *    assertions, 0 failures, 8 skipped -- on SQLite, not on the server (see the correction below); the real-engine run
 *    that answers the question is there. None of them writes a figure above 127.
 *  - **The five closeable stragglers, also closed on 2026-12-14**: `refund_statuses.change_by_id` (`string` ->
 *    `unsignedBigInteger`), `category_shipping_costs.category_id` at two sites (`unsignedBigInteger` ->
 *    `unsignedInteger`), `users.loyalty_point` (`integer` -> `decimal(40,20)`, the money migration's own precision) and
 *    `tags.visit_count` (`integer` -> `bigInteger ... unsigned`). Each was given the form the shared fixtures already
 *    use for the same column -- `BuildsStaffOrderWorld.php:46`, `BuildsApiConfigWorld.php:60`,
 *    `BuildsProductCatalog.php:513` -- so the two halves of the harness now say the same thing about them.
 *
 *    **The sixth straggler stays, and it is not a gap.** `tests/Feature/Address/AddressDataLayerTest.php:57` declares
 *    `shipping_addresses.city_id` as a `string` where production declares `unsignedBigInteger`, deliberately: that test
 *    first asserts the column does NOT exist, then builds a table on which another system has already added a `city_id`
 *    holding its own key (`['city' => 'Jeddah', 'city_id' => 'foreign-7']` in Arabic in the test), and proves the
 *    unified-address migration neither drops it nor rewrites it -- "a column the table already had is not ours to
 *    drop". Narrowing that fixture to production's type would delete the only test of that promise. A census row is a
 *    ceiling, not a target, and this is the shape of row that is right to keep: the divergence is the test's subject.
 *
 * The rest are width: 37 `text` where production has a `longText`, 22 `string` where it has a `text`, 17 `longText`
 * where it has a `text`, 5 `text` where it has a `string`, and six singletons. A fixture NARROWER than production
 * understates the platform -- a truncation then reads as a defect -- and a WIDER one accepts what production refuses.
 * **All four of those groups CLOSED on 2026-12-14**, 80 declarations over 49 files and 23 columns, each given
 * production's own width: 37 `text` -> `longText`, 22 `string` -> `text`, 16 `longText` -> `text` (one of the 17 had
 * already gone), 5 `text` -> `string`. The widest single columns were `sellers.auth_token` (12 sites, a `text` in
 * production declared `string` in the fixtures), `translations.value` (10) and `carts.variations` (4);
 * `withdraw_requests.transaction_note` appeared in two groups at once, declared `string` in one fixture and `longText`
 * in another while production says `text`. The worked example was again in the tree:
 * `StorefrontStopNotificationsTest.php:316` already declared `deliveryman_notifications.description` as production
 * does, `$table->string('description')`, while four sibling fixtures said `text`.
 *
 * What each width actually refuses was put to MariaDB 10.11 under `STRICT_ALL_TABLES` rather than assumed: a
 * `varchar(255)` takes 255 characters and refuses 256 with `ERROR 1406 (22001) Data too long for column 'v' at row 1`;
 * a `text` takes that and refuses 65,536 bytes with the same error; a `longtext` takes 65,536. So a fixture narrower
 * than production refuses a value the platform stores, and the test that wrote it reads as a defect in the platform
 * when it is a defect in the fixture. The two narrowing directions were the risk in this group -- narrowing a fixture
 * can refuse what a test already writes -- so the 73 files that build or inherit these tables were run with
 * `DB_STRICT_TESTS=1`: 1,394 tests, 12,604 assertions, 0 failures, 18 skipped, on SQLite rather than the server (the
 * correction below), where a `text` column takes any length at all. The real-engine run below is what actually
 * measures that no test writes a value too long for the column production gives it.
 *
 * ## What the 69 are today, by shape (measured 2026-12-14, after four groups closed in one round)
 *
 * Read from the scanner, not from the bullets above, which are the 2026-12-05 measurement and stay as history:
 *
 *      decimal <- string               34 (28 files)   double <- string               3 ( 3 files)
 *      unsignedBigInteger <- string    23 (19 files)   boolean <- string              1 ( 1 file )
 *      integer <- string                7 ( 2 files)   string <- unsignedBigInteger   1 ( 1 file )
 *
 * **68 of the 69 are one thing: a fixture that declares a NUMBER where production declares a `string`**, and the 69th
 * is the deliberate `city_id` row described above. That is as far as a session can take this census on its own. A
 * strict server refuses the non-numeric value a varchar takes (1366) while a lenient one stores 0; the platform has
 * both behaviours live and the question is owner item 13's `carts.customer_id`. Giving those 68 fixtures a numeric type
 * would make every one of those tests prove a shape the owner has not chosen, and giving production a numeric type is a
 * migration this programme does not take on its own -- so the row stays, the census stops here, and what is waiting is
 * a decision rather than an increment. 316 on 2026-12-05, 69 today.
 *
 * ## The correction: four runs of 2026-12-14 were recorded as MariaDB and ran on SQLite
 *
 * `phpunit.xml` pins the connection with `<server name="DB_CONNECTION" value="sqlite"/>`, and a `<server>` entry WINS
 * over the environment -- so `DB_CONNECTION=mysql ... ./vendor/bin/phpunit` runs on SQLite in memory, silently, and
 * says nothing about it. Four runs of this round's groups were made that way and written down as MariaDB. They were
 * real runs of real tests, and every figure above is the figure that run printed; what they could not prove is
 * anything about a TYPE, because SQLite has none to speak of -- a `json` is TEXT, an `int(11)` and a
 * `bigint unsigned` are both INTEGER, and a `varchar(255)` holds a megabyte. Measured, not inferred: a probe test
 * asking `DB::connection()->getDriverName()` answers `sqlite/:memory:` under that command and `mysql/pharmacy_testing`
 * under `-c phpunit.mysql.xml`.
 *
 * CI never had this bug. Every job that sets `DB_CONNECTION: mysql` passes `-c phpunit.mysql.xml` (the workflow says
 * why, in a comment beside the command), `EXPECT_DB_DRIVER=mysql` makes a job that fell back to SQLite fail instead of
 * skipping, and `CiEveryTestDirectoryRunsOnARealEngineTest` counts a job as a real-engine job only if its command
 * carries that flag. What was missing was anywhere a SESSION would read it, so `docs/gcc/tools/which_tests_name.php`
 * -- the local net every pass runs -- now prints the engine command beside the plain one and says that the plain one
 * is SQLite whatever `DB_CONNECTION` says.
 *
 * **The real-engine figure.** All 137 test files of this round's four groups, on MySQL under
 * `DB_STRICT_TESTS=1 EXPECT_DB_DRIVER=mysql ... -c phpunit.mysql.xml`: **3,212 tests, 24,684 assertions, 0 failures,
 * 11 skipped** (the 11 say so themselves: they build minimal tables that no real server keeps). That is the run that
 * proves the four groups, and the four figures above are left in place, marked, because a record that quietly swaps a
 * wrong number for a right one teaches the next session nothing.
 *
 * ## What it deliberately does not do
 *
 * It does not name a reason per file, because 322 reasons would be folklore within a round. It does not read date,
 * time or enum columns, which the scanner does not recognise -- the same stated gap the shared guard carries. And it
 * does not fix anything: the first closure of a file's entries belongs in its own increment, with the tests of that
 * file run on a real engine afterwards, exactly as the shared half was closed group by group.
 */
class InlineTablesDoNotDivergeFurtherFromProductionTest extends TestCase
{
    /** Everything under `tests` that is not a shared fixture. */
    private const TREE = 'tests';

    /** Floors, so a scan that has stopped reading fails rather than reporting a clean tree. */
    private const INLINE_DECLARATIONS_AT_LEAST = 6000;   // 6,226 today
    // 46 files diverge today. This floor was 100 until 2026-12-14, when four groups closed in one round: the `json`
    // group, then `unsignedBigInteger` (-> 95), then the four width groups (-> 71), then the boolean family and the
    // five closeable stragglers (-> 46). It is lowered to the measured count in the same pass that closes a group,
    // with the files named beside the rows, and never otherwise. It exists so rows that VANISH -- a scan that stopped
    // reading, a file renamed -- fail here instead of reporting a clean tree; the declaration floor above and
    // `test_the_census_names_no_file_that_agrees_with_production_now` catch the same thing from the other side, which
    // is why lowering this one in step is safe.
    private const FILES_WITH_A_DIVERGENCE_AT_LEAST = 46;

    /** The sum of the census below, asserted against it so the figures in the docblock cannot drift from the rows. */
    private const DIVERGENCES_TODAY = 69;   // 116 before the boolean family, 196 before the width groups, 284 before `unsignedBigInteger`, 316 before `json`

    /**
     * What each file that builds a table inline diverges from production by, measured 2026-12-05, largest first.
     *
     * A number here is a ceiling for that file, not a target: lower it when a file is cleaned, delete the row when it
     * reaches zero, and never raise one.
     *
     * @var array<string, int>
     */
    private const CENSUS = [
        'tests/Feature/Security/SellerProductOwnershipTest.php'                            => 13,
        'tests/Feature/Security/SellerApiPosOwnershipTest.php'                             => 3,
        'tests/Feature/Permissions/NonApprovedSellerCannotDecideRefundsThroughApiV2Test.php' => 1,
        'tests/Feature/Security/SellerApiOrderScopingTest.php'                             => 1,
        'tests/Feature/Permissions/OrderActionPermissionCharacterizationTest.php'          => 1,
        'tests/Feature/Referral/ReferralRewardCharacterizationTest.php'                    => 2,
        'tests/Feature/Security/SellerApiCatalogueOwnershipTest.php'                       => 1,
        'tests/Feature/Storefront/StorefrontByIdReadsTest.php'                             => 1,
        'tests/Feature/Wallet/WithdrawBoundaryCharacterizationTest.php'                    => 2,
        'tests/Feature/Security/SellerApiOrderEditProductsTest.php'                        => 3,
        'tests/Feature/Security/SocialLoginConfirmationTest.php'                           => 1,
        'tests/Feature/Wallet/VendorWithdrawClosePostTest.php'                             => 1,
        // Thirteen more rows left this census on 2026-12-14, with the `unsignedBigInteger` group: StorefrontStopBrowsingTest
        // (7), ReviewVisibilityTest (6), VendorOrderEditProductsTest (4), DigitalFilesAnswersTest (4), VendorPosOwnershipTest
        // (4), AdminRealTimeActivitiesTest (3), AnswerShapesTest (2), VendorPanelTestCase (1),
        // TheCustomerApiCarriesTheMarketingChoiceTest (1), CanonicalCustomerEmailTest (1), CanonicalCustomerPhoneTest (1),
        // CustomerAcrossStorefrontsTest (1) and StorefrontStopJourneyTest (1). Each diverged in nothing but a foreign key
        // production declares a plain signed `integer`, so each now agrees with production in every type the scanner reads.
        // Eight rows left this census on 2026-12-14, with the `json` group (below): ProductCopyToCountryTest (3),
        // CustomerOrderEditPayDueAmountTest (2), VendorShopOwnershipTest (2), ApiDuePaymentOwnershipTest (1),
        // ProviderAndAccountCountryTest (1), MarketMessagingAccountTest (1), SellerApiDeliveryManOwnershipTest (1) and
        // VendorCouponChatAndPosShopOwnershipTest (1). Each diverged from production in nothing but a column production
        // declares `json`, so each now agrees with it in every type the scanner reads.
        'tests/Feature/Security/SellerApiOrderOwnershipTest.php'                           => 1,
        'tests/Feature/Security/SellerApiPayoutOwnershipTest.php'                          => 1,
        'tests/Feature/Security/SellerApiV2ProductListTest.php'                            => 1,
        'tests/Feature/Storefront/AdminGalleryCopyFiguresTest.php'                         => 2,
        'tests/Feature/Storefront/SellerWorkContinuesWhileAMarketIsStoppedTest.php'        => 1,
        'tests/Feature/Storefront/StorefrontBannerTest.php'                                => 2,
        // StorefrontCartEdgesTest left this census on 2026-12-14: its three were the restock tables' two keys and
        // `customer_id`, declared `unsignedBigInteger` where production declares a four-byte `integer`. The four tables
        // it built inline are now `Tests\Support\BuildsTheRestockRequestTables`, in production's own types, and the
        // file builds no table of its own.
        // 4 -> 3 on 2026-12-13: the two-column `digital_product_variations` this file declared -- `id` and `product_id`, and
        // nothing a digital variation is made of -- is now the owner's seven.
        'tests/Feature/Checkout/OrderIdPickerTest.php'                                     => 1,
        'tests/Feature/Fulfillment/PilotServerCompatibilityTest.php'                       => 2,
        'tests/Feature/Security/VendorWithdrawOwnershipTest.php'                           => 1,
        'tests/Feature/Storefront/AdminProductCountryViewTest.php'                         => 1,
        'tests/Feature/Storefront/AdminProductMoneyTest.php'                               => 2,
        'tests/Feature/Storefront/ThemeCopyToMarketTest.php'                               => 2,
        'tests/Feature/Address/AddressDataLayerTest.php'                                   => 1,
        'tests/Feature/Catalogue/OnePriceWriteTouchesOneRowTest.php'                       => 1,
        'tests/Feature/Checkout/ExistingOrdersAreGivenTheirCurrencyTest.php'               => 1,
        'tests/Feature/Currency/TheDefaultCurrencyIsTheOperatorsTest.php'                  => 1,
        'tests/Feature/Loyalty/LoyaltyEarnedInTheOrdersMarketTest.php'                     => 1,
        'tests/Feature/Security/EmbeddedCustomerBalancesTest.php'                          => 1,
        'tests/Feature/Security/SellerApiSearchScopeTest.php'                              => 1,
        // The row this file had is gone on 2026-12-13: its three-column `digital_product_variations`, which declared no
        // timestamps at all, is now `DigitalProductVariationsTable::createOnceAndWiden()`, so the file declares the table
        // nowhere and diverges from production in nothing.
        'tests/Feature/StaffScope/StaffMoneyActionsTest.php'                               => 1,
        'tests/Feature/Storefront/CartThreeDecimalPriceTest.php'                           => 1,
        'tests/Feature/Storefront/CommissionKeepsItsCurrencysDecimalsTest.php'             => 1,
        'tests/Feature/Storefront/CustomerBalanceAnswersTest.php'                          => 1,
        'tests/Feature/Storefront/GatewayCurrencyPolicyTest.php'                           => 1,
        'tests/Feature/Storefront/OrderLegalEntitySnapshotTest.php'                        => 1,
        'tests/Feature/Storefront/OrderStorefrontSnapshotTest.php'                         => 1,
        'tests/Feature/Storefront/PriceTilesPerMarketTest.php'                             => 1,
        'tests/Feature/Storefront/RefundFromOriginalPaymentTest.php'                       => 1,
        'tests/Feature/Storefront/RefundPayoutTest.php'                                    => 1,
        'tests/Feature/Storefront/StorefrontCurrencyTest.php'                              => 1,
        'tests/Feature/Storefront/ThemeBannerWritesStayInsideTheMarketTest.php'            => 1,
        'tests/Feature/Storefront/ThemeBuilderWritesOnlyToADraftTest.php'                  => 1,
        'tests/Feature/Wallet/MarketAnswersFromItsAccountTest.php'                         => 1,
        'tests/Unit/Architecture/TheCountryMarkerChangesNoStockOrPriceTest.php'            => 1,
    ];

    public function test_the_scan_still_reads_the_inline_tables(): void
    {
        $this->assertGreaterThanOrEqual(self::INLINE_DECLARATIONS_AT_LEAST, count($this->inlineDeclarations()),
            'the scan of the inline tables reads fewer declarations than when this census was taken');
        $this->assertGreaterThanOrEqual(self::FILES_WITH_A_DIVERGENCE_AT_LEAST, count(self::CENSUS),
            'the census has lost rows without them being closed');
        $this->assertSame(self::DIVERGENCES_TODAY, array_sum(self::CENSUS),
            'the census rows no longer add up to the total this guard and its docblock quote');
    }

    public function test_no_file_diverges_from_production_more_than_its_census_row_allows(): void
    {
        $risen = [];
        foreach ($this->divergencesPerFile() as $file => $count) {
            $allowed = self::CENSUS[$file] ?? 0;
            if ($count > $allowed) {
                $risen[] = sprintf('%s: %d now, %d allowed', $file, $count, $allowed);
            }
        }

        $this->assertSame([], $risen,
            "these files build a table that disagrees with production about more columns than it used to. Give the "
            . "column production's own type; the census is a ceiling, never a target:\n  - " . implode("\n  - ", $risen));
    }

    public function test_the_census_names_no_file_that_agrees_with_production_now(): void
    {
        $live = $this->divergencesPerFile();
        $stale = [];
        foreach (self::CENSUS as $file => $count) {
            if (!isset($live[$file])) {
                $stale[] = $file . ' (census says ' . $count . ', the file has none)';
            } elseif ($live[$file] < $count) {
                $stale[] = $file . ' (census says ' . $count . ', the file has ' . $live[$file] . ')';
            }
        }

        $this->assertSame([], $stale,
            "these census rows are higher than the files they describe. Lower them, or delete the row, so the census "
            . "stays a measurement and the total stays true:\n  - " . implode("\n  - ", $stale));
    }

    /** @return array<string, int> */
    private function divergencesPerFile(): array
    {
        $perFile = [];
        foreach (ColumnTypeFidelity::divergencesIn(self::TREE, $this->isInline()) as $row) {
            $file = explode(':', $row['at'])[0];
            $perFile[$file] = ($perFile[$file] ?? 0) + 1;
        }

        return $perFile;
    }

    /** @return list<array<string, mixed>> */
    private function inlineDeclarations(): array
    {
        return array_values(array_filter(
            ColumnTypeFidelity::declarationsUnder(self::TREE),
            fn (array $declaration): bool => $declaration['form'] === 'blueprint' && ($this->isInline())($declaration['file']),
        ));
    }

    private function isInline(): callable
    {
        return static fn (string $file): bool => !str_starts_with($file, 'tests/Support/');
    }
}
