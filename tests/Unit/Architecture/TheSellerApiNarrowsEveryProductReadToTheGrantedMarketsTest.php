<?php

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Every product read of the seller API's product surface carries the market bound, in the source (K-09).
 *
 * The companion of two tests that cannot see this. {@see \Tests\Feature\Security\SellerMarketGateCoversTheWholeSellerApiTest}
 * censuses the ROUTING TABLE, so it is green while a route inside the `seller_market` group answers every market: the gate on a
 * route refuses a request that NAMES an ungranted market and does not narrow one that names none.
 * {@see \Tests\Feature\Security\SellerMarketRowBoundTest} drives the answers, which is the proof that matters -- but a read can
 * only be driven once its screen can be reached with rows in it, and that is how fourteen of this controller's twenty-three
 * product reads stayed unbound through two rounds of work on the other eight.
 *
 * So this is the cheap half: it reads the source and asks, of every method that reaches a product, whether the one narrowing is
 * in it. It cannot tell a bound that is in the right place from one that is not -- only the driven tests can -- and it is not a
 * substitute for them. What it does is make the next unbound read red in the commit that writes it.
 *
 * `Product` carries a global market scope, and it is NOT a backstop here: {@see \App\Models\Scopes\SellerMarketProductScope}
 * narrows the vendor WEB PANEL and says so in its own words -- "It does nothing for a request ... of the seller APIs: the API
 * narrows query by query". `ProductRepository` holds no market narrowing at all. This API's bound is where this test looks for
 * it: at the call site.
 *
 * Comments are stripped before anything is matched. Without that, a method is "bound" because the docblock of the method BELOW it
 * mentions a narrowing, which is exactly what the first run of this census reported.
 */
class TheSellerApiNarrowsEveryProductReadToTheGrantedMarketsTest extends TestCase
{
    private const DIRECTORY = 'app/Http/Controllers/RestAPI/v3/seller';

    private const PRODUCTS = self::DIRECTORY . '/ProductController.php';

    /**
     * Reaching a product, with the CLASS NAMED rather than a substring of it.
     *
     * The first reading of this was `['Product::', 'productRepo->', 'ofSeller(', 'ownsProduct(', 'restockProductRepo->']`, and
     * two of those five matched things that are not a product read at all, which put five wrong names on the recorded list
     * below and, worse, hid two real reads behind them:
     *
     *  - `Product::` is a SUBSTRING of `RestockProduct::` and of `AuctionProduct::`, so `SellerAnalyticsController::activities`
     *    (a restock count) and `SellerController::getSellerInfo` (an auction check) were measured as product reads.
     *  - `ofSeller(` is a scope several tables carry: `WithdrawRequest::ofSeller()` in `SellerController::close_withdraw_request`
     *    and `::withdraw_request_update`, `StockMovement::ofSeller()` in `SellerInventoryController::overview`, and
     *    `OrderDetail::ofSeller()` in the two order reads the docblock below still has to account for.
     *
     * So the needle for the model is a `Product::` with no letter or underscore before it, and `ofSeller(` is gone: every
     * `Product::ofSeller()` in this directory is already a `Product::`, and a bare `->ofSeller()` on a product query appears
     * only inside closures that are themselves in a narrowed method.
     *
     * `DB::table('products')` is here because dropping the two false needles surfaced two reads nothing could see: a read made
     * through the QUERY builder names no model at all, and both `SellerAnalyticsController::withProductNames` and the price
     * history of `SellerFinanceControlController::priceChanges` were made that way. The second was a real missing bound.
     */
    private const A_PRODUCT_MODEL_READ = '/(?<![A-Za-z_])Product::/';

    /** @var list<string> reaching a product without naming the model: the query builder, the two repositories, and the helper that answers ownership. */
    private const A_PRODUCT_READ = ["DB::table('products')", 'productRepo->', 'ownsProduct(', 'restockProductRepo->'];

    /**
     * The one narrowing, in each of the shapes this API asks it in. Every one of them ends in
     * {@see \App\Services\Marketplace\SellerMarketScope::narrowQuery()} or in the grant it reads, which is why a new shape has to
     * be added here deliberately rather than invented at a call site.
     *
     * `mayReadOrder(` is the ORDER bound. It was put here when `ofSeller(` was a needle above and matched
     * `OrderDetail::ofSeller()` as readily as `Product::ofSeller()`, so a method that reads an order LINE was measured as
     * reaching a product. That needle is gone and, measured 2026-12-13, no method of `OrderController` or `RefundController` is
     * read as a product read any more -- so this entry no longer excludes anything from the census. It stays because the rule
     * it states is still the rule: the bound an order-line read needs is the order's, a line of an order the grant reaches is
     * in scope by construction, and narrowing the line's product a second time would be a second rule for one question. What
     * has to be checked about it is that each caller ANSWERS it, which is
     * {@see self::test_every_order_read_that_asks_the_grant_also_refuses_on_its_answer()} below and not this list.
     *
     * Three of them name a HELPER rather than the scope: `productOfThisShop()`, `ownsProduct()` and
     * `ownedClearanceProduct()` each ask the scope themselves and answer null for a product the grant does not reach, so a
     * method that refuses on their answer before it reads is bound. An indirection is only as honest as what checks the
     * helper, and the three are checked differently. The first two are product reads themselves, so they are in this census's
     * own measured lists and a helper that stopped narrowing turns its own entry red. The third is NOT: its body reads a
     * clearance row rather than a product, so this census would never measure it -- which is why
     * {@see self::test_the_clearance_helper_three_writes_trust_asks_the_grant_itself()} below asserts its one line by name.
     */
    private const THE_NARROWINGS = [
        'productOfThisShop(', 'narrowQuery(', 'narrowToTheWorkingMarket(', 'narrowByOrder(', 'ownsProduct(',
        'productIdsInTheGrant(', 'productIdsInTheWorkingMarket(', 'theGrantAsAWhereIn(', 'marketGuard(', 'anyProductOutsideTheGrant(',
        'ownedClearanceProduct(', 'mayReadOrder(', 'narrowQueryToTheShopGrant(',
    ];

    /**
     * Each product-reading method of the product controller and the narrowing it carries, so removing one is red and NAMED
     * rather than red as a count. The three narrowings themselves are in the list because each is a product read too, and the
     * one that stops narrowing is the one every other entry here then trusts for nothing.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function everyProductReadOfTheProductController(): array
    {
        return array_map(static fn (array $pair): array => $pair, [
            'the product list' => ['getProductList', 'narrowToTheWorkingMarket('],
            'the shop\'s own catalogue' => ['theShopsOwnCatalogue', 'narrowToTheWorkingMarket('],
            'one product\'s detail' => ['details', 'productOfThisShop('],
            'one product\'s images' => ['getProductImages', 'productOfThisShop('],
            'the stock-out list' => ['stock_out_list', 'narrowToTheWorkingMarket('],
            'a new product' => ['add_new', 'marketGuard('],
            'the edit form' => ['edit', 'productOfThisShop('],
            'the update' => ['updateProduct', 'productOfThisShop('],
            'the stock write' => ['updateProductQuantity', 'productOfThisShop('],
            'the status switch' => ['status_update', 'productOfThisShop('],
            'the delete' => ['delete', 'productOfThisShop('],
            'the barcode sheet' => ['barcode_generate', 'productOfThisShop('],
            'the top sellers' => ['top_selling_products', 'theGrantAsAWhereIn('],
            'the most popular' => ['most_popular_products', 'theGrantAsAWhereIn('],
            'the review list' => ['review_list', 'productOfThisShop('],
            'the image delete' => ['deleteImage', 'productOfThisShop('],
            'the stock-limit status' => ['getStockLimitStatus', 'narrowToTheWorkingMarket('],
            'the preview-file delete' => ['deletePreviewFile', 'productOfThisShop('],
            'the digital-file delete' => ['deleteDigitalProduct', 'ownsProduct('],
            'the restock-request list' => ['getRestockRequestList', 'productIdsInTheWorkingMarket('],
            'the restock-request delete' => ['deleteRestockRequest', 'ownsProduct('],
            'the restock stock write' => ['updateRestockQuantity', 'productOfThisShop('],
            'the restock brand list' => ['getRestockRequestBrands', 'productIdsInTheWorkingMarket('],
            'the finder itself' => ['productOfThisShop', 'narrowQuery('],
            'the ownership question' => ['ownsProduct', 'narrowQuery('],
            // It delegates: the reading itself is `SellerMarketScope::productIdsInTheWorkingMarket()`, which the clearance-sale
            // list asks too, so the two surfaces cannot answer the same question differently. The token names the
            // SERVICE call and not the bare method, so a method that called itself would still be red here.
            'the ids a repository is given' => ['productIdsInTheWorkingMarket', 'sellerMarkets->productIdsInTheWorkingMarket('],
        ]);
    }

    #[DataProvider('everyProductReadOfTheProductController')]
    public function test_every_product_read_of_the_product_controller_carries_the_bound(string $method, string $narrowing): void
    {
        $body = $this->bodyOf(file: self::PRODUCTS, method: $method);

        $this->assertNotNull($body, "ProductController::{$method}() is not in the file: this census names a method that moved");
        $this->assertStringContainsString(
            $narrowing,
            $body,
            "ProductController::{$method}() must reach a product through {$narrowing}: the market bound of this API is at the call site, "
            . 'and neither the route gate nor the model\'s global scope puts one on a seller API read',
        );
    }

    public function test_the_product_controller_has_no_product_read_left_without_a_bound(): void
    {
        $this->assertSame(
            [],
            $this->unboundReadsIn(file: self::PRODUCTS),
            'every product read of the seller product API is narrowed to the markets the token holds',
        );
    }

    /**
     * Every method of the seller API that asks `SellerMarketScope::mayReadOrder()` also refuses on its answer.
     *
     * The order bound is a question and not a clause, so a caller that asked it and read on regardless would be measured as
     * bound by {@see self::THE_NARROWINGS} while answering another market's order. Measured 2026-12-13: four methods of
     * `OrderController` ask it -- `invoice`, `shipmentHolds`, `breakdown`, `details` -- and all four answer
     * `order_not_found`. The driven proof that each really answers 404 is in
     * {@see \Tests\Feature\Security\SellerMarketRowBoundTest}; this is the cheap half, and it is what makes a FIFTH caller
     * that forgets the refusal red in the commit that writes it.
     */
    public function test_every_order_read_that_asks_the_grant_also_refuses_on_its_answer(): void
    {
        $askers = [];

        foreach (glob(base_path(self::DIRECTORY) . '/*.php') ?: [] as $file) {
            $relative = self::DIRECTORY . '/' . basename($file);

            foreach ($this->methodsOf(file: $relative) as $method => $body) {
                if (!str_contains($body, 'mayReadOrder(')) {
                    continue;
                }

                if ($method === self::A_FINDER_OF_AN_ORDER) {
                    $this->assertEveryCallerOfTheFinderRefuses(file: $relative);

                    continue;
                }

                $askers[] = str_replace('.php', '', basename($file)) . '::' . $method;

                $this->assertStringContainsString(
                    'order_not_found',
                    $body,
                    "{$relative} :: {$method}() asks the grant whether it may read this order and must ANSWER that: a caller "
                    . 'that reads on past a false answers another market\'s order with the market bound apparently in place',
                );
            }
        }

        sort($askers);

        $this->assertSame(
            [
                'OrderController::breakdown',
                'OrderController::details',
                'OrderController::invoice',
                'OrderController::parcels',
                'OrderController::shipmentHolds',
            ],
            $askers,
            'the methods that ask the order grant are exactly these four: a new one is a line to add here, in the commit that '
            . 'writes it, so that its refusal is checked too',
        );
    }

    /** It answers null for an order the grant does not reach, so whoever calls it is who refuses. */
    private const A_FINDER_OF_AN_ORDER = 'ownedOrder';

    private function assertEveryCallerOfTheFinderRefuses(string $file): void
    {
        foreach ($this->methodsOf(file: $file) as $method => $body) {
            if (str_contains($body, '->' . self::A_FINDER_OF_AN_ORDER . '(')) {
                $this->assertStringContainsString('order_not_found', $body, "{$file} :: {$method}() reads the order it may not find");
            }
        }
    }

    /**
     * The clearance sale's three writes -- the status switch, the discount write and the delete -- each read one row through
     * `ClearanceSaleController::ownedClearanceProduct()` and answer `clearance_product_not_found` when it is null. That helper
     * is the bound for all three, and `ownedClearanceProduct(` is in self::THE_NARROWINGS because of it.
     *
     * Measured 2026-12-13: taking the grant check out of the helper leaves this census GREEN, because the helper's own body
     * reads a clearance row and not a product, so {@see self::unboundReadsIn()} never looks at it. This test is the line that
     * goes red instead. The driven proof is in {@see \Tests\Feature\Security\SellerMarketRowBoundTest}; this is the cheap
     * half that cannot be satisfied by renaming anything.
     */
    public function test_the_clearance_helper_three_writes_trust_asks_the_grant_itself(): void
    {
        $file = self::DIRECTORY . '/ClearanceSaleController.php';
        $helper = $this->bodyOf(file: $file, method: 'ownedClearanceProduct');

        $this->assertNotNull($helper, 'ClearanceSaleController::ownedClearanceProduct() is not in the file');
        $this->assertStringContainsString(
            'anyProductOutsideTheGrant(',
            $helper,
            'ClearanceSaleController::ownedClearanceProduct() is the market bound of three writes, so it must ask the grant '
            . 'itself: a shop clause alone answers another market\'s clearance row to a token that does not hold it',
        );

        foreach (['updateClearanceProductStatus', 'updateClearanceProductDiscount', 'deleteClearanceProduct'] as $method) {
            $body = $this->bodyOf(file: $file, method: $method);

            $this->assertNotNull($body, "ClearanceSaleController::{$method}() is not in the file");
            $this->assertStringContainsString(
                'ownedClearanceProduct(',
                $body,
                "ClearanceSaleController::{$method}() must reach its row through the one bound helper",
            );
            $this->assertStringContainsString(
                'clearance_product_not_found',
                $body,
                "ClearanceSaleController::{$method}() must ANSWER the helper's null: reading on past it writes the row the "
                . 'helper refused to hand over',
            );
        }
    }

    /**
     * The rest of the surface, as measured rather than as hoped. Five methods of four other controllers reach a product with
     * the shop clause alone, and they are a separate increment: each needs its own driven case, some read rows that carry no
     * market of their own, and one (`ProductBarcodeSheetController::show`) is reached by a signed link rather than by a token,
     * so what should bound it is a different question.
     *
     * The list is a ratchet and not a blessing. It fails when it GROWS, so the next unbound read anywhere on this surface is red
     * in the commit that writes it; and it fails when it shrinks, so closing one means editing this list in the same commit.
     *
     * Measured 2026-12-13 on this branch, and shortened by seven the same day. Two of the seven were a measurement and not a
     * gap: `OrderController::details` and `::shipmentHolds` read an order LINE through `OrderDetail::ofSeller()`, which this
     * census could not tell from a product read, and both already refused on `SellerMarketScope::mayReadOrder()` before they
     * read anything -- so what they needed was the token above and a driven case, not a bound. The other five: the shop's REVIEW surface
     * (`SellerController::shop_product_reviews`, `::shop_product_reviews_status`, `::shopProductReviewReply`) now asks
     * `SellerMarketScope::narrowQuery()` of every product it reaches, and the CLEARANCE SALE surface asks
     * `anyProductOutsideTheGrant()` before it writes -- `ClearanceSaleController::addClearanceProduct` of the ids it was
     * posted, `::updateClearanceProductDiscount` through the `ownedClearanceProduct()` its row already came from. Both driven in
     * {@see \Tests\Feature\Security\SellerMarketRowBoundTest}. `SellerController::shop_info` is deliberately still here: its
     * figures are a shop's rating, product count and order count as ONE number each, and whether a seller-centre header shows the
     * shop's total or the granted market's is a question about what the screen means rather than a missing bound.
     *
     * Shortened by three more the same day, which were the TILL: `POSCartController::getTaxAmountCart`,
     * `POSController::isDigitalProductExist` and `::ownedCartProduct` each reached a product by a POSTED id, so each now asks
     * `narrowQuery()` -- the grant and not the working market, for the reason `POSController::get_product_by_barcode` gives
     * beside its own bound: a cart line names a product id the caller already holds, as a barcode does, where `product_list`
     * offers a shelf and is held to the one market the till is open in.
     *
     * **Shortened from nine to five on 2026-12-13 by NAMING THE CLASS, and one of the nine was a real bound.** Five of the nine
     * were artefacts of the substring needles {@see self::A_PRODUCT_MODEL_READ} replaced: `SellerAnalyticsController::activities`
     * (`RestockProduct::`) and `SellerController::getSellerInfo` (`AuctionProduct::`) matched `Product::` inside a longer class
     * name; `SellerController::close_withdraw_request`, `::withdraw_request_update` (`WithdrawRequest::ofSeller()`) and
     * `SellerInventoryController::overview` (`StockMovement::ofSeller()`) matched a scope another table carries. None of the
     * five reads a product, so the account of them above was wrong on its own terms -- two were filed as "one figure per shop"
     * for figures that are not products at all. Dropping those needles surfaced two reads made through the QUERY builder, which
     * names no model and which nothing had ever measured: `SellerFinanceControlController::priceChanges`, which answers a ROW
     * PER PRICE CHANGE naming its product and was scoped to the shop and not the markets -- a real K-09 gap, bounded in the
     * same commit and driven in {@see \Tests\Feature\Security\SellerMarketRowBoundTest} -- and
     * `SellerAnalyticsController::withProductNames`, which is on this list.
     *
     * The five that remain are three kinds, and a reader should not have to re-derive which. TWO are one figure per shop, where
     * the bound is the question about meaning stated above: `SellerController::shop_info` and
     * `SellerFinanceControlController::pricingPolicy`, which answers how many of the shop's products carry a cost against how
     * many it has. TWO look a NAME up for ids that are already the shop's own rows: `SellerReturnController::productNames` from
     * its return rows, and `SellerAnalyticsController::withProductNames` from the top-25 of a report whose events are read
     * `where('vendor_id', $vendorId)` -- and the report's own figures (visitors, sessions, revenue) are shop-wide by
     * construction, so narrowing the NAMES alone would blank a name beside a figure that still counts the market it came from,
     * which is worse than either answer. Whether that whole report should be per-market is the meaning question again, on a
     * bigger surface.
     *
     * **The signed-link sheet was the fifth, and it was a missing bound.** `ProductBarcodeSheetController::show` is the one read of
     * this API with no principal to ask: its route carries `signed:relative` alone, outside both `seller_api_auth` and
     * `seller_market`, because the link is opened in the phone's browser, which holds no token. So `boundGrant()` is null there and
     * `narrowQuery()` returns the query untouched -- which is why the bound had to be a new shape,
     * {@see \App\Services\Marketplace\SellerMarketScope::narrowQueryToTheShopGrant()}, reading the SHOP's own grant by the id
     * the signature names. A staff member is held to their own rows and never past the shop's, so a bound read from the shop's
     * grant can only keep what minted the link was already allowed to mint. Two holes closed with it: a link minted inside the
     * grant printed for the rest of its ten minutes after the grant was narrowed, and `api/v2/seller`'s own
     * `barcode_generate` mints a link by the shop clause alone -- that surface is a recorded, owner-reviewed increment which may
     * name no market at all ({@see \Tests\Feature\Security\TheLegacySellerApiIsOutsideTheMarketGateTest}), so the sheet is
     * where its link can be bound. Driven both ways in
     * {@see \Tests\Feature\Security\SellerMarketRowBoundTest::test_a_signed_barcode_sheet_prints_only_a_product_of_the_granted_markets()},
     * which mints the link the way the legacy app does.
     *
     * **None is left (2026-12-23).** A figure over the shop is told to somebody who holds one of its markets as the figure of that market, so the rating,
     * the two counts and the whole visit report are narrowed, and the two name lookups with them: the name beside a figure is of the same market the
     * figure is. Driven in {@see \Tests\Feature\Security\TheFiguresOfAShopAreReadByMarketTest}.
     *
     * @return list<string>
     */
    private const STILL_UNBOUND_ELSEWHERE = [];

    /** The rows of a shop's money, orders, riders, stock and warnings: each belongs to a market, by its order, its product, its company or its currency. */
    private const A_READ_OF_THE_SHOPS_BOOKS = '/(?<![A-Za-z_])(?:Order|OrderDetail|OrderTransaction|VendorLedgerEntry|VendorPayoutRequest|WithdrawRequest|DeliveryManTransaction'
        . '|DeliverymanWallet|SellerInsight|StockMovement|ProductBatch|Review|RefundRequest|ReturnShipment|Coupon|SellerWallet)::(?!class|[A-Z])/';

    /** The bound itself, or the service that holds it for a shop's account and its warnings. */
    private const THE_BOUNDS_OF_THE_BOOKS = [
        'narrow', '->namingACurrency(', '->ofThePayouts(', '->ofTheLedger(', '->earningsInTheGrant(', 'mayReadOrder(', 'insightsInTheGrant->',
    ];

    /**
     * What reads such a row and asks nothing itself, with who asks instead.
     *
     * @var array<string, string>
     */
    private const ASKED_ELSEWHERE = [
        'LoginController::login' => 'whether the shop has a wallet row yet, at the moment of signing in: no figure is answered',
        'POSController::place_order' => 'the order this very request just wrote, for the receipt',
        'ProductController::editOrderVendorAllProducts' => 'the order being edited, whose own market narrows the shelf that is offered for it',
        'ProductController::review_list' => 'the reviews of one product, found through the granted markets first',
        'SellerController::close_withdraw_request' => 'the route is for whoever holds every market of the shop: the wallet is one',
        'SellerController::withdraw_request' => 'the same',
        'SellerController::withdraw_request_update' => 'the same',
        'SellerPayoutController::cancel' => 'the payout is refused by the market of the account it is paid from',
    ];

    public function test_every_read_of_a_shops_books_asks_whose_market_it_is_or_says_who_does(): void
    {
        $measured = [];

        foreach (glob(base_path(self::DIRECTORY) . '/{,*/}*.php', GLOB_BRACE) ?: [] as $file) {
            foreach ($this->methodsOf(file: substr($file, strlen(base_path()) + 1)) as $method => $body) {
                if (preg_match(self::A_READ_OF_THE_SHOPS_BOOKS, $body) === 1 && !$this->containsAnyOf(haystack: $body, needles: self::THE_BOUNDS_OF_THE_BOOKS)) {
                    $measured[] = basename($file, '.php') . '::' . $method;
                }
            }
        }

        sort($measured);

        $this->assertSame(array_keys(self::ASKED_ELSEWHERE), $measured, 'a read of the seller API that asks nobody whose market a row is in: bind it, or say who asks');
    }

    public function test_no_unbound_read_is_added_anywhere_else_on_the_seller_api(): void
    {
        $measured = [];

        foreach (glob(base_path(self::DIRECTORY) . '/*.php') ?: [] as $file) {
            $relative = self::DIRECTORY . '/' . basename($file);

            if ($relative === self::PRODUCTS) {
                continue;
            }

            foreach ($this->unboundReadsIn(file: $relative) as $method) {
                $measured[] = str_replace('.php', '', basename($file)) . '::' . $method;
            }
        }

        sort($measured);

        $this->assertSame(
            self::STILL_UNBOUND_ELSEWHERE,
            $measured,
            'the unbound reads of the seller API are exactly the ' . count(self::STILL_UNBOUND_ELSEWHERE) . ' this test records: a new '
            . 'one is a gap of this commit, and one that is gone is a line to delete from the list in the commit that closed it',
        );
    }

    /**
     * The bound is asked of the scope and never written out by hand. A `where('storefront_country', ...)` at a call site is a
     * second rule that cannot be changed in one place, and the market column's own name is only ever read from StorefrontCatalog.
     */
    public function test_the_product_controller_never_writes_the_market_bound_out_by_hand(): void
    {
        $source = $this->sourceOf(file: self::PRODUCTS);

        foreach (['storefront_country', 'StorefrontCatalog::COLUMN'] as $byHand) {
            $this->assertStringNotContainsString(
                $byHand,
                $source,
                "ProductController must not name the market column itself ({$byHand}): the bound is SellerMarketScope's, asked of it",
            );
        }
    }

    /**
     * `getTopSellList()` declared `array $whereIn` and applied it nowhere, so a caller that asked it to narrow was answered the
     * unbounded list. That is the one failure shape a narrowing parameter must never have, and it is what the two dashboard lists
     * of this API now depend on, so both methods are held to applying it.
     */
    public function test_the_two_dashboard_lists_apply_the_where_in_they_declare(): void
    {
        $source = $this->sourceOf(file: 'app/Repositories/ProductRepository.php');

        foreach (['getTopSellList', 'getTopRatedList'] as $method) {
            $body = $this->bodyOf(file: 'app/Repositories/ProductRepository.php', method: $method);

            $this->assertNotNull($body, "ProductRepository::{$method}() is not in the file");
            $this->assertStringContainsString('$whereIn', $body, "ProductRepository::{$method}() must take a whereIn");
            $this->assertStringContainsString(
                'keepOnly(',
                $body,
                "ProductRepository::{$method}() must APPLY the whereIn it declares: a narrowing parameter that is ignored answers "
                . 'the unbounded list to a caller that asked for a bound',
            );
        }

        $this->assertStringContainsString(
            'whereIn($query->qualifyColumn($column), $values)',
            $source,
            'the one place the whereIn is applied names the column on its own table',
        );
    }

    /** One method of a file, comments stripped, or null when the file has no such method. */
    private function bodyOf(string $file, string $method): ?string
    {
        return $this->methodsOf(file: $file)[$method] ?? null;
    }

    /** @return list<string> the methods of this file that reach a product and carry no narrowing */
    private function unboundReadsIn(string $file): array
    {
        $unbound = [];

        foreach ($this->methodsOf(file: $file) as $method => $body) {
            if (!$this->readsAProduct(body: $body)) {
                continue;
            }

            if ($this->containsAnyOf(haystack: $body, needles: self::THE_NARROWINGS)) {
                continue;
            }

            $unbound[] = $method;
        }

        sort($unbound);

        return $unbound;
    }

    /** Whether this method body reaches a product: the model by name, or one of the ways of reaching it that names no model. */
    private function readsAProduct(string $body): bool
    {
        return preg_match(self::A_PRODUCT_MODEL_READ, $body) === 1
            || $this->containsAnyOf(haystack: $body, needles: self::A_PRODUCT_READ);
    }

    private function containsAnyOf(string $haystack, array $needles): bool
    {
        foreach ($needles as $needle) {
            if (str_contains($haystack, $needle)) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, string> each method of the file, comments stripped, as far as the next method's signature */
    private function methodsOf(string $file): array
    {
        $lines = explode("\n", $this->sourceOf(file: $file));
        $signatures = [];

        foreach ($lines as $number => $line) {
            if (preg_match('/^    (?:public|private|protected|final|static|abstract)[\w |?]*function (\w+)/', $line, $found) === 1) {
                $signatures[] = [$number, $found[1]];
            }
        }

        $methods = [];

        foreach ($signatures as $index => [$from, $name]) {
            $to = $signatures[$index + 1][0] ?? count($lines);
            $methods[$name] = implode("\n", array_slice($lines, $from, $to - $from));
        }

        return $methods;
    }

    /**
     * The file with every comment and docblock replaced by the newlines it held, so only code is matched and every line keeps its
     * place. Dropping a `//` comment outright would take its trailing newline with it and join the next line onto it, which hides
     * a method signature from the line-by-line reading below.
     */
    private function sourceOf(string $file): string
    {
        $path = base_path($file);

        $this->assertFileExists($path, "{$file} is not in the tree");

        $code = '';

        foreach (token_get_all((string) file_get_contents($path)) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                $code .= str_repeat("\n", substr_count($token[1], "\n"));

                continue;
            }

            $code .= is_array($token) ? $token[1] : $token;
        }

        return $code;
    }
}
