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
 *  - **93 `unsignedBigInteger` where production declares a four-byte `integer`.** The fixture stores 2,147,483,648
 *    where production refuses it, so a test written to prove a large id survives proves it of a column that is not
 *    there. This is the same group that was 65 declarations in the shared fixtures and was closed there.
 *  - **34 `decimal` where production declares a `string`, 23 `unsignedBigInteger` where it declares a `string`, 7
 *    `integer` and 3 `double` likewise.** A strict server refuses the non-numeric value the varchar takes (1366) and a
 *    lenient one stores 0; the platform has both behaviours live, which is owner item 13's `carts.customer_id`.
 *  - **31 `text` and 1 `longText` where production declares `json`. CLOSED on 2026-12-14.** MySQL validates a `json`
 *    column and refuses what does not parse; a text takes anything, so a test could build a row production would
 *    reject. All 32 declarations now say `json`, over 20 files and 19 columns, the widest being
 *    `withdraw_requests.withdrawal_method_fields` (5 files), `chattings.attachment` and `reviews.attachment` (3 each).
 *    Eight of those files diverged in nothing else and left this census; twelve rows came down.
 *
 *    The 56 test files that build or inherit those tables were then run against a MariaDB 10.11 server with
 *    `DB_STRICT_TESTS=1`, the engine CI's strict-mode jobs use: **1,122 tests, 9,305 assertions, 0 failures**. That is
 *    what makes the change a measurement rather than a type edit -- MariaDB declares a `json` column as
 *    `longtext ... CHECK (json_valid(...))` and refuses a value that does not parse (`ERROR 4025`, checked by hand on
 *    that same server), so every write those tests make into these columns is now known to be JSON.
 *
 *    **The group costs more than room, and this is the one bullet with a defect behind it.** A `json` column does not
 *    keep an object's keys in the order they were written: MySQL 8 sorts them by length and then by value, while
 *    SQLite's `json` is TEXT and MariaDB's is a checked LONGTEXT, so both keep the bytes. An assertion that compares a
 *    decoded object to a literal therefore passes on two engines and fails on the third. That is the whole of round
 *    20's one CI red -- `SellerStatusAccessTest::test_an_approved_seller_signing_in_on_the_app_is_given_the_setup_guide`
 *    on `shops.setup_guide_app`, job 151756523708 of run 49318815231, where `'add_new_product' => 0` moved from second
 *    place to fourth. A test that reads one of these columns must sort the keys or name them one at a time; it may not
 *    assert a whole object in a written order.
 *  - **27 `integer` and 11 more where production declares `boolean` or `tinyInteger`, and 1 the other way.** Nothing
 *    truncates -- a MySQL `boolean` IS a `TINYINT(1)` and holds 2 -- but signedness differs, so a refusal proved
 *    against one is not proved against the other.
 *
 * The rest are width: 37 `text` where production has a `longText`, 22 `string` where it has a `text`, 17 `longText`
 * where it has a `text`, 5 `text` where it has a `string`, and six singletons. A fixture NARROWER than production
 * understates the platform -- a truncation then reads as a defect -- and a WIDER one accepts what production refuses.
 *
 * ## What the 284 are today, by shape (measured 2026-12-14, after the `json` group closed)
 *
 * Read from the scanner, not from the bullets above, which are the 2026-12-05 measurement and stay as history:
 *
 *      unsignedBigInteger <- integer   88 (28 files)   string <- text                22 (19 files)
 *      text <- longText                37 (20 files)   longText <- text              16 (13 files)
 *      decimal <- string               34 (28 files)   integer <- tinyInteger        11 ( 5 files)
 *      integer <- boolean              27 (20 files)   integer <- string              7 ( 2 files)
 *      unsignedBigInteger <- string    23 (19 files)   text <- string                 5 ( 5 files)
 *
 * and eleven shapes of three or fewer: `double <- string` (3), `string <- unsignedBigInteger`,
 * `unsignedBigInteger <- unsignedInteger` and `tinyInteger <- integer` (2 each), then `boolean <- integer`,
 * `unsignedInteger <- tinyInteger`, `boolean <- string`, `integer <- decimal` and `integer <- bigInteger` (1 each).
 * `unsignedBigInteger <- integer` is the largest and the one that changes what a test can prove, so it is the group to
 * take next; it is also the one the shared fixtures closed first, which is a worked example to follow.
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
    private const FILES_WITH_A_DIVERGENCE_AT_LEAST = 100;

    /** The sum of the census below, asserted against it so the figures in the docblock cannot drift from the rows. */
    private const DIVERGENCES_TODAY = 284;   // 316 before the `json` group closed on 2026-12-14

    /**
     * What each file that builds a table inline diverges from production by, measured 2026-12-05, largest first.
     *
     * A number here is a ceiling for that file, not a target: lower it when a file is cleaned, delete the row when it
     * reaches zero, and never raise one.
     *
     * @var array<string, int>
     */
    private const CENSUS = [
        'tests/Feature/Security/SellerProductOwnershipTest.php'                            => 39,
        'tests/Feature/Security/SellerApiPosOwnershipTest.php'                             => 11,
        'tests/Feature/Security/SellerApiPromotionOwnershipTest.php'                       => 10,
        'tests/Feature/Storefront/OrderNotificationTestCase.php'                           => 6,
        'tests/Feature/Permissions/NonApprovedSellerCannotDecideRefundsThroughApiV2Test.php' => 8,
        'tests/Feature/Security/SellerApiOrderScopingTest.php'                             => 7,
        'tests/Feature/Security/StorefrontCacheFillTest.php'                               => 7,
        'tests/Feature/Storefront/StorefrontStopBrowsingTest.php'                          => 7,
        'tests/Feature/Storefront/StorefrontStopNotificationsTest.php'                     => 7,
        'tests/Feature/Permissions/OrderActionPermissionCharacterizationTest.php'          => 6,
        'tests/Feature/Referral/ReferralRewardCharacterizationTest.php'                    => 6,
        'tests/Feature/Security/ReviewVisibilityTest.php'                                  => 6,
        'tests/Feature/Security/SellerApiCatalogueOwnershipTest.php'                       => 6,
        'tests/Feature/Storefront/StorefrontByIdReadsTest.php'                             => 5,
        'tests/Feature/Storefront/StorefrontStopContinuityTest.php'                        => 3,
        'tests/Feature/Wallet/WithdrawBoundaryCharacterizationTest.php'                    => 5,
        'tests/Feature/Security/VendorOrderEditProductsTest.php'                           => 4,
        'tests/Feature/Security/DigitalFilesAnswersTest.php'                               => 4,
        'tests/Feature/Security/OneTimeCodesByAppModeTest.php'                             => 4,
        'tests/Feature/Security/SellerApiOrderEditProductsTest.php'                        => 4,
        'tests/Feature/Security/SocialLoginConfirmationTest.php'                           => 4,
        'tests/Feature/Security/VendorPanelTestCase.php'                                   => 1,
        'tests/Feature/Security/VendorPosOwnershipTest.php'                                => 4,
        'tests/Feature/Wallet/VendorWithdrawClosePostTest.php'                             => 3,
        // Eight rows left this census on 2026-12-14, with the `json` group (below): ProductCopyToCountryTest (3),
        // CustomerOrderEditPayDueAmountTest (2), VendorShopOwnershipTest (2), ApiDuePaymentOwnershipTest (1),
        // ProviderAndAccountCountryTest (1), MarketMessagingAccountTest (1), SellerApiDeliveryManOwnershipTest (1) and
        // VendorCouponChatAndPosShopOwnershipTest (1). Each diverged from production in nothing but a column production
        // declares `json`, so each now agrees with it in every type the scanner reads.
        'tests/Feature/Checkout/LegacySellerKeysKeepTheirMeaningTest.php'                  => 3,
        'tests/Feature/Notifications/BroadcastMarketTest.php'                              => 3,
        'tests/Feature/Security/AdminRealTimeActivitiesTest.php'                           => 3,
        'tests/Feature/Security/SellerApiOrderOwnershipTest.php'                           => 3,
        'tests/Feature/Security/SellerApiPayoutOwnershipTest.php'                          => 1,
        'tests/Feature/Security/SellerApiV2ProductListTest.php'                            => 3,
        'tests/Feature/Storefront/AdminGalleryCopyFiguresTest.php'                         => 3,
        'tests/Feature/Storefront/AdminStorefrontMenuTest.php'                             => 3,
        'tests/Feature/Storefront/SellerWorkContinuesWhileAMarketIsStoppedTest.php'        => 1,
        'tests/Feature/Storefront/StorefrontBannerTest.php'                                => 3,
        // StorefrontCartEdgesTest left this census on 2026-12-14: its three were the restock tables' two keys and
        // `customer_id`, declared `unsignedBigInteger` where production declares a four-byte `integer`. The four tables
        // it built inline are now `Tests\Support\BuildsTheRestockRequestTables`, in production's own types, and the
        // file builds no table of its own.
        // 4 -> 3 on 2026-12-13: the two-column `digital_product_variations` this file declared -- `id` and `product_id`, and
        // nothing a digital variation is made of -- is now the owner's seven.
        'tests/Feature/Storefront/StorefrontCartGuardTest.php'                             => 3,
        'tests/Feature/Blog/BlogPostVisibilityTest.php'                                    => 2,
        'tests/Feature/Checkout/OrderIdPickerTest.php'                                     => 2,
        'tests/Feature/Concurrency/RestockBudgetConcurrencyTest.php'                       => 2,
        'tests/Feature/CustomerApi/AnswerShapesTest.php'                                   => 2,
        'tests/Feature/Fulfillment/PilotServerCompatibilityTest.php'                       => 2,
        'tests/Feature/Notifications/PushBodyLanguageTest.php'                             => 2,
        'tests/Feature/Notifications/PushMarketTest.php'                                   => 2,
        'tests/Feature/Notifications/ThePushPayloadIsPinnedPerKeyAndUserTypeTest.php'      => 2,
        'tests/Feature/Security/ApiCustomerOrderOwnershipTest.php'                         => 2,
        'tests/Feature/Security/CustomerPasswordResetTestCase.php'                         => 2,
        'tests/Feature/Security/VendorWithdrawOwnershipTest.php'                           => 1,
        'tests/Feature/Security/WebCustomerOrderOwnershipTest.php'                         => 2,
        'tests/Feature/Storefront/AdminProductCountryViewTest.php'                         => 2,
        'tests/Feature/Storefront/AdminProductMoneyTest.php'                               => 2,
        'tests/Feature/Storefront/PlatformMaintenanceModeTest.php'                         => 2,
        'tests/Feature/Storefront/ThemeCopyToMarketTest.php'                               => 2,
        'tests/Feature/Address/AddressDataLayerTest.php'                                   => 1,
        'tests/Feature/Address/StorefrontTrackOrderTest.php'                               => 1,
        'tests/Feature/Address/TorodPiiTest.php'                                           => 1,
        'tests/Feature/Catalog/AttributeOptionValueScreenTest.php'                         => 1,
        'tests/Feature/Catalogue/OnePriceWriteTouchesOneRowTest.php'                       => 1,
        'tests/Feature/Checkout/ExistingOrdersAreGivenTheirCurrencyTest.php'               => 1,
        'tests/Feature/Checkout/GenerateOrderStockTest.php'                                => 1,
        'tests/Feature/Checkout/TheTillOfAStoppedMarketSellsNothingTest.php'               => 1,
        'tests/Feature/Currency/TheDefaultCurrencyIsTheOperatorsTest.php'                  => 1,
        'tests/Feature/Fulfillment/AProviderLineIsFrozenWhenTheOrderIsPlacedTest.php'      => 1,
        'tests/Feature/Fulfillment/CommandsTest.php'                                       => 1,
        'tests/Feature/Fulfillment/StagingSanitizationTest.php'                            => 1,
        'tests/Feature/Loyalty/LoyaltyEarnedInTheOrdersMarketTest.php'                     => 1,
        'tests/Feature/Marketing/CampaignMarketTest.php'                                   => 1,
        'tests/Feature/Marketing/CartMarketingMarketTest.php'                              => 1,
        'tests/Feature/Marketing/NewsletterMarketTest.php'                                 => 1,
        'tests/Feature/Marketing/TheCustomerApiCarriesTheMarketingChoiceTest.php'          => 1,
        'tests/Feature/MyFatoorah/CompanyAccountsOnTheAdminScreenTest.php'                 => 1,
        'tests/Feature/PlatformAdmin/PlatformSignInIsolationTest.php'                      => 1,
        'tests/Feature/Queue/TheSearchIndexRebuildReachesEveryMarketTest.php'              => 1,
        'tests/Feature/Queue/TheTwoListenersThatDeclareNoMarketAreAskedToProveItTest.php'  => 1,
        'tests/Feature/Security/CanonicalCustomerEmailTest.php'                            => 1,
        'tests/Feature/Security/CanonicalCustomerPhoneTest.php'                            => 1,
        'tests/Feature/Security/EmbeddedCustomerBalancesTest.php'                          => 1,
        'tests/Feature/Security/SellerApiSearchScopeTest.php'                              => 1,
        'tests/Feature/Security/SellerPasswordResetTest.php'                               => 1,
        'tests/Feature/Security/SellerProductFileNamesTest.php'                            => 1,
        'tests/Feature/Security/SellerPublicSerializationTest.php'                         => 1,
        // The row this file had is gone on 2026-12-13: its three-column `digital_product_variations`, which declared no
        // timestamps at all, is now `DigitalProductVariationsTable::createOnceAndWiden()`, so the file declares the table
        // nowhere and diverges from production in nothing.
        'tests/Feature/Security/VendorCategoryShippingCostOwnershipTest.php'               => 1,
        'tests/Feature/StaffScope/StaffMoneyActionsTest.php'                               => 1,
        'tests/Feature/Storefront/AMarketIsNotReadyWithoutACatalogueOrAThemeTest.php'      => 1,
        'tests/Feature/Storefront/AdminStorefrontScreenTestCase.php'                       => 1,
        'tests/Feature/Storefront/CartThreeDecimalPriceTest.php'                           => 1,
        'tests/Feature/Storefront/CommissionKeepsItsCurrencysDecimalsTest.php'             => 1,
        'tests/Feature/Storefront/CouponOwnershipTest.php'                                 => 1,
        'tests/Feature/Storefront/CrossBorderOwnershipTest.php'                            => 1,
        'tests/Feature/Storefront/CustomerAcrossStorefrontsTest.php'                       => 1,
        'tests/Feature/Storefront/CustomerBalanceAnswersTest.php'                          => 1,
        'tests/Feature/Storefront/CustomerTablesAreNotRewrittenTest.php'                   => 1,
        'tests/Feature/Storefront/GatewayCurrencyPolicyTest.php'                           => 1,
        'tests/Feature/Storefront/OrderLegalEntitySnapshotTest.php'                        => 1,
        'tests/Feature/Storefront/OrderStorefrontSnapshotTest.php'                         => 1,
        'tests/Feature/Storefront/PriceTilesPerMarketTest.php'                             => 1,
        'tests/Feature/Storefront/ProductDestinationPermissionScreenTest.php'              => 1,
        'tests/Feature/Storefront/RefundFromOriginalPaymentTest.php'                       => 1,
        'tests/Feature/Storefront/RefundPayoutTest.php'                                    => 1,
        'tests/Feature/Storefront/StorefrontCurrencyTest.php'                              => 1,
        'tests/Feature/Storefront/StorefrontStockIsolationTest.php'                        => 1,
        'tests/Feature/Storefront/StorefrontStopJourneyTest.php'                           => 1,
        'tests/Feature/Storefront/ThemeBannerWritesStayInsideTheMarketTest.php'            => 1,
        'tests/Feature/Storefront/ThemeBuilderWritesOnlyToADraftTest.php'                  => 1,
        'tests/Feature/Wallet/MarketAnswersFromItsAccountTest.php'                         => 1,
        'tests/Feature/Wallet/ReturnCreditTest.php'                                        => 1,
        'tests/Feature/Wallet/V3PosPaidAmountGuardTest.php'                                => 1,
        'tests/Feature/Wallet/WalletCurrencyConsistencyTest.php'                           => 1,
        'tests/Feature/Wallet/WalletDebitBoundaryCharacterizationTest.php'                 => 1,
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
