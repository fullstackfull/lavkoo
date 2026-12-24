<?php

namespace Tests\Unit\Architecture;

use Tests\Support\ColumnTypeFidelity;
use Tests\TestCase;

/**
 * No test fixture disagrees with production about whether a column may be EMPTY more than it already does.
 *
 * ## The dimension nothing read
 *
 * Four guards already compare the fixtures with the migrations, and between them they read a column's kind, its width
 * and a decimal's precision: `HarnessMoneyColumnsMatchProductionTest` and `HarnessColumnTypesMatchProductionTest` over
 * the shared fixtures, `InlineTablesDoNotDivergeFurtherFromProductionTest` over the tables a test file builds inline,
 * and `HarnessFixturesAgreeWhereProductionIsSilentTest` over the tables production declares nowhere. None of them read
 * NULLABILITY. `grep -n nullable` found it in neither scanner.
 *
 * That is not a theoretical gap. `a1353364` closed a defect whose fixture half was exactly this: production declares
 * `order_details_rewards.order_details_id` NOT NULL and `BuildsReferralRewardWorld` declared it nullable, so four test
 * files had been inserting reward rows with no line id -- rows the live database would have refused -- and every one of
 * the four guards passed. It surfaced only when tightening the column made four unrelated inserts fail.
 *
 * ## What both directions cost, and they are different costs
 *
 *  - **Laxer** -- the fixture allows NULL where production does not. A test can write a row the live database refuses,
 *    so whatever the test then proves is proved of data that cannot exist. This is the `order_details_id` case, and it
 *    is 691 of the 935 below, and was 693 of 937 until 2026-12-18.
 *  - **Stricter** -- the fixture refuses NULL where production allows it. A test cannot build a row production has, so
 *    a path that runs only for such a row is unreachable in the suite and reads as covered when it is not. 244.
 *
 * On SQLite a NOT NULL is enforced, so both directions bite in the half of the suite that runs there as well as on
 * MySQL and MariaDB -- unlike a decimal's precision, which SQLite does not implement at all.
 *
 * ## Why a census and not an inventory
 *
 * 935 divergences over 195 files, measured by `ColumnTypeFidelity::nullabilityDivergencesIn('tests')`. An inventory
 * naming each with its reason, as the shared type guard does, would be 935 entries nobody reads, and closing them is
 * 195 files of work that cannot be one increment. So this is a ratchet, in the shape its inline sibling already uses:
 * a count that rises fails, a file that appears fails, and a file that is cleaned must have its row lowered or
 * deleted. The backlog can only shrink, and today's state cannot grow quietly while it does.
 *
 * ## What it deliberately does not do
 *
 * It does not name a reason per file, for the same reason that sibling does not. It reads what the declaration SAYS:
 * a `->nullable()` in the modifier chain, and `->nullable(false)` as the explicit opposite. A nullability decided when
 * the code runs -- `->nullable($someFlag)` -- is read as NOT nullable, which is the declaration's own default, so this
 * guard understates how lax a fixture is rather than inventing laxity that is not written down. And it fixes nothing:
 * giving a file's columns production's own nullability belongs in its own increment, with that file's tests run on a
 * real engine afterwards.
 */
class FixturesKeepProductionsNullabilityTest extends TestCase
{
    /** Everything under `tests`: the shared fixtures and the inline tables alike, because the gap is in both. */
    private const TREE = 'tests';

    /**
     * Floors, so a scan that has stopped reading fails rather than reporting a clean tree.
     *
     * Floors and not exact counts: a new fixture column is ordinary work. What must fail is the scan going quiet --
     * a renamed directory, a modifier chain written in a form the reader no longer recognises.
     */
    private const READABLE_DECLARATIONS_AT_LEAST = 8000;    // 8,367 today
    private const COMPARABLE_AT_LEAST = 4700;               // 4,936 today: the ones whose column a migration declares
    private const PRODUCTION_COLUMNS_AT_LEAST = 1800;       // 1,914 today

    /** The sum of the census below, asserted against it so the figures in the docblock cannot drift from the rows. */
    private const DIVERGENCES_TODAY = 935;   // 937 until 2026-12-18; each since was one laxer column given production's own nullability

    /** How the 935 split by direction, so the docblock's two numbers are checked and not just written. */
    private const LAXER_TODAY = 691;
    private const STRICTER_TODAY = 244;

    /**
     * What each file disagrees with production about by, measured 2026-12-09, largest first.
     *
     * A number here is a ceiling for that file, not a target: lower it when a file is cleaned, delete the row when it
     * reaches zero, and never raise one without naming the column and why production's own nullability cannot be used.
     * One row has been raised since, and it says which column and why on the row itself.
     *
     * Four rows reached zero on 2026-12-14 and were deleted, which is the only way a file leaves this census: the inline
     * `taxes` table of `TaxReportsNeedNoLooseSqlModeTest`, `StorefrontTaxApproveCommandTest`, `StorefrontTaxCommandTest`
     * and `StorefrontTaxReadinessTest` became `TaxesTable::createOnceAndWiden()` in d42b91cf, and that owner carries
     * production's nullability. Two more rows were lowered by the same commit and say so on the row.
     *
     * @var array<string, int>
     */
    private const CENSUS = [
        'tests/Support/BuildsOrderPipelineSchema.php'                                                 => 41,
        'tests/Support/BuildsApiAddressSchema.php'                                                    => 40,
        // 34 -> 33 on 2026-12-13: `digital_product_variations.price` was declared NOT NULL with a default of 0 here, where
        // production stores NULL for a variation that has no price; this catalogue now calls
        // `DigitalProductVariationsTable::createOnceAndWiden()`, which carries production's shape.
        'tests/Support/BuildsProductCatalog.php'                                                      => 33,
        'tests/Feature/Security/SellerProductOwnershipTest.php'                                       => 30,
        // 29 -> 27 on 2026-12-13: the same table's `price` NOT NULL and `product_id` nullable, both now from the owner.
        'tests/Support/BuildsStaffOrderWorld.php'                                                     => 27,
        'tests/Support/BuildsPosSchema.php'                                                           => 25,
        // 24 -> 23 on 2026-12-13: the four-column `digital_product_variations` this world declared is now the owner's seven.
        'tests/Support/BuildsStaffScopeWorld.php'                                                     => 23,
        'tests/Support/BuildsFulfillmentSchema.php'                                                   => 16,
        // 16 -> 15 on 2026-12-13: the five-column `digital_product_variations` this schema declared is now the owner's seven.
        // 15 -> 14 on 2026-12-14: and its own `taxes` now comes from `TaxesTable::createOnceAndWiden()` (d42b91cf).
        'tests/Support/BuildsStorefrontAddressSchema.php'                                             => 14,
        'tests/Feature/Security/BuildsSellerApiPosWorld.php'                                          => 14,
        'tests/Feature/Storefront/OrderNotificationTestCase.php'                                      => 13,
        'tests/Support/BuildsMarketingConsentSchema.php'                                              => 13,
        'tests/Support/BuildsSellerApiOrders.php'                                                     => 13,
        'tests/Support/Refund/RefundTables.php'                                                       => 13,
        'tests/Feature/Referral/ReferralRewardCharacterizationTest.php'                               => 12,
        'tests/Support/BuildsReferralRewardWorld.php'                                                 => 12,
        'tests/Support/BuildsStaffReportWorld.php'                                                    => 11,
        'tests/Support/GrantsSellerMarkets.php'                                                       => 11,
        'tests/Feature/Inventory/RestockThroughTheRealRoutesTest.php'                                 => 10,
        // The same ten columns, in the file they moved to when a second test came to need the tables: no column was added.
        'tests/Support/BuildsARidersDelivery.php'                                                     => 10,
        'tests/Feature/Security/SellerApiOrderEditProductsTest.php'                                   => 10,
        'tests/Feature/Security/WebCustomerOrderOwnershipTest.php'                                    => 10,
        'tests/Support/BuildsAdvancedSearchSchema.php'                                                => 10,
        'tests/Support/BuildsPanelOrderEditTables.php'                                                => 10,
        'tests/Support/BuildsSellerMarketWorld.php'                                                   => 10,
        'tests/Feature/Notifications/PushBodyLanguageTest.php'                                        => 9,
        'tests/Feature/Notifications/ThePushPayloadIsPinnedPerKeyAndUserTypeTest.php'                 => 9,
        'tests/Feature/Security/SellerApiPromotionOwnershipTest.php'                                  => 9,
        'tests/Feature/Storefront/SellerWorkContinuesWhileAMarketIsStoppedTest.php'                   => 9,
        'tests/Feature/Storefront/ShippingEligibilityTest.php'                                        => 9,
        'tests/Feature/Notifications/PushMarketTest.php'                                              => 8,
        'tests/Feature/Security/SellerApiCatalogueOwnershipTest.php'                                  => 8,
        'tests/Feature/Security/SellerApiOrderScopingTest.php'                                        => 8,
        'tests/Feature/Security/SellerApiSearchScopeTest.php'                                         => 8,
        // Moved here 2026-12-22 with the tables themselves, which three tests build now: the same eight columns, none added.
        'tests/Support/BootsTheStorefront.php'                                                        => 8,
        'tests/Feature/Storefront/ThemeCopyToMarketTest.php'                                          => 8,
        // 8 -> 9 on 2026-12-13, for `products.color_image`: 2023_02_06_124447 declares it NOT NULL with no default, but
        // the connection's `strict` is false, so MySQL accepts an insert that omits it and substitutes ''. Seller API
        // v2's `add_new` does omit it. SQLite enforces NOT NULL whatever the mode, so declaring it as production
        // declares it would make that path untestable here while it works in production.
        'tests/Support/BuildsCodeScopeCatalog.php'                                                    => 9,
        'tests/Feature/Concurrency/SettlementConcurrencyTest.php'                                     => 7,
        'tests/Feature/Permissions/NonApprovedSellerCannotDecideRefundsThroughApiV2Test.php'          => 7,
        'tests/Feature/Security/ApiCustomerOrderOwnershipTest.php'                                    => 7,
        'tests/Feature/Security/SellerApiOrderOwnershipTest.php'                                      => 7,
        'tests/Feature/Security/SellerApiV2ProductListTest.php'                                       => 7,
        'tests/Feature/Storefront/StorefrontBannerTest.php'                                           => 7,
        'tests/Support/BuildsOrderCurrencySurfaces.php'                                               => 6,
        // 6 and not 7 since 2026-12-18: the world now builds `order_details_rewards` from its own migration rather than from a
        // hand-written copy, and the copy was the one declaring `order_details_id` nullable where production does not.
        'tests/Support/BuildsStorefrontRefundWorld.php'                                               => 6,
        'tests/Support/BuildsStorefrontSeoWorld.php'                                                  => 7,
        'tests/Feature/Address/StorefrontOrderCompletionTest.php'                                     => 6,
        'tests/Feature/Permissions/OrderActionPermissionCharacterizationTest.php'                     => 6,
        'tests/Feature/Security/SellerApiPayoutOwnershipTest.php'                                     => 6,
        'tests/Feature/Storefront/StorefrontByIdReadsTest.php'                                        => 6,
        'tests/Support/BuildsPanelAddressSchema.php'                                                  => 6,
        // BlogPostVisibilityTest held 5 until 2026-12-17: `blog_categories.name`, `blogs.readable_id`,
        // `blog_translations.locale`, `.key` and `.is_draft`, the same five ae8d685b corrected in the copy next to it.
        // Both copies are gone -- one declaration serves them, in Tests\Support\BuildsBlogSchema, with production's own
        // nullability off Modules/Blog/database/migrations.
        'tests/Feature/Concurrency/RestockBudgetConcurrencyTest.php'                                  => 5,
        'tests/Feature/Fulfillment/ADigitalLineWithNoFileIsNotDeliveredTest.php'                      => 5,
        'tests/Feature/Reports/EarningReportFiguresPerDateFilterTest.php'                             => 5,
        'tests/Feature/Security/PayoutDetailsNameAMethodVendorsAreOfferedTest.php'                    => 5,
        // 5 until 2026-12-13: two of the five were `provider_fulfillments.reference` and `.provider`, declared
        // nullable here and then COPIED into SellerMarketRowBoundTest, which is how this guard found them. The
        // declaration moved to Tests\Support\ProviderFulfillmentsTable with production's own nullability.
        'tests/Feature/Security/SellerApiOrderLineOwnershipTest.php'                                  => 3,
        'tests/Feature/Security/SellerCustomerLookupsStayWithTheShopTest.php'                         => 5,
        // 5 -> 4 on 2026-12-14: its inline `taxes` is now `TaxesTable::createOnceAndWiden()` (d42b91cf).
        'tests/Feature/Security/SellerMarketGateCoversTheWholeSellerApiTest.php'                      => 4,
        'tests/Feature/Security/SocialLoginConfirmationTest.php'                                      => 5,
        'tests/Feature/Security/VendorOrderHandlerOwnershipTest.php'                                  => 5,
        'tests/Feature/SellerV3/DeliveryManOrderCountsTest.php'                                       => 5,
        'tests/Feature/Storefront/StorefrontStopContinuityTest.php'                                   => 5,
        'tests/Feature/Wallet/ASellersFirstPayoutMethodIsUsableOnEitherSurfaceTest.php'               => 5,
        'tests/Support/BuildsDeliveryManWithdrawSchema.php'                                           => 5,
        'tests/Feature/Catalog/AttributeOptionValueScreenTest.php'                                    => 4,
        'tests/Feature/Payment/CustomerOrderEditPayDueAmountTest.php'                                 => 4,
        'tests/Feature/Queue/TheTwoListenersThatDeclareNoMarketAreAskedToProveItTest.php'             => 4,
        'tests/Feature/Reports/VendorEarningReportAttributesEachFigureToItsOwnVendorTest.php'         => 4,
        'tests/Feature/Security/VendorCategoryShippingCostOwnershipTest.php'                          => 4,
        'tests/Feature/Storefront/AdminGalleryCopyFiguresTest.php'                                    => 4,
        'tests/Feature/Storefront/AdminStorefrontMenuTest.php'                                        => 4,
        'tests/Feature/Storefront/ShippingZoneRateTest.php'                                           => 4,
        'tests/Feature/Storefront/StorefrontCartGuardTest.php'                                        => 4,
        'tests/Feature/Storefront/StorefrontStopNotificationsTest.php'                                => 4,
        'tests/Feature/Storefront/ThemeBuilderWritesOnlyToADraftTest.php'                             => 4,
        'tests/Support/BuildsCustomerLedgerSchema.php'                                                => 4,
        'tests/Support/BuildsLedgerWorld.php'                                                         => 4,
        'tests/Feature/Checkout/OrderIdPickerTest.php'                                                => 3,
        'tests/Feature/CustomerApi/AnswerShapesTest.php'                                              => 3,
        'tests/Feature/Money/TheRidersCashInHandMovesInOneMoneyTest.php'                              => 3,
        'tests/Feature/Notifications/AMarketsOwnTemplateScreenTest.php'                               => 3,
        'tests/Feature/PlatformAdmin/IdentityIsolationTest.php'                                       => 3,
        'tests/Feature/PlatformAdmin/PlatformSignInIsolationTest.php'                                 => 3,
        'tests/Feature/Reports/MoneyReportsGroupOnlyWhatTheySelectTest.php'                           => 3,
        'tests/Feature/Reports/TheCustomerFilterOfTheTransactionReportsTest.php'                      => 3,
        'tests/Feature/Reports/VendorTransactionReportFiguresPerDateFilterTest.php'                   => 3,
        'tests/Feature/Security/DeliveryManPasswordResetTest.php'                                     => 3,
        'tests/Feature/Security/EmbeddedCustomerBalancesTest.php'                                     => 3,
        'tests/Feature/Security/ReviewVisibilityTest.php'                                             => 3,
        'tests/Feature/Security/VendorCouponChatAndPosShopOwnershipTest.php'                          => 3,
        'tests/Feature/Security/VendorOrderEditProductsTest.php'                                      => 3,
        'tests/Feature/Security/VendorPosOwnershipTest.php'                                           => 3,
        'tests/Feature/Security/VendorWithdrawOwnershipTest.php'                                      => 3,
        'tests/Feature/Storefront/AMarketIsNotReadyWithoutACatalogueOrAThemeTest.php'                 => 3,
        'tests/Feature/Storefront/ProductDestinationPermissionScreenTest.php'                         => 3,
        'tests/Feature/Storefront/StorefrontStopBrowsingTest.php'                                     => 3,
        'tests/Feature/StrictModeTest.php'                                                            => 3,
        'tests/Support/BuildsCustomerAuthSchema.php'                                                  => 3,
        'tests/Support/BuildsSellerWithdrawSchema.php'                                                => 3,
        'tests/Support/BuildsStorefrontCatalog.php'                                                   => 3,
        'tests/Support/BuildsWalletTopUpWorld.php'                                                    => 3,
        'tests/Feature/Address/AdminDeliveryRestrictionTest.php'                                      => 2,
        'tests/Feature/Address/StorefrontTrackOrderTest.php'                                          => 2,
        'tests/Feature/Address/TorodPiiTest.php'                                                      => 2,
        'tests/Feature/Marketing/CartMarketingMarketTest.php'                                         => 2,
        'tests/Feature/Notifications/PushTopicNamesTest.php'                                          => 2,
        'tests/Feature/Queue/QueuedMarketTestCase.php'                                                => 2,
        'tests/Feature/Reports/AdminChartFiguresPerDateFilterTest.php'                                => 2,
        'tests/Feature/Security/AdminRealTimeActivitiesTest.php'                                      => 2,
        'tests/Feature/Security/SellerApiPosCustomerFieldsTest.php'                                   => 2,
        'tests/Feature/Security/VendorDeliveryTeamOwnershipTest.php'                                  => 2,
        'tests/Feature/Security/VendorPanelTestCase.php'                                              => 2,
        'tests/Feature/Security/VendorShopOwnershipTest.php'                                          => 2,
        'tests/Feature/Security/VendorStaffBankPushTokenAndGetWritesTest.php'                         => 2,
        'tests/Feature/SellerV3/AnswerShapesTest.php'                                                 => 2,
        'tests/Feature/Storefront/CheckoutCustomsQuoteTest.php'                                       => 2,
        'tests/Feature/Storefront/CustomerTablesAreNotRewrittenTest.php'                              => 2,
        'tests/Feature/Storefront/RegulatedShippingGateTest.php'                                      => 2,
        'tests/Feature/Storefront/SaudiLegalBaselineCommandTest.php'                                  => 2,
        'tests/Feature/Storefront/ThemeBannerWritesStayInsideTheMarketTest.php'                       => 2,
        'tests/Feature/Wallet/WalletLedgerCharacterizationTest.php'                                   => 2,
        'tests/Feature/Wallet/WithdrawBoundaryCharacterizationTest.php'                               => 2,
        // 3 -> 2 on 2026-12-13: `system_tax_setups.tax_type` was declared nullable here where production declares it NOT NULL
        // with a default; this world now calls `SystemTaxSetupsTable::createOnceAndWiden()`, which carries production's shape.
        'tests/Support/BuildsApiConfigWorld.php'                                                      => 2,
        'tests/Support/BuildsMyFatoorahSchema.php'                                                    => 2,
        'tests/Support/BuildsPilotServerSchema.php'                                                   => 2,
        'tests/Support/BuildsRestCustomerAuthSchema.php'                                              => 2,
        'tests/Support/BuildsReturnReceiptSchema.php'                                                 => 2,
        'tests/Support/BuildsSliceFiveMarketplaceSchema.php'                                          => 2,
        'tests/Support/BuildsStorefrontCouponWorld.php'                                               => 2,
        'tests/Support/BuildsWalletAndVendorLedgerSchema.php'                                         => 2,
        'tests/Support/Wallet/WalletTables.php'                                                       => 2,
        'tests/Unit/Architecture/TheCountryMarkerChangesNoStockOrPriceTest.php'                       => 2,
        'tests/Feature/Address/ApiOrderPlacementTest.php'                                             => 1,
        'tests/Feature/Address/ApiTrackOrderTest.php'                                                 => 1,
        'tests/Feature/Address/TorodMatchingScreenTest.php'                                           => 1,
        'tests/Feature/Catalog/OrderEditPickerCountryTest.php'                                        => 1,
        'tests/Feature/Catalog/UploadsLandOnTheInstallationsDiskTest.php'                             => 1,
        'tests/Feature/Catalogue/OnePriceWriteTouchesOneRowTest.php'                                  => 1,
        'tests/Feature/Concurrency/DeliveredCreditConcurrencyTest.php'                                => 1,
        'tests/Feature/Coupon/CouponMessageKeysTest.php'                                              => 1,
        'tests/Feature/Coupon/CouponMinimumPurchaseBoundaryTest.php'                                  => 1,
        'tests/Feature/Fulfillment/CrossBorderReturnTest.php'                                         => 1,
        'tests/Feature/Fulfillment/ProductSourceListAndExportTest.php'                                => 1,
        'tests/Feature/Fulfillment/StagingSanitizationTest.php'                                       => 1,
        'tests/Feature/Inventory/AStockAdjustmentsReasonIsOneOfTheSevenTest.php'                      => 1,
        'tests/Feature/Loyalty/LoyaltyEarnedInTheOrdersMarketTest.php'                                => 1,
        'tests/Feature/Marketing/CampaignMarketTest.php'                                              => 1,
        'tests/Feature/Marketing/NewsletterMarketTest.php'                                            => 1,
        'tests/Feature/Money/AFlatProductTaxIsAnAmountTest.php'                                       => 1,
        'tests/Feature/Notifications/BroadcastMarketTest.php'                                         => 1,
        'tests/Feature/Payments/ACrossBorderPaymentUsesItsSourcesAccountAndItsRoutesMethodsTest.php'  => 1,
        'tests/Feature/Queue/APausedMarketsJobsWaitRatherThanVanishTest.php'                          => 1,
        'tests/Feature/Queue/TheSearchIndexRebuildReachesEveryMarketTest.php'                         => 1,
        'tests/Feature/Referral/OneReferralDiscountReaderTest.php'                                    => 1,
        'tests/Feature/Referral/ReferralRewardMarketTest.php'                                         => 1,
        'tests/Feature/Security/CustomerPasswordResetTestCase.php'                                    => 1,
        'tests/Feature/Security/DigitalFilesAnswersTest.php'                                          => 1,
        'tests/Feature/Security/OneTimeCodesByAppModeTest.php'                                        => 1,
        'tests/Feature/Security/SellerApiDeliveryManOwnershipTest.php'                                => 1,
        'tests/Feature/Security/SellerApiFiguresScopeTest.php'                                        => 1,
        'tests/Feature/Security/SellerApiInventoryMovementsScopeTest.php'                             => 1,
        'tests/Feature/Security/SharedStoreAndRealWorkerTest.php'                                     => 1,
        'tests/Feature/Shipping/ADeliveryFigureIsNeverBelowZeroTest.php'                              => 1,
        'tests/Feature/StaffScope/ACouponListAndANewCouponStayInTheEmployeesMarketsTest.php'          => 1,
        'tests/Feature/StaffScope/StaffShippingRoutesTest.php'                                        => 1,
        'tests/Feature/Storefront/AMarketIsNotReadyWithoutShippingOfItsOwnTest.php'                   => 1,
        'tests/Feature/Storefront/AdminProductCountryTest.php'                                        => 1,
        'tests/Feature/Storefront/AdminProductCountryViewTest.php'                                    => 1,
        'tests/Feature/Storefront/AdminProductMoneyTest.php'                                          => 1,
        'tests/Feature/Storefront/MarketingStopAbandonedCartTest.php'                                 => 1,
        'tests/Feature/Storefront/OrderStorefrontSnapshotTest.php'                                    => 1,
        'tests/Feature/Storefront/PlatformMaintenanceModeTest.php'                                    => 1,
        'tests/Feature/Storefront/ProductLegalEntityTest.php'                                         => 1,
        'tests/Feature/Storefront/RefundPayoutTest.php'                                               => 1,
        'tests/Feature/Storefront/SaudiBackfillTest.php'                                              => 1,
        'tests/Feature/Storefront/StorefrontMoneyReadinessTest.php'                                   => 1,
        'tests/Feature/Storefront/StorefrontOrderEditMoneyTest.php'                                   => 1,
        'tests/Feature/Storefront/StorefrontRecoveryLinkTest.php'                                     => 1,
        'tests/Feature/Storefront/StorefrontShippingTypeTest.php'                                     => 1,
        'tests/Feature/Wallet/MarketAnswersFromItsAccountTest.php'                                    => 1,
        'tests/Feature/Wallet/ReturnCreditTest.php'                                                   => 1,
        'tests/Feature/Wallet/VendorWithdrawClosePostTest.php'                                        => 1,
        'tests/Support/BuildsAddressSchema.php'                                                       => 1,
        'tests/Support/BuildsBusinessPages.php'                                                       => 1,
        'tests/Support/BuildsLegalEntityWorld.php'                                                    => 1,
        'tests/Support/BuildsOrderMoneyRowCurrency.php'                                               => 1,
        'tests/Support/BuildsPlatformAdminWorld.php'                                                  => 1,
        'tests/Support/BuildsStorefrontCart.php'                                                      => 1,
        'tests/Support/BuildsStorefrontLegalPages.php'                                                => 1,
        'tests/Support/BuildsStorefrontOrderPages.php'                                                => 1,
        'tests/Support/BuildsTrackOrderPage.php'                                                      => 1,
        'tests/Support/BuildsWalletCheckoutWorld.php'                                                 => 1,
        'tests/Support/BuildsWhatOrderAnswersRead.php'                                                => 1,
        'tests/Support/DrivesTheAdminRefund.php'                                                      => 1,
        'tests/Support/Wallet/OrderDueTables.php'                                                     => 1,
    ];

    public function test_the_scan_reads_the_fixtures_declarations_and_productions_columns(): void
    {
        $declarations = $this->readableDeclarations();
        $production = ColumnTypeFidelity::production();

        $comparable = array_filter(
            $declarations,
            fn (array $declaration): bool => isset($production[$declaration['table'] . '.' . $declaration['column']]['nullable']),
        );

        $this->assertGreaterThanOrEqual(
            self::READABLE_DECLARATIONS_AT_LEAST,
            count($declarations),
            sprintf('the scan read %d fixture declarations whose nullability it can judge and the tree holds at least %d: it has stopped reading them', count($declarations), self::READABLE_DECLARATIONS_AT_LEAST),
        );

        $this->assertGreaterThanOrEqual(
            self::PRODUCTION_COLUMNS_AT_LEAST,
            count($production),
            sprintf('the scan found %d columns in the migrations and this repository has at least %d: it has stopped reading them', count($production), self::PRODUCTION_COLUMNS_AT_LEAST),
        );

        // The number that matters: a declaration whose column no migration names cannot be compared with anything.
        $this->assertGreaterThanOrEqual(
            self::COMPARABLE_AT_LEAST,
            count($comparable),
            sprintf('%d fixture declarations name a column the migrations declare, and at least %d do: the two trees have stopped meeting', count($comparable), self::COMPARABLE_AT_LEAST),
        );
    }

    public function test_the_census_rows_add_up_to_the_total_this_guard_quotes(): void
    {
        $this->assertSame(
            self::DIVERGENCES_TODAY,
            array_sum(self::CENSUS),
            'the census rows no longer add up to the total this guard and its docblock quote',
        );

        $this->assertSame(
            self::DIVERGENCES_TODAY,
            self::LAXER_TODAY + self::STRICTER_TODAY,
            'the two directions no longer add up to the total: one of the three numbers was changed without the others',
        );
    }

    public function test_the_two_directions_are_still_the_sizes_this_guard_describes(): void
    {
        $directions = ['laxer' => 0, 'stricter' => 0];
        foreach (ColumnTypeFidelity::nullabilityDivergencesIn(self::TREE) as $row) {
            $directions[$row['sort']]++;
        }

        // Ceilings, like the per-file rows: a fixture made faithful lowers one of these and must lower it here too.
        $this->assertLessThanOrEqual(
            self::LAXER_TODAY,
            $directions['laxer'],
            sprintf('%d fixture columns now allow NULL where production does not, and %d did: a test can write a row the live database would refuse', $directions['laxer'], self::LAXER_TODAY),
        );

        $this->assertLessThanOrEqual(
            self::STRICTER_TODAY,
            $directions['stricter'],
            sprintf('%d fixture columns now refuse NULL where production allows it, and %d did: a test cannot build a row production has', $directions['stricter'], self::STRICTER_TODAY),
        );
    }

    public function test_no_file_disagrees_about_more_columns_than_its_census_row_allows(): void
    {
        $risen = [];
        foreach ($this->divergencesPerFile() as $file => $count) {
            $allowed = self::CENSUS[$file] ?? 0;
            if ($count > $allowed) {
                $risen[] = sprintf('%s: %d now, %d allowed', $file, $count, $allowed);
            }
        }

        $this->assertSame([], $risen,
            "these files build a table that disagrees with production about whether more columns may be empty than it "
            . "used to. Give the column production's own nullability; the census is a ceiling, never a target:\n  - "
            . implode("\n  - ", $risen));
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

    /**
     * The one case this guard was written for, named so that it cannot quietly come back.
     *
     * `order_details_rewards.order_details_id` is NOT NULL in `2025_07_24_104352`, and the fixture that four test files
     * share declared it nullable until `a1353364`. The assertion is on the PRODUCTION side -- that the migration still
     * says NOT NULL -- because the fixture side is already covered by the census above having no row for that file.
     */
    public function test_the_column_this_guard_was_written_for_is_still_not_null_in_production(): void
    {
        $production = ColumnTypeFidelity::production();

        $this->assertArrayHasKey('order_details_rewards.order_details_id', $production);
        $this->assertFalse(
            $production['order_details_rewards.order_details_id']['nullable'],
            'the migration no longer makes a reward row name its order line, so the fixture that matches it is no longer the faithful one',
        );
    }

    /** @return list<array<string, mixed>> */
    private function readableDeclarations(): array
    {
        return array_values(array_filter(
            ColumnTypeFidelity::declarationsUnder(self::TREE),
            fn (array $declaration): bool => $declaration['form'] === 'blueprint'
                && isset($declaration['nullable'])
                && $declaration['table'] !== null
                && $declaration['column'] !== null,
        ));
    }

    /** @return array<string, int> */
    private function divergencesPerFile(): array
    {
        $perFile = [];
        foreach (ColumnTypeFidelity::nullabilityDivergencesIn(self::TREE) as $row) {
            $file = explode(':', $row['at'])[0];
            $perFile[$file] = ($perFile[$file] ?? 0) + 1;
        }

        return $perFile;
    }
}
