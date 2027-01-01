<?php

namespace Tests\Feature\Security;

use App\Models\Product;
use App\Models\ProductPriceChange;
use App\Services\Marketplace\SellerMarketTotals;
use App\Services\ProductBarcodeSheetService;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Maatwebsite\Excel\Facades\Excel;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsSellerMarketWorld;
use Tests\Support\GrantsSellerMarkets;
use Tests\Support\ProviderFulfillmentsTable;
use Tests\TestCase;

/**
 * What a granted seller is actually answered, row by row (K-09, K-04.2).
 *
 * The companion of SellerMarketScopeTest and deliberately not the same test. That one proves the refusal: a request *naming* a
 * market outside the grant is refused on every surface. This one proves the narrowing: a request naming **no** market is answered
 * only the rows of the markets it holds. The distinction is the whole reason this file exists — the refusal matrix was fourteen
 * exercises of one group middleware, so removing the narrowing left it green, and a surface that answered every market passed
 * exactly like one that was bound.
 *
 * So every assertion here is about rows. Each names an id, a count or a figure that only exists in a market the token does not
 * hold, and each fails when the bound on its own surface is removed — proved by mutation, one surface at a time, not by reasoning.
 *
 * The world is the real one: a real bearer token through the real middleware chain of the real route, and the tables the
 * seller-centre screens read are built, because a controller that answers 500 on a missing table proves nothing about narrowing.
 *
 * Orders: 101 (SA), 102 (AE), 103 (KW), 104 (no record), 105 (SA, no currency). The grant under test is SA alone, which holds
 * 101, 104 and 105 — 104 because an order with no record belongs to the default market, as the whole platform reads it.
 */
class SellerMarketRowBoundTest extends TestCase
{
    use BuildsSellerMarketWorld;
    use DatabaseTransactions;
    use GrantsSellerMarkets;

    /** The orders of markets the grant under test does not hold. Neither id may appear in any answer. */
    private const ORDERS_OUTSIDE = [102, 103];

    /** The orders the grant under test holds. */
    private const ORDERS_INSIDE = [101, 104, 105];

    /** A product in a market no test grants, priced and stocked so a figure of it is unmistakable in any total. */
    private const PRODUCT_OUTSIDE = 977;

    /** The review of the product inside the grant, and the one of the product outside it. */
    private const REVIEW_INSIDE = 9551;

    private const REVIEW_OUTSIDE = 9771;

    /** The clearance setup of the shop, and the clearance row of each of its two products. */
    private const CLEARANCE_SETUP = 9601;

    private const CLEARANCE_INSIDE = 9611;

    private const CLEARANCE_OUTSIDE = 9612;

    private const PRODUCT_INSIDE = 955;

    /** A second product of the granted market, so a cart can hold a digital line that is not its last line. */
    private const SECOND_PRODUCT_INSIDE = 956;

    /** The restock request of the product in the ungranted market: the only row of the three restock endpoints that names it. */
    private const RESTOCK_OUTSIDE = 8801;

    /** One brand each side of the grant, so the restock brand list has a wrong answer to give and a right one. */
    private const BRAND_INSIDE = 61;

    private const BRAND_OUTSIDE = 62;

    private const STAFF_TOKEN = 'row-bound-staff-token-that-is-longer-than-thirty-characters';

    /** The one order status under which every order writer below runs to its write rather than refusing on a precondition. */
    private const DELIVERED_SO_THE_WRITE_IS_OTHERWISE_ALLOWED = 'delivered';

    protected function setUp(): void
    {
        parent::setUp();

        // The year of the orders of this world: the reports are read for "this year".
        $this->travelTo(now()->setDate(2026, 12, 3));
        $this->buildSellerMarketWorld();
        $this->giveOrdersTheColumnsItsWritersWrite();
        $this->createTheMarketGrantTable();
        $this->giveProductsTheirStockColumns();
        $this->createTheSellerLedger();
        $this->createTheDigitalCatalogueTables();
        $this->createTheSellerCentreTables();
        $this->createTheReviewTables();
        $this->createTheClearanceTables();

        $this->insertSellerProduct(id: self::PRODUCT_INSIDE, sellerId: self::SELLER, market: 'SA', stock: 5, unitPrice: 10);
        $this->insertSellerProduct(id: self::PRODUCT_OUTSIDE, sellerId: self::SELLER, market: self::UNGRANTED_MARKET, stock: 777, unitPrice: 99999);

        // One review on each of the shop's two products. A review carries no market of its own, so which of these a token reaches
        // is decided entirely by the product the endpoint reads through.
        DB::table('reviews')->insert([
            ['id' => self::REVIEW_INSIDE, 'product_id' => self::PRODUCT_INSIDE, 'customer_id' => 1, 'comment' => 'in the grant', 'rating' => 5, 'status' => 1],
            ['id' => self::REVIEW_OUTSIDE, 'product_id' => self::PRODUCT_OUTSIDE, 'customer_id' => 1, 'comment' => 'outside the grant', 'rating' => 1, 'status' => 1],
        ]);

        // The shop's clearance sale: one setup and one row per product. Like a review, a clearance row carries no market of
        // its own, so which of these a token reaches is decided by the product the endpoint reads through.
        DB::table('stock_clearance_setups')->insert([
            'id' => self::CLEARANCE_SETUP, 'setup_by' => 'vendor', 'user_id' => self::SELLER, 'is_active' => 1,
            'discount_type' => 'percentage', 'discount_amount' => 5,
        ]);
        DB::table('stock_clearance_products')->insert([
            [
                'id' => self::CLEARANCE_INSIDE, 'added_by' => 'vendor', 'user_id' => self::SELLER,
                'setup_id' => self::CLEARANCE_SETUP, 'product_id' => self::PRODUCT_INSIDE, 'is_active' => 1,
                'discount_type' => 'percentage', 'discount_amount' => 5,
            ],
            [
                'id' => self::CLEARANCE_OUTSIDE, 'added_by' => 'vendor', 'user_id' => self::SELLER,
                'setup_id' => self::CLEARANCE_SETUP, 'product_id' => self::PRODUCT_OUTSIDE, 'is_active' => 1,
                'discount_type' => 'percentage', 'discount_amount' => 5,
            ],
        ]);
    }

    protected function tearDown(): void
    {
        // The clock is put back whether or not a case moved it: a frozen clock left behind narrows the next test's
        // windows, and a suite that passes only when it runs first is worse than one that fails.
        Carbon::setTestNow();

        // Created by one case only, and dropped whether or not that case reached its own last line.
        Schema::dropIfExists('provider_fulfillments');

        // The same, for the recorder's table: one case needs it there and one needs it absent, so neither setUp nor tearDown
        // may assume which.
        Schema::dropIfExists('product_price_changes');

        $this->dropTheSellerCentreTables();
        $this->dropTheMarketGrantTable();
        $this->tearDownSellerMarketWorld();

        parent::tearDown();
    }

    /** The grant under test: Saudi Arabia and nothing else, with the switch on. */
    private function grantSaudiAlone(): void
    {
        $this->switchMarketScopesOn();
        $this->grantMarket(sellerId: self::SELLER, market: 'SA');
    }

    /**
     * Every shape of reading one order by its id. Each is a route of its own, and before this each answered 200 with another
     * market's record while `orders/list` on the same token refused it.
     *
     * The last was added when the source census was corrected rather than when a bound was: `OrderController::details` and
     * `::shipmentHolds` already refused on `SellerMarketScope::mayReadOrder()`, and
     * {@see \Tests\Unit\Architecture\TheSellerApiNarrowsEveryProductReadToTheGrantedMarketsTest} had been reading
     * `OrderDetail::ofSeller()` as a product read with no narrowing. `details` has exactly one route of its own
     * (`routes/rest_api/v3/seller.php:229`, `orders/{id}`) -- measured: `orders/details/{id}` is not one, because
     * `products/details/{id}` at line 179 belongs to the product controller.
     *
     * @return array<string, array{0: string}>
     */
    public static function singleOrderReads(): array
    {
        return [
            'the order detail' => ['%d'],
            'its financial breakdown' => ['%d/breakdown'],
            'its invoice' => ['%d/invoice'],
            'why its shipment is held' => ['%d/shipment-holds'],
            'its parcels' => ['%d/parcels'],
        ];
    }

    #[DataProvider('singleOrderReads')]
    public function test_reading_one_order_by_its_id_reaches_only_the_granted_markets(string $shape): void
    {
        $this->grantSaudiAlone();

        foreach (self::ORDERS_INSIDE as $orderId) {
            $this->sellerApi('get', 'orders/' . sprintf($shape, $orderId))
                ->assertStatus(200);
        }

        foreach (self::ORDERS_OUTSIDE as $orderId) {
            $answer = $this->sellerApi('get', 'orders/' . sprintf($shape, $orderId));

            $answer->assertStatus(404);
            $this->assertStringNotContainsString(
                'ref-' . $orderId,
                $answer->getContent(),
                "orders/{$shape} must carry nothing of an order in a market the token was not granted",
            );
        }
    }

    /**
     * The reason a shipment is held is written by the dispatcher and says why a seller's parcel has not left. It belongs to the
     * order, so a token granted Saudi alone must not be told why a Kuwaiti order of the same shop is held -- and a 404 alone
     * would not show that: `SellerHeldShipments::ofOrder()` answers an empty list when the table is absent, so a case with no
     * held rows at all passes whether the bound is there or not. This one puts a hold on each side of the grant and names the
     * text.
     */
    public function test_the_reason_a_shipment_is_held_is_told_only_for_the_granted_markets(): void
    {
        $this->grantSaudiAlone();
        ProviderFulfillmentsTable::createFresh();

        DB::table('provider_fulfillments')->insert([
            ProviderFulfillmentsTable::aShipmentOf(orderId: 101, holdReason: 'held_inside_the_grant'),
            ProviderFulfillmentsTable::aShipmentOf(orderId: 102, holdReason: 'held_outside_the_grant'),
        ]);

        $inside = $this->sellerApi('get', 'orders/101/shipment-holds');

        $inside->assertStatus(200);
        $this->assertSame(
            ['held_inside_the_grant'],
            array_column((array) $inside->json('holds'), 'reason_code'),
            'the hold of an order the grant reaches is told',
        );

        $outside = $this->sellerApi('get', 'orders/102/shipment-holds');

        $outside->assertStatus(404);
        $this->assertStringNotContainsString(
            'held_outside_the_grant',
            $outside->getContent(),
            'why another market\'s shipment is held is not told to a token that was not granted that market',
        );
    }

    public function test_the_order_detail_answers_exactly_the_orders_the_order_list_answers(): void
    {
        $this->grantSaudiAlone();

        $listed = array_column((array) $this->sellerApi('post', 'orders/list', ['limit' => 50, 'offset' => 1])->json('orders'), 'id');

        $readable = [];
        foreach ([101, 102, 103, 104, 105] as $orderId) {
            if ($this->sellerApi('get', "orders/{$orderId}")->status() === 200) {
                $readable[] = $orderId;
            }
        }

        sort($listed);
        $this->assertSame(
            $listed,
            $readable,
            'the orders that can be opened one by one are the orders the list offers, with nothing reachable past it',
        );
    }

    public function test_forcing_a_status_onto_an_order_of_another_market_changes_nothing(): void
    {
        $this->grantSaudiAlone();

        $answer = $this->sellerApi('put', 'orders/order-detail-status/102', ['id' => 102, 'order_status' => 'canceled']);

        $answer->assertStatus(404);
        $this->assertSame(
            'pending',
            DB::table('orders')->where('id', 102)->value('order_status'),
            'an order of a market outside the grant keeps the status it had',
        );
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function singleProductReads(): array
    {
        return [
            'the edit form' => ['get', 'products/edit/%d'],
            'the review list' => ['get', 'products/review-list/%d'],
        ];
    }

    #[DataProvider('singleProductReads')]
    public function test_reading_one_product_by_its_id_reaches_only_the_granted_markets(string $method, string $shape): void
    {
        $this->grantSaudiAlone();

        $this->sellerApi($method, sprintf($shape, self::PRODUCT_INSIDE))->assertStatus(200);

        $answer = $this->sellerApi($method, sprintf($shape, self::PRODUCT_OUTSIDE));

        $answer->assertStatus(404);
        $this->assertStringNotContainsString('99999', $answer->getContent(), "{$shape} must carry no figure of another market's product");
    }

    /**
     * The two catalogue lists a shop reaches by naming its own id. They are not `products/list`, they carry the whole product
     * row, and the market bound had not been put on either of them — found by enumerating the route file rather than the screens.
     *
     * @return array<string, array{0: string}>
     */
    public static function catalogueListsReachedByShopId(): array
    {
        return ['the whole catalogue' => ['all-products'], 'the catalogue an order edit picks from' => ['edit-order-all-products']];
    }

    #[DataProvider('catalogueListsReachedByShopId')]
    public function test_a_catalogue_list_reached_by_the_shops_own_id_holds_only_the_granted_markets(string $list): void
    {
        $this->grantSaudiAlone();

        $answer = $this->sellerApi('get', 'products/' . self::SELLER . '/' . $list . '?limit=50&offset=1');

        $answer->assertStatus(200);
        $this->assertSame(
            [self::PRODUCT_INSIDE],
            array_column((array) $answer->json('products'), 'id'),
            "products/{$list} must hold the granted market and nothing else",
        );
    }

    /**
     * The shop's review surface: a list and two writes, each of which reached a review through the shop clause alone
     * (`Product::ofSeller()`, or `added_by`/`user_id` written out), so a token granted one market read and altered the reviews of
     * the shop's products in every other market. A review hangs off a product and carries no market itself, which is why these
     * three could not be closed by the route gate: the gate refuses a request that NAMES an ungranted market and this one names
     * none.
     */
    public function test_the_review_list_holds_only_the_granted_markets_reviews(): void
    {
        $this->grantSaudiAlone();

        $answer = $this->sellerApi('get', 'shop-product-reviews?limit=50&offset=1');

        $answer->assertStatus(200);
        $this->assertSame(
            [self::REVIEW_INSIDE],
            array_column((array) $answer->json('reviews'), 'id'),
            'the review list must hold the granted market and nothing else',
        );
    }

    /**
     * The same list with a search term, which is a second query of its own and had the same hole twice over: the product-id list
     * the term is resolved to, and the `whereHas` the reviews are read through. The term is a word in BOTH products' names
     * (`insertSellerProduct` names them "Product <id>"), so what narrows the answer is the bound and not the search.
     */
    public function test_the_searched_review_list_holds_only_the_granted_markets_reviews(): void
    {
        $this->grantSaudiAlone();

        $answer = $this->sellerApi('get', 'shop-product-reviews?limit=50&offset=1&search=Product');

        $answer->assertStatus(200);
        $this->assertSame(
            [self::REVIEW_INSIDE],
            array_column((array) $answer->json('reviews'), 'id'),
            'the searched review list must hold the granted market and nothing else',
        );
    }

    /** The older list decoded the pictures a second time and answered 500 for a review that had one. */
    public function test_the_older_review_list_holds_the_pictures_of_a_review(): void
    {
        DB::table('reviews')->where('id', self::REVIEW_INSIDE)->update(['attachment' => json_encode(['worn.webp'])]);

        $this->assertSame(['worn.webp'], collect($this->legacySellerApi('get', 'shop-product-reviews')->assertStatus(200)->json())->firstWhere('id', self::REVIEW_INSIDE)['attachment']);
    }

    public function test_approving_a_review_of_another_market_changes_nothing(): void
    {
        $this->grantSaudiAlone();

        $this->sellerApi('get', 'shop-product-reviews-status?id=' . self::REVIEW_INSIDE . '&status=0')->assertStatus(200);
        $this->assertSame(0, (int) DB::table('reviews')->where('id', self::REVIEW_INSIDE)->value('status'));

        $this->sellerApi('get', 'shop-product-reviews-status?id=' . self::REVIEW_OUTSIDE . '&status=0')->assertStatus(404);
        $this->assertSame(
            1,
            (int) DB::table('reviews')->where('id', self::REVIEW_OUTSIDE)->value('status'),
            "a review of a market outside the grant keeps the status it had",
        );
    }

    public function test_replying_to_a_review_of_another_market_writes_no_reply(): void
    {
        $this->grantSaudiAlone();

        $this->sellerApi('post', 'shop-product-reviews-reply', ['review_id' => self::REVIEW_INSIDE, 'reply_text' => 'thank you'])
            ->assertStatus(200);
        $this->assertSame(1, DB::table('review_replies')->where('review_id', self::REVIEW_INSIDE)->count());

        $this->sellerApi('post', 'shop-product-reviews-reply', ['review_id' => self::REVIEW_OUTSIDE, 'reply_text' => 'thank you'])
            ->assertStatus(404);
        $this->assertSame(
            0,
            DB::table('review_replies')->where('review_id', self::REVIEW_OUTSIDE)->count(),
            'a reply is not written to a review of a market the token cannot read',
        );
    }

    /**
     * The shop's clearance sale: a list, three writes that each name one product, and a delete that names none.
     *
     * Every one of them reached its row through `added_by`/`user_id` -- the shop clause -- and a clearance row names a product
     * rather than a market, so a token granted Saudi alone read, altered and DELETED the clearance rows of the shop's products
     * in every other market. The shop-wide delete is the worst of the five: one call took another market's prices off sale.
     */
    public function test_the_clearance_list_holds_only_the_granted_markets_rows(): void
    {
        $this->grantSaudiAlone();

        $answer = $this->sellerApi('get', 'clearance-sale/product-list?limit=50&offset=1');

        $answer->assertStatus(200);
        $this->assertSame(
            [self::CLEARANCE_INSIDE],
            array_column((array) $answer->json('products'), 'id'),
            'the clearance list must hold the granted market and nothing else',
        );
        $this->assertSame(1, $answer->json('total_size'), 'the count answered is the count of the rows answered');
    }

    public function test_putting_a_product_of_another_market_on_clearance_writes_nothing(): void
    {
        $this->grantSaudiAlone();
        DB::table('stock_clearance_products')->delete();

        $this->sellerApi('post', 'clearance-sale/product-add', [
            'products' => [['id' => self::PRODUCT_OUTSIDE, 'discount_amount' => 5, 'discount_type' => 'percentage']],
        ])->assertStatus(404);

        $this->assertSame(
            0,
            DB::table('stock_clearance_products')->count(),
            'a product of a market outside the grant is not put on clearance: a clearance row moves a price',
        );
    }

    public function test_a_shop_that_never_set_the_terms_of_its_sale_is_told_so_and_not_that_the_product_was_added(): void
    {
        $this->grantSaudiAlone();
        DB::table('stock_clearance_products')->delete();
        DB::table('stock_clearance_setups')->delete();

        $this->sellerApi('post', 'clearance-sale/product-add', [
            'products' => [['id' => self::PRODUCT_INSIDE, 'discount_amount' => 5, 'discount_type' => 'percentage']],
        ])->assertOk()->assertJson(['status' => false, 'message' => translate('please_setup_the_configuration_first')]);
    }

    /**
     * @return array<string, array{0: string, 1: array<string, mixed>}>
     */
    public static function clearanceWritesThatNameOneProduct(): array
    {
        return [
            'the status switch' => ['product-status-update', ['is_active' => 0]],
            'the discount write' => ['product-discount-update', ['discount_amount' => 50, 'discount_type' => 'percentage']],
            'the delete' => ['product-delete', []],
        ];
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('clearanceWritesThatNameOneProduct')]
    public function test_a_clearance_write_naming_another_markets_product_changes_nothing(string $route, array $payload): void
    {
        $this->grantSaudiAlone();

        $this->sellerApi('post', 'clearance-sale/' . $route, $payload + ['product_id' => self::PRODUCT_OUTSIDE])
            ->assertStatus(404);

        $row = DB::table('stock_clearance_products')->where('id', self::CLEARANCE_OUTSIDE)->first();

        $this->assertNotNull($row, 'the clearance row of a market outside the grant is still there');
        $this->assertSame(1, (int) $row->is_active, 'it is still on sale');
        $this->assertSame(5.0, (float) $row->discount_amount, 'it still carries the discount it carried');
    }

    public function test_removing_every_clearance_product_removes_only_the_granted_markets(): void
    {
        $this->grantSaudiAlone();

        $this->sellerApi('post', 'clearance-sale/all-product-delete')->assertStatus(200);

        $this->assertSame(
            [self::CLEARANCE_OUTSIDE],
            DB::table('stock_clearance_products')->orderBy('id')->pluck('id')->map(fn (mixed $id): int => (int) $id)->all(),
            '"remove every clearance product" is the granted markets\' every, and not the shop\'s: one call took the prices '
            . 'of every other market off sale',
        );
    }

    public function test_deleting_a_product_of_another_market_leaves_it_where_it_is(): void
    {
        $this->grantSaudiAlone();

        $this->sellerApi('delete', 'products/delete/' . self::PRODUCT_OUTSIDE)->assertStatus(404);

        $this->assertTrue(
            Product::withoutGlobalScopes()->whereKey(self::PRODUCT_OUTSIDE)->exists(),
            'a product of a market outside the grant is not deleted by a token that cannot even read it',
        );
    }

    /**
     * Every v3 seller product endpoint that reaches ONE product by an id the caller names, and that asked the shop clause alone.
     *
     * Eight of the controller's twenty-two product reads go through `productOfThisShop()`, which narrows by market; these asked
     * `['added_by' => 'seller', 'user_id' => $seller->id]` -- or `ofSeller()`, or `ownsProduct()`, which is the same clause -- and
     * nothing else, so a token granted SA alone reached, changed and deleted the rows of markets the shop was never granted. The
     * route is not the gap: all eleven sit inside the `['seller_api_auth', 'seller_market']` group, which is why the route-table
     * census ({@see SellerMarketGateCoversTheWholeSellerApiTest}) is green on every one of them, and why this had to be measured
     * on the answers.
     *
     * `Product`'s global market scope is not a backstop either: {@see \App\Models\Scopes\SellerMarketProductScope} narrows the
     * VENDOR PANEL's reads and says so -- "It does nothing for a request ... of the seller APIs: the API narrows query by query".
     * `ProductRepository` holds no market narrowing at all.
     *
     * @return array<string, array{0: string, 1: string, 2: array<string, mixed>}>
     */
    public static function productEndpointsThatNameOneProduct(): array
    {
        $outside = self::PRODUCT_OUTSIDE;

        return [
            'the barcode sheet' => ['get', 'products/barcode/generate?id=' . $outside . '&quantity=24', []],
            'the status switch' => ['put', 'products/status-update', ['id' => $outside, 'status' => 0]],
            'the stock write' => ['put', 'products/quantity-update', ['product_id' => $outside, 'current_stock' => 0]],
            'the restock stock write' => ['post', 'products/restock-request-stock-update', ['product_id' => $outside, 'current_stock' => 0]],
            'the image delete' => ['get', 'products/delete-image?id=' . $outside . '&color=&name=second.png', []],
            'the preview-file delete' => ['get', 'products/delete-preview-file?product_id=' . $outside, []],
            'the digital-file delete' => ['post', 'products/delete-digital-product', ['product_id' => $outside, 'variant_key' => 'only']],
            'the restock-request delete' => ['get', 'products/restock-request-delete?id=' . self::RESTOCK_OUTSIDE, []],
        ];
    }

    #[DataProvider('productEndpointsThatNameOneProduct')]
    public function test_naming_a_product_of_another_market_is_refused_by_every_product_endpoint(string $method, string $uri, array $payload): void
    {
        $this->grantSaudiAlone();
        $this->giveTheOutsideProductSomethingToLose();

        $answer = $this->sellerApi($method, $uri, $payload);

        $this->assertNotSame(200, $answer->status(), "{$uri} must not answer a product of a market outside the grant");
        $this->assertStringNotContainsString('99999', $answer->getContent(), "{$uri} must carry no figure of another market's product");
        $this->assertStringNotContainsString('CODE' . self::PRODUCT_OUTSIDE, $answer->getContent(), "{$uri} must carry no code of another market's product");
    }

    /**
     * The same eleven endpoints again, from the other side: not what they ANSWER but what they LEAVE BEHIND. Seven of them write,
     * and a refusal that answers 404 after the write has already happened is no refusal at all -- which is what the three
     * `getFirstWhere` writers did, because they re-read the row by its id alone and updated that.
     */
    public function test_writing_to_a_product_of_another_market_changes_nothing(): void
    {
        $this->grantSaudiAlone();
        $this->giveTheOutsideProductSomethingToLose();

        $this->sellerApi('put', 'products/status-update', ['id' => self::PRODUCT_OUTSIDE, 'status' => 0]);
        $this->sellerApi('put', 'products/quantity-update', ['product_id' => self::PRODUCT_OUTSIDE, 'current_stock' => 0]);
        $this->sellerApi('post', 'products/restock-request-stock-update', ['product_id' => self::PRODUCT_OUTSIDE, 'current_stock' => 1]);
        $this->sellerApi('get', 'products/delete-image?id=' . self::PRODUCT_OUTSIDE . '&color=&name=second.png');
        $this->sellerApi('get', 'products/delete-preview-file?product_id=' . self::PRODUCT_OUTSIDE);
        $this->sellerApi('post', 'products/delete-digital-product', ['product_id' => self::PRODUCT_OUTSIDE, 'variant_key' => 'only']);
        $this->sellerApi('get', 'products/restock-request-delete?id=' . self::RESTOCK_OUTSIDE);

        $product = (array) DB::table('products')->where('id', self::PRODUCT_OUTSIDE)->first();

        $this->assertSame(1, (int) $product['status'], 'the status of another market\'s product is not switched off');
        $this->assertSame(777, (int) $product['current_stock'], 'the shelf of another market\'s product is not rewritten');
        $this->assertCount(2, json_decode((string) $product['images']) ?? [], 'an image of another market\'s product is not deleted');
        $this->assertSame('preview.png', $product['preview_file'], 'the preview file of another market\'s product is not cleared');
        $this->assertSame(
            'digital.zip',
            DB::table('digital_product_variations')->where('product_id', self::PRODUCT_OUTSIDE)->value('file'),
            'the digital file of another market\'s product is not cleared',
        );
        $this->assertTrue(
            DB::table('restock_products')->where('id', self::RESTOCK_OUTSIDE)->exists(),
            'the restock request of another market\'s product is not deleted',
        );
    }

    /**
     * The product lists of the same controller that name no product at all. Each reads the shop clause alone, so each answered the
     * whole shop across every market, and each needs its own setup to put the outside product in range -- a list that answers an
     * empty page proves nothing about narrowing.
     *
     * Two of the six are driven elsewhere. `products/restock-request-brands-list` answers brand ids rather than products, so it has
     * its own case below. `products/most-popular-product` cannot be driven on SQLite at all: `ProductRepository::getTopRatedList()`
     * puts `having('reviews_count', '>', 0)` on a query with no `group by`, which MySQL and MariaDB accept and SQLite refuses --
     * "HAVING clause on a non-aggregate query", a 500 before the narrowing is reached. The bound is still put on it, and
     * {@see TheSellerApiNarrowsEveryProductReadToTheGrantedMarketsTest} is what proves it is there.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function productListsThatNameNoProduct(): array
    {
        return [
            'the stock-out list' => ['get', 'products/stock-out-list?limit=50&offset=1'],
            'the stock-limit status' => ['get', 'products/stock-limit-status'],
            'the top sellers' => ['get', 'products/top-selling-product?limit=50&offset=1'],
            'the top sellers of a call that names no page' => ['get', 'products/top-selling-product'],
            'the restock-request list' => ['post', 'products/restock-request-list?limit=50&offset=1'],
        ];
    }

    #[DataProvider('productListsThatNameNoProduct')]
    public function test_a_product_list_holds_only_the_granted_markets(string $method, string $uri): void
    {
        $this->grantSaudiAlone();
        $this->giveTheOutsideProductSomethingToLose();
        $this->putTheOutsideProductInRangeOfEveryList();

        $answer = $this->sellerApi($method, $uri);

        $answer->assertStatus(200);
        $this->assertStringNotContainsString('99999', $answer->getContent(), "{$uri} must carry no figure of another market's product");
        $this->assertStringNotContainsString('"id":' . self::PRODUCT_OUTSIDE, $answer->getContent(), "{$uri} must name no product of another market");
    }

    public function test_a_restock_request_is_found_by_the_name_of_its_product_in_either_language(): void
    {
        $this->grantSaudiAlone();
        $this->putTheOutsideProductInRangeOfEveryList();
        $this->giveEachProductItsOwnBrandAndARestockRequest();
        DB::table('products')->where('id', self::PRODUCT_INSIDE)->update(['name' => 'Hair oil']);
        DB::table('translations')->insert(['product_id' => 0, 'translationable_type' => 'App\Models\Product', 'translationable_id' => self::PRODUCT_INSIDE, 'locale' => 'sa', 'key' => 'name', 'value' => 'زيت للشعر']);
        $found = fn (string $searched): array => array_column((array) $this->sellerApi('post', 'products/restock-request-list?limit=50&offset=1', ['search' => $searched])->assertOk()->json('data'), 'product_id');

        $this->assertSame([[self::PRODUCT_INSIDE], [self::PRODUCT_INSIDE], []], [$found('Hair'), $found('زيت'), $found('nothing of the kind')]);
    }

    /** A seller of both markets who chose one is shown that one on every list, as on the product list and at the till, and moves nothing of the other. */
    public function test_a_list_shows_a_seller_of_two_markets_the_one_they_chose(): void
    {
        $this->grantSaudiAlone();
        $outside = (string) DB::table('products')->where('id', self::PRODUCT_OUTSIDE)->value('storefront_country');
        $this->grantMarket(sellerId: self::SELLER, market: $outside);
        $this->giveTheOutsideProductSomethingToLose();
        $this->putTheOutsideProductInRangeOfEveryList();
        $this->giveEachProductItsOwnBrandAndARestockRequest();

        foreach ([...self::productListsThatNameNoProduct(), 'the clearance sale' => ['get', 'clearance-sale/product-list?limit=50&offset=1']] as $name => [$method, $uri]) {
            $inside = $this->sellerApi($method, $uri, headers: [StorefrontResolver::HEADER => 'SA'])->assertOk()->getContent();
            $this->assertStringNotContainsString('"id":' . self::PRODUCT_OUTSIDE, $inside, "{$name}: Saudi Arabia was chosen");
            $this->flushHeaders();
            $there = $this->sellerApi($method, $uri, headers: [StorefrontResolver::HEADER => $outside])->assertOk()->getContent();
            $this->assertStringContainsString('"id":' . self::PRODUCT_OUTSIDE, $there, "{$name}: the other market was chosen");
            $this->assertStringNotContainsString('"id":' . self::PRODUCT_INSIDE . ',', $there, "{$name}: and Saudi Arabia is left out");
            $this->flushHeaders();
        }

        Schema::hasColumn('orders', 'checked') || Schema::table('orders', static fn (Blueprint $table) => $table->boolean('checked')->default(0));
        $activities = $this->sellerApi('get', 'seller-center/analytics/activities', headers: [StorefrontResolver::HEADER => 'SA'])->assertOk();
        $this->assertSame([count(self::ORDERS_INSIDE), 1], [$activities->json('new_order_count'), $activities->json('restock_product_count')]);

        $this->flushHeaders();
        $this->sellerApi('post', 'clearance-sale/all-product-delete', headers: [StorefrontResolver::HEADER => $outside])->assertOk();
        $this->assertSame([self::PRODUCT_INSIDE], DB::table('stock_clearance_products')->pluck('product_id')->all(), 'the sale that is not on the screen is kept');
    }

    /**
     * The restock brand list, which answers brand ids and not products, so the assertion above would not see it leak. It reads the
     * restock requests of the shop, looks their products up, and answers the brands of those products with a count of how many
     * requests each brand holds -- so with no bound it told a shop granted SA alone which brands it restocks in every other market.
     */
    public function test_the_restock_brand_list_names_only_the_brands_of_the_granted_markets(): void
    {
        $this->grantSaudiAlone();
        $this->giveTheOutsideProductSomethingToLose();
        $this->giveEachProductItsOwnBrandAndARestockRequest();

        $answer = $this->sellerApi('get', 'products/restock-request-brands-list');

        $answer->assertStatus(200);
        $this->assertSame(
            [self::BRAND_INSIDE],
            array_column((array) $answer->json('brands'), 'id'),
            'the restock brand list names the brands of the granted markets and no others',
        );
    }

    public function test_a_staff_member_who_may_see_products_reads_the_restock_requests_as_the_owner_does(): void
    {
        $this->grantSaudiAlone();
        $this->giveTheOutsideProductSomethingToLose();
        $this->giveEachProductItsOwnBrandAndARestockRequest();
        $token = str_repeat('s', 50);
        $this->insertStaff(self::SELLER, $this->insertRole(self::SELLER, 'Catalogue reader', ['products.view']), $token);

        $this->sellerApi('get', 'products/restock-request-brands-list', token: $token)
            ->assertStatus(200)
            ->assertExactJson((array) $this->sellerApi('get', 'products/restock-request-brands-list')->json());
    }

    public function test_a_quantity_that_names_no_product_is_refused_in_words(): void
    {
        foreach (['put' => 'products/quantity-update', 'post' => 'products/restock-request-stock-update'] as $method => $uri) {
            $this->sellerApi($method, $uri, ['current_stock' => 3])->assertStatus(403)->assertJsonStructure(['message']);
        }
    }

    /**
     * Gives the product in the ungranted market every row the seven writers above would take away, so each write has something to
     * lose and the assertion that it lost nothing means something. Two images and not one: the image delete refuses to remove the
     * last one of a product, so a single-image row would be refused for a reason that is not the market.
     */
    private function giveTheOutsideProductSomethingToLose(): void
    {
        DB::table('products')->where('id', self::PRODUCT_OUTSIDE)->update([
            'images' => json_encode(['first.png', 'second.png']),
            'preview_file' => 'preview.png',
        ]);

        DB::table('digital_product_variations')->insert([
            'product_id' => self::PRODUCT_OUTSIDE, 'variant_key' => 'only', 'sku' => 'SKU-OUTSIDE',
            'price' => 99999, 'file' => 'digital.zip', 'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('restock_products')->insert([
            'id' => self::RESTOCK_OUTSIDE, 'product_id' => self::PRODUCT_OUTSIDE, 'variant' => null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * Each list answers a different slice, so the outside product is put in range of all of them at once: below the shelf limit
     * for the two stock screens, sold and delivered for the top sellers, reviewed for the most popular, and the restock row above
     * covers the last two. The granted product is lifted clear of the stock limit so the stock-limit screen answers ONE product --
     * the shape that returns the whole row, which is where that screen leaks.
     */
    private function putTheOutsideProductInRangeOfEveryList(): void
    {
        DB::table('sellers')->where('id', self::SELLER)->update(['stock_limit' => 10]);
        DB::table('products')->where('id', self::PRODUCT_OUTSIDE)->update(['current_stock' => 0]);
        DB::table('products')->where('id', self::PRODUCT_INSIDE)->update(['current_stock' => 50]);

        $this->deliverOneLine(orderId: 102, productId: self::PRODUCT_OUTSIDE, price: 99999, discount: 0);

        // The columns this world's reviews table has, and no more: the most-popular list is ordered by `reviews_count`
        // and discards a product with none, so one row of any rating puts the outside product in its range.
        DB::table('reviews')->insert([
            'product_id' => self::PRODUCT_OUTSIDE, 'customer_id' => 1,
            'rating' => 5, 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** One brand each and one restock request each, so the brand list has a right answer that is not the empty list. */
    private function giveEachProductItsOwnBrandAndARestockRequest(): void
    {
        foreach ([self::BRAND_INSIDE => 'Granted brand', self::BRAND_OUTSIDE => 'Ungranted brand'] as $id => $name) {
            // `product_id` is not nullable in this world's catalogue tables and a brand has no product of its own.
            DB::table('brands')->insert(['id' => $id, 'product_id' => 0, 'name' => $name, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        }

        DB::table('products')->where('id', self::PRODUCT_INSIDE)->update(['brand_id' => self::BRAND_INSIDE]);
        DB::table('products')->where('id', self::PRODUCT_OUTSIDE)->update(['brand_id' => self::BRAND_OUTSIDE]);

        DB::table('restock_products')->insert([
            'id' => self::RESTOCK_OUTSIDE + 1, 'product_id' => self::PRODUCT_INSIDE, 'variant' => null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_the_order_report_answers_the_same_orders_as_the_order_list(): void
    {
        $this->grantSaudiAlone();

        $listed = array_column((array) $this->sellerApi('post', 'orders/list', ['limit' => 50, 'offset' => 1])->json('orders'), 'id');
        $reported = array_column((array) $this->sellerApi('get', 'seller-center/reports/orders')->json('orders.orders'), 'id');

        sort($listed);
        sort($reported);

        $this->assertSame($listed, $reported, 'the report is the list, not a way around it');
        $this->assertSame(self::ORDERS_INSIDE, $reported, 'and it is the granted markets');
    }

    public function test_the_product_report_and_the_stock_report_see_only_the_granted_markets(): void
    {
        $this->grantSaudiAlone();

        $products = array_column((array) $this->sellerApi('get', 'seller-center/reports/products')->json('products.products'), 'id');
        $stock = array_column((array) $this->sellerApi('get', 'seller-center/reports/stock')->json('products'), 'id');

        $this->assertSame([self::PRODUCT_INSIDE], $products, 'the product report holds the granted market and nothing else');
        $this->assertSame([self::PRODUCT_INSIDE], $stock, 'and so does the stock report');
    }

    public function test_the_exported_order_sheet_carries_only_the_granted_markets(): void
    {
        $this->grantSaudiAlone();
        Excel::fake();

        $this->sellerApi('get', 'seller-center/reports/orders/export')->assertStatus(200);
        $sheet = $this->exportedSheet('order-report.xlsx');

        foreach (self::ORDERS_INSIDE as $orderId) {
            $this->assertStringContainsString((string) $orderId, $sheet, "the sheet carries order {$orderId}");
        }

        foreach (self::ORDERS_OUTSIDE as $orderId) {
            $this->assertStringNotContainsString(
                (string) $orderId,
                $sheet,
                "an export file must not carry order {$orderId} off the platform: its market was never granted",
            );
        }
    }

    public function test_the_exported_product_sheet_carries_only_the_granted_markets(): void
    {
        $this->grantSaudiAlone();
        Excel::fake();

        $this->sellerApi('get', 'seller-center/reports/products/export')->assertStatus(200);
        $sheet = $this->exportedSheet('product-report.xlsx');

        $this->assertStringContainsString('Product ' . self::PRODUCT_INSIDE, $sheet, 'the sheet carries the granted market\'s product');
        $this->assertStringNotContainsString('Product ' . self::PRODUCT_OUTSIDE, $sheet, 'and carries no product of a market outside the grant');
        $this->assertStringNotContainsString('99999', $sheet, 'nor its price');
    }

    public function test_the_exported_stock_sheet_carries_only_the_granted_markets(): void
    {
        $this->grantSaudiAlone();
        Excel::fake();

        $this->sellerApi('get', 'seller-center/reports/stock/export')->assertStatus(200);
        $sheet = $this->exportedSheet('product-stock-report.xlsx');

        $this->assertStringContainsString('Product ' . self::PRODUCT_INSIDE, $sheet, 'the sheet carries the granted market\'s product');
        $this->assertStringNotContainsString('777', $sheet, 'and no stock level of a market outside the grant');
    }

    public function test_a_report_of_two_currencies_refuses_the_one_total_and_gives_each_its_own(): void
    {
        $this->switchMarketScopesOn();
        $this->grantMarket(sellerId: self::SELLER, market: 'SA');
        $this->grantMarket(sellerId: self::SELLER, market: 'AE');

        $report = $this->sellerApi('get', 'seller-center/reports/orders')->assertStatus(200)->json();

        $this->assertNull($report['amounts'], 'riyals and dirhams are not one amount');
        $this->assertNull($report['payments'], 'nor one payment total');
        $this->assertNull($report['chart']['values'], 'nor one series');
        $this->assertSame(SellerMarketTotals::CURRENCIES_DIFFER, $report['totals_refused_because'], 'and the reason is in the answer');

        $byCurrency = collect($report['amounts_by_currency'])->keyBy('currency_code');
        $this->assertSame(610.0, (float) $byCurrency['SAR']['due'], 'the riyal orders keep their own real figure');
        $this->assertSame(202.0, (float) $byCurrency['AED']['due'], 'and the dirham order keeps its own');
        $this->assertStringNotContainsString('812', json_encode($report), 'the sum of the two is nowhere in the answer');
    }

    public function test_one_currency_is_answered_with_the_one_total_exactly_as_before(): void
    {
        $this->grantSaudiAlone();

        $report = $this->sellerApi('get', 'seller-center/reports/orders')->assertStatus(200)->json();

        $this->assertSame(610.0, (float) $report['amounts']['due'], 'a single-currency period keeps the figure it always printed');
        $this->assertArrayNotHasKey('totals_refused_because', $report, 'and says nothing about a refusal that did not happen');
        $this->assertIsArray($report['chart']['values'], 'and keeps its series');
    }

    /**
     * The product report, which was left out of the per-currency rule entirely while the controller's own docblock asserted
     * that "no screen here adds two currencies". It answered `sold_amount` 1200 — a thousand riyals plus two hundred dirhams —
     * and `discount_given` 10, which is 7 plus 3.
     */
    public function test_the_product_report_refuses_the_one_money_figure_and_keeps_the_count(): void
    {
        $this->sellInTwoCurrencies();

        $report = $this->sellerApi('get', 'seller-center/reports/products')->assertStatus(200)->json();

        $this->assertNull($report['totals']['sold_amount'], 'a thousand riyals and two hundred dirhams are not 1200');
        $this->assertNull($report['totals']['discount_given'], 'nor are 7 riyals and 3 dirhams 10');
        $this->assertSame(2.0, (float) $report['totals']['sold_quantity'], 'but two units sold are two units sold: a count is not money');
        $this->assertSame(SellerMarketTotals::CURRENCIES_DIFFER, $report['totals_refused_because']);

        $byCurrency = collect($report['totals_by_currency'])->keyBy('currency_code');
        $this->assertSame(1000.0, (float) $byCurrency['SAR']['sold_amount'], 'the riyal sale keeps its own real figure');
        $this->assertSame(7.0, (float) $byCurrency['SAR']['discount_given']);
        $this->assertSame(200.0, (float) $byCurrency['AED']['sold_amount'], 'and the dirham sale keeps its own');
        $this->assertSame(3.0, (float) $byCurrency['AED']['discount_given']);
        $this->assertStringNotContainsString('1200', json_encode($report['totals']), 'and the sum of the two is not in the totals');
    }

    /**
     * The three ledger screens that printed one number over two currencies. The briefing was the worst of them: it printed the
     * riyal-plus-dirham total **under the currency code SAR**, which reads as a checked figure rather than an unlabelled one.
     *
     * @return array<string, array{0: string, 1: string, 2: list<string>}>
     */
    public static function ledgerBalanceScreens(): array
    {
        return [
            'the shop overview' => ['seller-center/overview', 'finance', ['available', 'balance', 'withdrawable']],
            'the payout screen' => ['seller-center/payouts', '', ['balances', 'withdrawable']],
            'the daily briefing' => ['seller-center/control-tower/briefing', 'balance', ['currency', 'pending', 'withdrawable']],
        ];
    }

    #[DataProvider('ledgerBalanceScreens')]
    public function test_a_ledger_screen_of_two_currencies_refuses_the_one_balance(string $uri, string $block, array $withheld): void
    {
        $this->grantSaudiAlone();
        $this->grantMarket(sellerId: self::SELLER, market: 'AE');
        $this->insertLedgerEntry(sellerId: self::SELLER, currency: 'SAR', credit: 100, debit: 0);
        $this->insertASaleOnTheLedger(sellerId: self::SELLER, currency: 'AED', credit: 40);

        $answer = $this->sellerApi('get', $uri)->assertStatus(200);
        $money = (array) ($block === '' ? $answer->json() : $answer->json($block));

        foreach ($withheld as $key) {
            $this->assertNull($money[$key], "{$uri} must not answer one {$key} over two currencies");
        }

        $this->assertSame(SellerMarketTotals::CURRENCIES_DIFFER, $money['totals_refused_because'], "{$uri} says why");

        $byCurrency = collect($money['balances_by_currency'] ?? $money['balance_by_currency'])->keyBy('currency_code');
        $this->assertSame(100.0, (float) $byCurrency['SAR']['balance'], 'the riyals are still there and still 100');
        $this->assertSame(40.0, (float) $byCurrency['AED']['balance'], 'and the dirhams 40');
        $this->assertSame(100.0, (float) $byCurrency['SAR']['withdrawable'], 'each currency keeps its own withdrawable');
        $this->assertStringNotContainsString('140', json_encode($money), 'and 140 is nowhere in the answer');
    }

    /**
     * The clock the reconciliation's own window is measured from.
     *
     * **These two cases failed on 2026-12-02 and had nothing to do with the change that found them.** The shared seller
     * world dates its orders `2026-11-01` in absolute terms, and `SellerReconciliationService::window()` defaults to
     * `now()->subDays(reconciliation_lookback_days)`, which is 30 -- so the window began on exactly 2026-11-01 while
     * the suite was written and slid past it the next day. Every figure then read as zero and the two cases below read
     * that as the scoping having failed. A fixture dated absolutely against a sliding window is a test with a date on
     * it, and this repository has met one before (main's own calendar-dated Torod test).
     *
     * So the clock is frozen inside the window instead, and these cases are about what they say they are about: which
     * market's orders the reconciliation counts. The window arithmetic is still the service's own -- it is computed
     * from this `now()` and not stubbed -- and nothing about the shared world or its recorded JSON fixtures changes,
     * which 25 suites and four golden files depend on.
     */
    private function theClockTheWindowIsMeasuredFrom(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-05 12:00:00'));
    }

    /**
     * The seller's own reconciliation. `reconciles` is a comparison of `recorded.net` with `credited.amount`, so over two
     * currencies it was a verdict about whether one mixed-currency sum matched another.
     */
    public function test_the_reconciliation_refuses_a_verdict_it_cannot_reach_over_two_currencies(): void
    {
        $this->theClockTheWindowIsMeasuredFrom();
        $this->sellInTwoCurrencies();
        $this->insertLedgerEntry(sellerId: self::SELLER, currency: 'SAR', credit: 100, debit: 0);
        $this->insertLedgerEntry(sellerId: self::SELLER, currency: 'AED', credit: 40, debit: 0);

        $answer = $this->sellerApi('get', 'seller-center/finance/reconciliation')->assertStatus(200)->json();

        $this->assertNull($answer['delivered']['gross'], 'riyal sales and dirham sales are not one gross');
        $this->assertNull($answer['credited']['amount'], 'nor one credited amount');
        $this->assertNull($answer['reconciles'], 'and whether they match is not a question with an answer');
        $this->assertSame(SellerMarketTotals::CURRENCIES_DIFFER, $answer['totals_refused_because']);

        $delivered = collect($answer['delivered_by_currency'])->keyBy('currency_code');
        $this->assertSame(993.0, (float) $delivered['SAR']['gross'], 'the riyal side keeps its own real gross');
        $this->assertSame(197.0, (float) $delivered['AED']['gross'], 'and the dirham side its own');

        $credited = collect($answer['credited_by_currency'])->keyBy('currency_code');
        $this->assertSame(100.0, (float) $credited['SAR']['amount']);
        $this->assertSame(40.0, (float) $credited['AED']['amount']);
        $this->assertSame(2, $answer['delivered']['lines'], 'the line count survives: a count is not money');
    }

    /**
     * And the same screen read the orders of every market. `gross` was once composed **entirely** of the two markets the token
     * had been refused, because this walked `order_details` joined to `orders` by seller alone.
     */
    public function test_the_reconciliation_counts_only_the_orders_of_the_granted_markets(): void
    {
        $this->theClockTheWindowIsMeasuredFrom();
        $this->grantSaudiAlone();
        $this->deliverOneLine(orderId: 101, productId: self::PRODUCT_INSIDE, price: 100, discount: 0);
        $this->deliverOneLine(orderId: 102, productId: self::PRODUCT_OUTSIDE, price: 55555, discount: 0);
        $this->deliverOneLine(orderId: 103, productId: self::PRODUCT_OUTSIDE, price: 55555, discount: 0);

        $answer = $this->sellerApi('get', 'seller-center/finance/reconciliation')->assertStatus(200);

        $this->assertSame(100.0, (float) $answer->json('delivered.gross'), 'the gross is the granted market and nothing else');
        $this->assertSame(1, $answer->json('delivered.lines'));
        $this->assertStringNotContainsString('55555', $answer->getContent(), 'no figure of a market the token was refused is in the answer');
        $this->assertStringNotContainsString('111110', $answer->getContent(), 'nor the sum of them');
    }

    /**
     * The shop's own pricing history, which is a ROW PER PRICE CHANGE naming the product it moved -- so unlike a figure about the
     * shop, every row of it belongs to exactly one market. A token granted Saudi alone was answered the previous price, the new
     * price, who changed it and why for the same shop's products in every other market: the only clause this read carried was
     * the shop's own (`products.added_by = 'seller'` and `products.user_id`), and a shop is in all six.
     *
     * The row outside the grant carries this seller's own id in `product_price_changes.seller_id` on purpose. The shop is
     * satisfied by it, so only the market bound can keep that row out of the answer, and a bound removed here fails the case
     * rather than being covered for by the shop clause.
     */
    public function test_the_price_history_holds_only_the_products_of_the_granted_markets(): void
    {
        $this->grantSaudiAlone();
        $this->createTheRecordersPriceChangeTable();
        $this->recordAPriceChange(productId: self::PRODUCT_INSIDE, previousPrice: 10, newPrice: 12, reason: 'inside_the_grant');
        $this->recordAPriceChange(productId: self::PRODUCT_OUTSIDE, previousPrice: 77777, newPrice: 88888, reason: 'outside_the_grant');

        $answer = $this->sellerApi('get', 'seller-center/finance/price-changes')->assertStatus(200);

        $this->assertSame('ok', $answer->json('state'));
        $this->assertSame(1, $answer->json('total_size'), 'one of the two changes is readable, not both');
        $this->assertSame(
            [self::PRODUCT_INSIDE],
            array_column($answer->json('changes'), 'product_id'),
            'and it is the change on the product of the granted market',
        );
        $this->assertStringNotContainsString('88888', $answer->getContent(), 'no price of a market the token was refused is in the answer');
        $this->assertStringNotContainsString('outside_the_grant', $answer->getContent(), 'nor the reason it was changed');
    }

    /**
     * And the same screen where the recorder's table has never been created -- which is every installation this repository can
     * build on its own, because no migration here creates `product_price_changes`. `PriceChangeRecorder::record()` and
     * `PricingRiskProducer::extremeChanges()` both ask `Schema::hasTable` and do nothing without it; this read did not, so the
     * route was a 500 rather than an answer.
     *
     * `not_installed` rather than an empty page: an empty page says this shop's prices have never changed, which is a different
     * claim and a false one.
     */
    public function test_a_price_history_with_no_table_behind_it_is_answered_rather_than_thrown(): void
    {
        $this->grantSaudiAlone();
        Schema::dropIfExists('product_price_changes');

        $answer = $this->sellerApi('get', 'seller-center/finance/price-changes')->assertStatus(200);

        $this->assertSame('not_installed', $answer->json('state'));
        $this->assertSame(0, $answer->json('total_size'));
        $this->assertSame([], $answer->json('changes'));
    }

    /**
     * The signed barcode sheet prints a product of the granted markets and refuses one outside them (K-09).
     *
     * The one read of this API with no principal to ask. Its route carries `signed:relative` alone
     * (`routes/rest_api/v3/seller.php:92`) because the link is opened in the phone's browser, which holds no token: neither
     * `seller_api_auth` nor `seller_market` runs, so `SellerMarketScope::boundGrant()` is null and the narrowing every other read
     * takes would return the query untouched. {@see \App\Services\Marketplace\SellerMarketScope::narrowQueryToTheShopGrant()}
     * reads the shop's own grant by the id the signature names instead.
     *
     * **The link here is minted the way the LEGACY app mints it** -- straight from
     * {@see \App\Services\ProductBarcodeSheetService::getLink()} for any product of the shop, with no market bound in front of it
     * -- which is exactly what `api/v2/seller/products/barcode/generate` does, and what v3's own `barcode_generate` no longer does.
     * So this case proves the bound where it has to hold: at the sheet, whatever minted the link. It also closes the window
     * between minting and narrowing, because a link stays valid for ten minutes after it is signed.
     */
    public function test_a_signed_barcode_sheet_prints_only_a_product_of_the_granted_markets(): void
    {
        $this->grantSaudiAlone();

        $refused = $this->get($this->barcodeSheetLinkFor(productId: self::PRODUCT_OUTSIDE));

        $refused->assertStatus(404);
        $this->assertSame('product', $refused->json('errors.0.code'), 'the sheet of another market\'s product is answered as no product at all');
        $this->assertStringNotContainsString('CODE' . self::PRODUCT_OUTSIDE, $refused->getContent(), 'and its code is nowhere in the answer');
    }

    /** The same link for a product of the granted market is still a sheet: the bound narrows and does not simply refuse. */
    public function test_a_signed_barcode_sheet_of_a_granted_product_is_still_printed(): void
    {
        $this->grantSaudiAlone();

        $this->get($this->barcodeSheetLinkFor(productId: self::PRODUCT_INSIDE))->assertStatus(200);
    }

    /** A shop granted nothing at all is narrowed by nothing, so the sheet is what it always was. */
    public function test_a_signed_barcode_sheet_is_unchanged_for_a_shop_with_no_grant(): void
    {
        $this->switchMarketScopesOn();

        foreach ([self::PRODUCT_INSIDE, self::PRODUCT_OUTSIDE] as $productId) {
            $this->get($this->barcodeSheetLinkFor(productId: $productId))->assertStatus(200);
        }
    }

    /**
     * The link the apps are handed, signed for one product of this shop.
     *
     * Built by the service itself rather than written out here, so the test cannot sign a link in a shape the application does not
     * produce -- and so a change to what the link carries breaks this with the apps rather than behind them.
     */
    private function barcodeSheetLinkFor(int $productId): string
    {
        $product = Product::withoutGlobalScopes()->findOrFail($productId);

        return app(ProductBarcodeSheetService::class)->getLink(product: $product, quantity: 1);
    }

    /**
     * The recorder's own table, created by no migration in this repository: {@see \App\Services\Marketplace\PriceChangeRecorder}
     * writes it where the installation has it and does nothing where it has not. The columns are the model's own
     * ({@see ProductPriceChange}) in the money shape the rest of this platform uses, decimal(40,20).
     *
     * Created by the case that reads rows, not in setUp, so that the case asking what an installation WITHOUT it is answered
     * has an installation without it. Dropped in tearDown either way.
     */
    private function createTheRecordersPriceChangeTable(): void
    {
        Schema::dropIfExists('product_price_changes');

        Schema::create('product_price_changes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->decimal('previous_price', 40, 20)->nullable();
            $table->decimal('new_price', 40, 20);
            $table->decimal('previous_discount', 40, 20)->nullable();
            $table->decimal('new_discount', 40, 20)->nullable();
            $table->string('previous_discount_type')->nullable();
            $table->string('new_discount_type')->nullable();
            $table->string('source');
            $table->string('reason')->nullable();
            $table->string('actor_type')->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('actor_name')->nullable();
            $table->timestamps();
        });
    }

    /** One recorded move, written as the recorder writes it: the shop's own id on the row, whatever market its product is in. */
    private function recordAPriceChange(int $productId, float $previousPrice, float $newPrice, string $reason): void
    {
        DB::table('product_price_changes')->insert([
            'product_id' => $productId,
            'seller_id' => self::SELLER,
            'previous_price' => $previousPrice,
            'new_price' => $newPrice,
            'previous_discount' => null,
            'new_discount' => null,
            'previous_discount_type' => null,
            'new_discount_type' => null,
            'source' => ProductPriceChange::SOURCE_SELLER_UI,
            'reason' => $reason,
            'actor_type' => 'seller',
            'actor_id' => self::SELLER,
            'actor_name' => 'The shop itself',
            'created_at' => '2026-11-01 10:00:00',
            'updated_at' => '2026-11-01 10:00:00',
        ]);
    }

    /**
     * One delivery man's orders. Found by survey rather than named in the defect list: this returns order rows, and it was bound
     * to the shop's own courier and not to a market, so a Saudi-only token read the Kuwaiti orders its own courier had carried —
     * past the list that refuses them.
     *
     * `delivery-man/earning/{id}` reads the same finder; it is not exercised here because it also reads the deliveryman wallet
     * and transaction tables, which this world does not build, and a screen that answers 500 proves nothing either way.
     */
    public function test_a_delivery_mans_orders_hold_only_the_granted_markets(): void
    {
        $shape = 'order-list';

        $this->grantSaudiAlone();
        DB::table('delivery_men')->insert(['id' => 9, 'f_name' => 'Courier', 'l_name' => 'Nine', 'seller_id' => self::SELLER]);
        DB::table('orders')->whereIn('id', [101, 102, 103])->update(['delivery_man_id' => 9]);

        $answer = $this->sellerApi('get', "delivery-man/{$shape}/9?limit=50&offset=1")->assertStatus(200);
        $listed = array_column((array) $answer->json('orders'), 'id');
        sort($listed);

        $this->assertSame([101], $listed, "delivery-man/{$shape} holds the granted market and nothing else");
        foreach (self::ORDERS_OUTSIDE as $orderId) {
            $this->assertStringNotContainsString("\"id\":{$orderId}", $answer->getContent(), "and carries no order {$orderId}");
        }
    }

    /** A delivered sale in riyals and another in dirhams, which is the smallest world in which the money rule has to decide. */
    private function sellInTwoCurrencies(): void
    {
        $this->switchMarketScopesOn();
        $this->grantMarket(sellerId: self::SELLER, market: 'SA');
        $this->grantMarket(sellerId: self::SELLER, market: 'AE');

        $this->insertSellerProduct(id: 966, sellerId: self::SELLER, market: 'AE', stock: 3, unitPrice: 200);
        $this->deliverOneLine(orderId: 101, productId: self::PRODUCT_INSIDE, price: 1000, discount: 7);
        $this->deliverOneLine(orderId: 102, productId: 966, price: 200, discount: 3);
    }

    /** Points the one line of an order at a product, marks it delivered and prices it. */
    private function deliverOneLine(int $orderId, int $productId, float $price, float $discount): void
    {
        DB::table('order_details')->where('order_id', $orderId)->update([
            'product_id' => $productId,
            'delivery_status' => self::DELIVERED_SO_THE_WRITE_IS_OTHERWISE_ALLOWED,
            'qty' => 1,
            'price' => $price,
            'discount' => $discount,
        ]);
    }

    public function test_the_printed_report_is_refused_rather_than_printed_with_a_sum_of_two_currencies(): void
    {
        $this->switchMarketScopesOn();
        $this->grantMarket(sellerId: self::SELLER, market: 'SA');
        $this->grantMarket(sellerId: self::SELLER, market: 'AE');

        $refused = $this->sellerApi('get', 'seller-center/reports/orders/export-pdf');

        $refused->assertStatus(409);
        $this->assertSame(
            translate(SellerMarketTotals::CURRENCIES_DIFFER),
            $refused->json('errors.0.message'),
            'a PDF has no room for a missing figure, so it says why instead',
        );

        $this->flushHeaders();
        $inOneMarket = $this->withHeaders([
            'Authorization' => 'Bearer ' . self::SELLER_TOKEN,
            'Accept' => 'application/json',
            StorefrontResolver::HEADER => 'SA',
        ])->get('/api/v3/seller/seller-center/reports/orders/export-pdf');

        $inOneMarket->assertStatus(200);
    }

    public function test_the_statement_export_is_a_real_file_of_the_granted_markets_lines(): void
    {
        $this->grantSaudiAlone();

        $this->insertLedgerEntry(sellerId: self::SELLER, currency: 'SAR', credit: 100, debit: 0);
        $this->insertLedgerEntry(sellerId: self::SELLER, currency: 'AED', credit: 77, debit: 0);

        $export = $this->sellerApi('get', 'seller-center/statement/export');
        $csv = $export->streamedContent();

        $this->assertSame(200, $export->baseResponse->getStatusCode());
        $this->assertNotSame('', $csv, 'the export is a streamed download, not an empty 200: its body is read from the stream');
        $this->assertSame(2, count(array_filter(explode("\n", trim($csv)))), 'a header and the riyal line');
        $this->assertStringContainsString('100', $csv, 'the riyal line is in the file');
        $this->assertStringNotContainsString('77', $csv, 'and the dirham line is not: a line that names no order belongs to the market of its money');
    }

    public function test_a_return_of_an_order_in_another_market_is_not_found(): void
    {
        $this->grantSaudiAlone();
        $this->insertReturnShipment(id: 1, sellerId: self::SELLER, orderId: 102, productId: self::PRODUCT_OUTSIDE);
        $this->insertReturnShipment(id: 2, sellerId: self::SELLER, orderId: 101, productId: self::PRODUCT_INSIDE);

        $this->sellerApi('get', 'seller-center/returns/2')->assertStatus(200);

        $outside = $this->sellerApi('get', 'seller-center/returns/1');
        $outside->assertStatus(404);
        $this->assertStringNotContainsString('RMA-1', $outside->getContent(), 'the return of a sale in another market carries nothing');

        $listed = array_column((array) $this->sellerApi('get', 'seller-center/returns')->json('returns'), 'id');
        $this->assertSame([2], $listed, 'and the list holds only the returns of the granted markets');
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function returnDecisions(): array
    {
        return ['marking it in transit' => ['in-transit'], 'receiving it' => ['receive'], 'rejecting it' => ['reject']];
    }

    #[DataProvider('returnDecisions')]
    public function test_deciding_a_return_of_another_market_changes_nothing(string $decision): void
    {
        $this->grantSaudiAlone();
        $this->insertReturnShipment(id: 1, sellerId: self::SELLER, orderId: 102, productId: self::PRODUCT_OUTSIDE);

        $this->sellerApi('post', "seller-center/returns/1/{$decision}")->assertStatus(404);

        $this->assertSame(
            'authorized',
            DB::table('return_shipments')->where('id', 1)->value('status'),
            'a return of a market outside the grant keeps the status it had',
        );
    }

    /**
     * The audit trail is NARROWED to a limited principal's markets, not withheld from them (K-09).
     *
     * It was withheld -- 403 from `seller_all_markets` -- which was safe and was not what the criterion says: the moment any grant
     * existed in a shop, a `staff.manage` holder who was not granted every market lost the trail entirely rather than seeing their
     * own markets' part of it. The trail says which market each line concerns (`audit_logs.storefront_country`, G1-08), so it can
     * be narrowed by the same rule every other list of this API is narrowed by.
     */
    public function test_the_audit_trail_is_narrowed_to_a_limited_principals_markets_and_not_withheld_from_them(): void
    {
        $this->switchMarketScopesOn();
        $this->grantMarket(sellerId: self::SELLER, market: 'SA');
        $this->insertAuditLine(sellerId: self::SELLER, action: 'product.updated.riyadh', market: 'SA');
        $this->insertAuditLine(sellerId: self::SELLER, action: 'product.updated.dubai', market: 'AE');

        $narrowed = $this->sellerApi('get', 'seller-center/security/audit');

        $narrowed->assertStatus(200);
        $this->assertSame(['product.updated.riyadh'], array_column((array) $narrowed->json('entries'), 'action'));
        $this->assertSame(1, $narrowed->json('total'), 'the total is the narrowed total, or a reader believes their history begins where it does not');
        $this->assertStringNotContainsString('dubai', $narrowed->getContent(), 'and no line of another market travels with it');

        foreach (['AE', 'KW', 'QA', 'BH', 'OM'] as $market) {
            $this->grantMarket(sellerId: self::SELLER, market: $market);
        }

        $this->assertSame(2, $this->sellerApi('get', 'seller-center/security/audit')->assertStatus(200)->json('total'), 'a principal granted every market reads both');
    }

    /**
     * A line that belongs to no market is shop-wide, and a limited principal sees none of them.
     *
     * The same rule `seller_all_markets` applies to the ACTIONS: changing the bank details, deleting the account and managing who
     * may sign in cover every market at once, so a credential granted some of them may not do any of those -- and a trail that
     * showed their before and after would hand over by reading what may not be done. It is also every line written before the trail
     * carried a market, and every line the browser panel and the console write, so the narrowing cannot leak one by accident.
     */
    public function test_a_line_that_belongs_to_no_market_is_shop_wide_and_a_limited_principal_reads_none_of_them(): void
    {
        $this->switchMarketScopesOn();
        $this->grantMarket(sellerId: self::SELLER, market: 'SA');
        $this->insertAuditLine(sellerId: self::SELLER, action: 'seller.bank_details_changed');
        $this->insertAuditLine(sellerId: self::SELLER, action: 'product.updated.riyadh', market: 'SA');

        $narrowed = $this->sellerApi('get', 'seller-center/security/audit');

        $narrowed->assertStatus(200);
        $this->assertSame(['product.updated.riyadh'], array_column((array) $narrowed->json('entries'), 'action'));
        $this->assertStringNotContainsString('bank_details_changed', $narrowed->getContent());

        foreach (['AE', 'KW', 'QA', 'BH', 'OM'] as $market) {
            $this->grantMarket(sellerId: self::SELLER, market: $market);
        }

        $this->assertSame(2, $this->sellerApi('get', 'seller-center/security/audit')->assertStatus(200)->json('total'), 'and a principal who holds the shop reads the shop-wide line too');
    }

    /** A shop nothing limits reads the trail it always read, by the query it always ran: the narrowing applies to a grant and not to a switch. */
    public function test_a_shop_no_grant_limits_reads_its_whole_trail_whether_a_line_names_a_market_or_not(): void
    {
        $this->switchMarketScopesOn();
        $this->insertAuditLine(sellerId: self::SELLER, action: 'seller.bank_details_changed');
        $this->insertAuditLine(sellerId: self::SELLER, action: 'product.updated.dubai', market: 'AE');

        $this->assertSame(2, $this->sellerApi('get', 'seller-center/security/audit')->assertStatus(200)->json('total'));
    }

    /** A staff member with no row of their own is held to the SHOP's markets, so they read the shop's part of the trail and not the platform's. */
    public function test_a_row_less_staff_member_of_a_limited_shop_reads_the_shops_markets_part_of_the_trail(): void
    {
        $this->switchMarketScopesOn();
        $this->grantMarket(sellerId: self::SELLER, market: 'SA');
        $role = $this->insertRole(sellerId: self::SELLER, name: 'Manager', permissions: ['staff.manage']);
        $this->insertStaff(sellerId: self::SELLER, roleId: $role, token: self::STAFF_TOKEN);
        $this->insertAuditLine(sellerId: self::SELLER, action: 'product.updated.riyadh', market: 'SA');
        $this->insertAuditLine(sellerId: self::SELLER, action: 'product.updated.dubai', market: 'AE');

        $staff = $this->sellerApi('get', 'seller-center/security/audit', token: self::STAFF_TOKEN);

        $staff->assertStatus(200);
        $this->assertSame(['product.updated.riyadh'], array_column((array) $staff->json('entries'), 'action'));
    }

    public function test_a_bulk_job_receipt_naming_another_markets_product_is_not_found(): void
    {
        $this->grantSaudiAlone();
        $this->insertBulkJob(id: 1, sellerId: self::SELLER, productIds: [self::PRODUCT_OUTSIDE]);
        $this->insertBulkJob(id: 2, sellerId: self::SELLER, productIds: [self::PRODUCT_INSIDE]);

        $this->sellerApi('get', 'seller-center/bulk-jobs/2')->assertStatus(200);

        $outside = $this->sellerApi('get', 'seller-center/bulk-jobs/1');
        $outside->assertStatus(404);
        $this->assertStringNotContainsString((string) self::PRODUCT_OUTSIDE, $outside->getContent(), 'a receipt names product ids: none of them may be another market\'s');

        $listed = array_column((array) $this->sellerApi('get', 'seller-center/bulk-jobs')->json('jobs'), 'id');
        $this->assertSame([2], $listed, 'and the list of receipts holds only the ones this token may read');
    }

    public function test_a_bulk_job_cannot_be_queued_against_another_markets_product(): void
    {
        $this->grantSaudiAlone();

        $refused = $this->sellerApi('post', 'seller-center/bulk-jobs/price', [
            'product_ids' => [self::PRODUCT_INSIDE, self::PRODUCT_OUTSIDE],
            'mode' => 'set',
            'value' => 1,
        ]);

        $refused->assertStatus(403);
        $this->assertSame('market_scope', $refused->json('errors.0.code'), 'the refusal is the market refusal');
        $this->assertSame(0, DB::table('seller_bulk_jobs')->count(), 'and no job exists to be run later, when the grant is no longer readable');
        $this->assertSame(
            99999.0,
            (float) DB::table('products')->where('id', self::PRODUCT_OUTSIDE)->value('unit_price'),
            'the price of the product in the other market is untouched',
        );
    }

    public function test_an_automation_rule_offers_no_product_outside_the_grant(): void
    {
        $this->grantSaudiAlone();
        $this->insertAutomationRule(id: 1, sellerId: self::SELLER, productIds: [self::PRODUCT_OUTSIDE, self::PRODUCT_INSIDE]);

        $preview = $this->sellerApi('get', 'seller-center/automation/rules/1/preview')->assertStatus(200)->json();

        $this->assertSame(
            [self::PRODUCT_INSIDE],
            array_column((array) $preview['subjects'], 'subject_id'),
            'a rule previewed by a granted token offers only the products of its markets, whatever the rule names',
        );
        $this->assertSame(1, $preview['matched'], 'and counts only those');
    }

    public function test_the_catalogue_a_rule_is_written_against_holds_only_the_granted_markets(): void
    {
        $this->grantSaudiAlone();

        $catalogue = $this->sellerApi('get', 'seller-center/automation/catalogue')->assertStatus(200)->getContent();

        $this->assertStringNotContainsString('99999', $catalogue, 'the shop\'s own catalogue, as a granted token sees it, holds no price of another market');
    }

    public function test_a_staff_member_with_no_row_of_their_own_is_held_to_the_shops_markets(): void
    {
        $this->switchMarketScopesOn();
        $this->grantMarket(sellerId: self::SELLER, market: 'SA');
        $role = $this->insertRole(
            sellerId: self::SELLER,
            name: 'Everything the shop can delegate',
            permissions: ['orders.view', 'orders.manage', 'products.view', 'finance.view', 'staff.manage'],
        );
        $this->insertStaff(sellerId: self::SELLER, roleId: $role, token: self::STAFF_TOKEN);

        $this->assertSame(403, $this->listOrdersIn('KW', self::SELLER_TOKEN)->status(), 'the owner of a Saudi-only shop is refused Kuwait');
        $this->assertSame(403, $this->listOrdersIn('KW', self::STAFF_TOKEN)->status(), 'and so is their employee, who holds no row of their own');

        $this->flushHeaders();
        $staffOrders = array_column((array) $this->sellerApi('post', 'orders/list', ['limit' => 50, 'offset' => 1], self::STAFF_TOKEN)->json('orders'), 'id');
        sort($staffOrders);
        $this->assertSame(self::ORDERS_INSIDE, $staffOrders, 'the employee sees the shop\'s markets, not every market there is');

        $me = $this->sellerApi('get', 'seller-center/security/me', token: self::STAFF_TOKEN)->assertStatus(200)->json();
        $this->assertSame('limited', $me['market_scope'], 'and is never told they hold every market of a shop that holds one');
        $this->assertSame(['SA'], $me['allowed_markets']);
    }

    /**
     * The actions that take the whole shop. A row-less staff member of a limited shop used to pass this gate while the owner who
     * created them was refused by it — and these three are the ones worth having: who may sign in, where the money is paid, and
     * deleting the shop.
     *
     * READING the trail is no longer one of them. It was, and being refused it was safe and was not what K-09 asks for: the trail
     * says which market each line concerns, so it is narrowed to the markets the credential holds, and the line that belongs to no
     * market -- the bank-details change, the deletion -- is the one a limited credential still never sees. The two tests above are
     * that rule.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function shopWideActions(): array
    {
        return [
            'staff management' => ['get', 'seller-center/security/staff'],
            'bank details' => ['post', 'payment-information/add'],
            'account deletion' => ['delete', 'account-delete'],
        ];
    }

    #[DataProvider('shopWideActions')]
    public function test_a_row_less_staff_member_of_a_limited_shop_reaches_no_shop_wide_action(string $method, string $uri): void
    {
        $this->switchMarketScopesOn();
        $this->grantMarket(sellerId: self::SELLER, market: 'SA');
        $role = $this->insertRole(sellerId: self::SELLER, name: 'Manager', permissions: ['staff.manage', 'finance.view', 'payouts.request', 'orders.view']);
        $this->insertStaff(sellerId: self::SELLER, roleId: $role, token: self::STAFF_TOKEN);

        $owner = $this->sellerApi($method, $uri);
        $staff = $this->sellerApi($method, $uri, token: self::STAFF_TOKEN);

        $this->assertSame(403, $owner->status(), "{$uri} is refused to the owner of a shop granted one market");
        $this->assertSame('market_scope', $owner->json('errors.0.code'), 'and refused for the market, not for a permission');
        $this->assertSame(403, $staff->status(), "{$uri} must be refused to their employee for at least as good a reason");
        $this->assertSame(['errors'], array_keys((array) $staff->json()), "{$uri} carries no data with its refusal");
        $this->assertContains(
            $staff->json('errors.0.code'),
            ['market_scope', 'owner_only'],
            // Two of the four are gated on being the account holder before the market gate is reached, so a staff member is
            // refused there as a non-owner rather than for the market. Either refusal is the shop staying shut; what must never
            // happen is the 200 this used to answer.
            "{$uri} refuses the employee as a non-owner or for the market, and nothing else",
        );
    }

    public function test_a_staff_grant_naming_a_market_the_shop_does_not_hold_reaches_nothing(): void
    {
        $this->switchMarketScopesOn();
        $this->grantMarket(sellerId: self::SELLER, market: 'SA');
        $role = $this->insertRole(sellerId: self::SELLER, name: 'Order clerk', permissions: ['orders.view', 'orders.manage']);
        $staffId = $this->insertStaff(sellerId: self::SELLER, roleId: $role, token: self::STAFF_TOKEN);
        $this->grantMarket(sellerId: self::SELLER, market: 'AE', staffId: $staffId);

        $orders = $this->sellerApi('post', 'orders/list', ['limit' => 50, 'offset' => 1], self::STAFF_TOKEN);

        $orders->assertStatus(200);
        $this->assertSame([], (array) $orders->json('orders'), 'a row granting a market the shop itself does not hold grants nothing');
        $this->assertSame(403, $this->listOrdersIn('AE', self::STAFF_TOKEN)->status(), 'and naming that market is refused');
    }

    public function test_a_staff_member_may_still_be_given_less_than_an_unrestricted_shop_holds(): void
    {
        $this->switchMarketScopesOn();
        $role = $this->insertRole(sellerId: self::SELLER, name: 'Order clerk', permissions: ['orders.view', 'orders.manage']);
        $staffId = $this->insertStaff(sellerId: self::SELLER, roleId: $role, token: self::STAFF_TOKEN);
        $this->grantMarket(sellerId: self::SELLER, market: 'AE', staffId: $staffId);

        $orders = $this->sellerApi('post', 'orders/list', ['limit' => 50, 'offset' => 1], self::STAFF_TOKEN);

        $this->assertSame(
            ['AE'],
            array_values(array_unique(array_column((array) $orders->json('orders'), 'storefront_country'))),
            'a shop with no grant of its own lends nothing, so its employee keeps exactly the market they were given',
        );
    }

    /** The panel keeps `+966` and a courier signs in with it, so a code sent as `966` made a courier who could not sign in. */
    public function test_a_delivery_man_written_from_the_app_keeps_his_country_code_as_the_panel_does(): void
    {
        $this->grantSaudiAlone();
        Schema::table('delivery_men', static function (Blueprint $table): void {
            foreach (['phone', 'country_code', 'email', 'address', 'identity_number', 'identity_type', 'identity_image', 'image', 'password'] as $column) {
                Schema::hasColumn('delivery_men', $column) || $table->string($column)->nullable();
            }
        });
        $told = ['f_name' => 'Courier', 'l_name' => 'Ten', 'email' => 'ten@lavkoo.test', 'phone' => '500000010', 'country_code' => '966'];
        $secret = ['password' => 'Secret!2345', 'confirm_password' => 'Secret!2345'];

        $this->sellerApi('post', 'delivery-man/store', $told + $secret)->assertOk();
        $this->assertSame('+966', DB::table('delivery_men')->where('email', 'ten@lavkoo.test')->value('country_code'));

        $this->sellerApi('post', 'delivery-man/store', ['email' => 'eleven@lavkoo.test', 'country_code' => '+966'] + $told + $secret)->assertStatus(403);
        $id = DB::table('delivery_men')->where('email', 'ten@lavkoo.test')->value('id');
        $this->sellerApi('put', 'delivery-man/update/' . $id, ['l_name' => ''] + $told + $secret)->assertStatus(403);
        $this->sellerApi('put', 'delivery-man/update/' . $id, ['l_name' => 'Changed'] + $told + $secret)->assertOk();
        $this->assertSame(['Changed', '+966'], array_values((array) DB::table('delivery_men')->where('id', $id)->first(['l_name', 'country_code'])));
    }

    /**
     * The sharpest of them. A refund request carries no market of its own, so before this every finder in the refund family
     * narrowed by seller alone: the same token that was answered 404 on `orders/103` **approved the refund on that order**,
     * wrote a `refund_statuses` row, and read the whole record — order id, amount and note — back out of `refund/list`.
     */
    public function test_a_refund_on_an_order_of_another_market_is_neither_decided_nor_read(): void
    {
        $this->grantSaudiAlone();
        DB::table('orders')->where('id', 101)->update(['currency_code' => 'SAR', 'currency_rate' => 1]);
        $outsideLine = $this->insertRefundRequest(id: 11, orderId: 103, productId: self::PRODUCT_OUTSIDE, amount: 250);
        $this->insertRefundRequest(id: 12, orderId: 101, productId: self::PRODUCT_INSIDE, amount: 50);

        $this->sellerApi('get', 'orders/103')->assertStatus(404);

        $decision = $this->sellerApi('post', 'refund/refund-status-update', [
            'refund_status' => 'approved', 'refund_request_id' => 11, 'note' => 'approved from outside the grant',
        ]);

        $decision->assertStatus(404);
        $this->assertSame('pending', DB::table('refund_requests')->where('id', 11)->value('status'), 'the money decision was not taken');
        $this->assertNull(DB::table('refund_requests')->where('id', 11)->value('change_by'), 'and nobody is recorded as having taken it');
        $this->assertSame(0, DB::table('refund_statuses')->where('refund_request_id', 11)->count(), 'and no status line was written');
        $this->assertSame(
            0,
            (int) DB::table('order_details')->where('id', $outsideLine)->value('refund_request'),
            'and the order line of the other market is still at the stage it was',
        );

        $listed = $this->sellerApi('get', 'refund/list')->assertStatus(200);
        $this->assertSame([12], array_column((array) $listed->json(), 'id'), 'the list holds only the refunds of the granted markets');
        $this->assertStringNotContainsString('250', $listed->getContent(), 'and no amount of a refund in a market the token cannot read');
        $this->assertSame('SAR', $listed->json('0.order.currency_code'), 'a shop of several markets is told the money of each refund');

        $single = $this->sellerApi('get', 'refund/single-item', ['id' => 11])->assertStatus(200);
        $this->assertNull($single->json('id'), 'the single item carries no refund of another market');

        $details = $this->sellerApi('get', 'refund/refund-details', ['order_details_id' => $outsideLine]);
        $details->assertStatus(404);
        $this->assertStringNotContainsString('250', $details->getContent(), 'nor do its details');
    }

    /**
     * The eight writers that key off an order id. Seven of them found by seller alone, so the token refused `orders/102` wrote
     * to it anyway: `update-payment-status` moved the money, and the other six moved the courier, the delivery man, the status,
     * the charge and the address.
     *
     * @return array<string, array{0: string, 1: string, 2: array<string, mixed>, 3: string}>
     */
    public static function orderWrites(): array
    {
        return [
            'marking it paid' => ['post', 'orders/update-payment-status', ['payment_status' => 'paid'], 'payment_status'],
            'handing it to a courier' => ['post', 'orders/assign-third-party-delivery', ['delivery_service_name' => 'Courier of another market'], 'delivery_service_name'],
            'assigning a delivery man' => ['put', 'orders/assign-delivery-man', ['delivery_man_id' => 9], 'delivery_man_id'],
            'rewriting its whole detail' => ['post', 'orders/order-detail-info-update', ['payment_status' => 'paid', 'order_status' => 'confirmed'], 'order_status'],
            'changing its delivery charge' => ['put', 'orders/delivery-charge-date-update', ['deliveryman_charge' => 77], 'deliveryman_charge'],
            'rewriting its address' => ['post', 'orders/address-update', ['address_type' => 'shipping', 'contact_person_name' => 'Somebody else'], 'shipping_address_data'],
        ];
    }

    #[DataProvider('orderWrites')]
    public function test_a_write_to_an_order_of_another_market_changes_nothing(string $method, string $uri, array $payload, string $column): void
    {
        $this->grantSaudiAlone();
        DB::table('delivery_men')->insert(['id' => 9, 'f_name' => 'Delivery', 'l_name' => 'Man', 'seller_id' => self::SELLER]);
        // Delivered and not cash-pending, so that the only thing standing between this request and the write is the market
        // bound: a precondition that refuses it anyway would make the mutation below pass with the bound removed.
        DB::table('orders')->where('id', 102)->update(['order_status' => self::DELIVERED_SO_THE_WRITE_IS_OTHERWISE_ALLOWED]);
        $before = DB::table('orders')->where('id', 102)->value($column);

        $refused = $this->sellerApi($method, $uri, ['order_id' => 102, 'id' => 102] + $payload);

        $refused->assertStatus(404);
        $this->assertSame(
            $before,
            DB::table('orders')->where('id', 102)->value($column),
            "{$uri} must leave orders.{$column} of a market outside the grant exactly as it was",
        );
    }

    public function test_a_digital_file_cannot_be_attached_to_a_line_of_an_order_in_another_market(): void
    {
        $this->grantSaudiAlone();
        $outsideLine = (int) DB::table('order_details')->where('order_id', 102)->value('id');

        $refused = $this->sellerApi('put', 'orders/order-wise-product-upload', [
            'order_id' => $outsideLine,
            'digital_file_ready' => UploadedFile::fake()->create('delivered.pdf', 1, 'application/pdf'),
            'digital_file_after_sell' => UploadedFile::fake()->create('delivered.pdf', 1, 'application/pdf'),
        ]);

        $this->assertSame(202, $refused->status(), 'a line of an order in a market outside the grant is not there to be written to');
        $this->assertNull(
            DB::table('order_details')->where('id', $outsideLine)->value('digital_file_after_sell'),
            'and nothing was attached to it',
        );
    }

    /**
     * The till. It is a way into the catalogue like any other and the market bound had been put on none of it: `pos/product-list`
     * served the ungranted market's product in full, and a barcode is a product id by another name.
     */
    public function test_the_till_reaches_only_the_granted_markets(): void
    {
        $this->grantSaudiAlone();

        $list = $this->sellerApi('get', 'pos/product-list?limit=50&offset=1')->assertStatus(200);
        $this->assertSame([self::PRODUCT_INSIDE], array_column((array) $list->json('products'), 'id'), 'the till lists the granted market and nothing else');
        $this->assertStringNotContainsString('99999', $list->getContent(), 'and no price of another market');

        $byBarcode = $this->sellerApi('get', 'pos/products?code=CODE' . self::PRODUCT_OUTSIDE)->assertStatus(200);
        $this->assertNull($byBarcode->json('id'), 'a barcode of another market scans to nothing');

        $this->assertSame(
            [self::PRODUCT_INSIDE],
            array_column((array) $this->sellerApi('get', 'pos/product-list?limit=50&offset=1&name=Product')->json('products'), 'id'),
            'and a search in the till is bound too',
        );
    }

    /**
     * The three reads the till takes through a POSTED id, which the bound had been put on none of: pricing a cart, deciding whether
     * a sale needs a customer, and selling. The grant and not the working market, for the reason the scan gives beside its own
     * bound -- a cart line names a product id the caller already holds, as a barcode does.
     */
    public function test_the_tills_cart_is_priced_only_within_the_granted_markets(): void
    {
        $this->grantSaudiAlone();

        $refused = $this->sellerApi('post', 'pos/get-tax-amount', $this->tillCart([self::PRODUCT_OUTSIDE]));

        $this->assertSame(404, $refused->getStatusCode(), 'a cart line of another market is not priced');
        $this->assertNull($refused->json('modified_cart'), 'and no line of it comes back priced');
        $this->assertStringNotContainsString('99999', $refused->getContent(), 'and no price of another market is quoted');

        $priced = $this->sellerApi('post', 'pos/get-tax-amount', $this->tillCart([self::PRODUCT_INSIDE]));

        $this->assertSame(200, $priced->getStatusCode(), 'the granted market is still priced exactly as it was');
        $this->assertSame([self::PRODUCT_INSIDE], array_column((array) $priced->json('modified_cart'), 'id'));
    }

    public function test_a_till_sale_of_another_markets_product_writes_nothing(): void
    {
        $this->grantSaudiAlone();
        $before = [DB::table('orders')->count(), DB::table('order_details')->count()];

        $answer = $this->sellerApi('post', 'pos/place-order', [
            'customer_id' => 0, 'payment_method' => 'cash', 'paid_amount' => 999999,
            'cart' => [$this->tillLine(self::PRODUCT_OUTSIDE)], 'modified_cart' => [$this->tillLine(self::PRODUCT_OUTSIDE)],
        ]);

        $this->assertTrue((bool) $answer->json('product_not_available'), 'a product of another market is not sellable at this till');
        $this->assertSame(
            $before,
            [DB::table('orders')->count(), DB::table('order_details')->count()],
            'and no order and no line is written for it',
        );
        $this->assertSame(777, (int) DB::table('products')->where('id', self::PRODUCT_OUTSIDE)->value('current_stock'), 'its stock is untouched');
    }

    /**
     * The walk-in gate asks whether the cart holds a DIGITAL product, because a file has to be sent somewhere and a sale with no
     * customer has no address. Two things were wrong with the asking: it examined only the last line of the cart, and it examined
     * products of markets the token may not read.
     */
    public function test_a_digital_line_that_is_not_the_last_line_still_makes_the_till_ask_for_a_customer(): void
    {
        $this->grantSaudiAlone();
        DB::table('products')->where('id', self::PRODUCT_INSIDE)->update(['product_type' => 'digital']);
        $this->insertSellerProduct(id: self::SECOND_PRODUCT_INSIDE, sellerId: self::SELLER, market: 'SA', stock: 5, unitPrice: 10);
        $before = [DB::table('orders')->count(), DB::table('order_details')->count()];

        $lines = [$this->tillLine(self::PRODUCT_INSIDE), $this->tillLine(self::SECOND_PRODUCT_INSIDE)];
        $answer = $this->sellerApi('post', 'pos/place-order', [
            'customer_id' => 0, 'payment_method' => 'cash', 'paid_amount' => 999999, 'cart' => $lines, 'modified_cart' => $lines,
        ]);

        $this->assertTrue(
            (bool) $answer->json('checkProductTypeForWalkingCustomer'),
            'a digital product in any position of the cart makes a nameless sale ask for a customer, not only in the last',
        );
        $this->assertSame(
            $before,
            [DB::table('orders')->count(), DB::table('order_details')->count()],
            'and nothing is sold: the gate is above the write, so a cart that has to name a customer writes no order',
        );
    }

    public function test_the_type_of_a_product_in_another_market_decides_nothing_at_the_till(): void
    {
        $this->grantSaudiAlone();
        DB::table('products')->where('id', self::PRODUCT_OUTSIDE)->update(['product_type' => 'digital']);

        $answer = $this->sellerApi('post', 'pos/place-order', [
            'customer_id' => 0, 'payment_method' => 'cash', 'paid_amount' => 999999,
            'cart' => [$this->tillLine(self::PRODUCT_OUTSIDE)], 'modified_cart' => [$this->tillLine(self::PRODUCT_OUTSIDE)],
        ]);

        $this->assertNull(
            $answer->json('checkProductTypeForWalkingCustomer'),
            'the till does not read the type of a product this token may not read: answering this says the cart holds a digital '
            . 'product, which is a fact about a row of another market',
        );
        $this->assertTrue((bool) $answer->json('product_not_available'), 'the sale is refused for what it is: a product this till cannot sell');
    }

    /**
     * The cart line shape the seller app's till posts, as `SellerApiPosOwnershipTest` records it: `extra_discount_type` is the
     * closed pair the app's own dropdown offers, and the line carries the figures `getOrderDetailsAddData()` reads.
     *
     * @param list<int> $productIds
     * @return array<string, mixed>
     */
    private function tillCart(array $productIds): array
    {
        return [
            'cart' => array_map(fn (int $productId): array => $this->tillLine($productId), $productIds),
            'coupon_discount_amount' => 0, 'extra_discount' => 0, 'extra_discount_type' => 'amount',
        ];
    }

    /** @return array<string, mixed> */
    private function tillLine(int $productId): array
    {
        return [
            'id' => $productId, 'quantity' => 1, 'variant' => null, 'variant_key' => null, 'digital_variation_price' => 0,
            'price' => 10, 'discounted_price' => 10, 'discount' => 0, 'applied_tax_amount' => 0, 'variation' => [],
        ];
    }

    /** The rendered contents of the spreadsheet a request downloaded: what the file would actually carry. */
    private function exportedSheet(string $fileName): string
    {
        $rendered = '';

        Excel::assertDownloaded($fileName, function (object $export) use (&$rendered): bool {
            $rendered = $export->view()->render();

            return true;
        });

        return $rendered;
    }

    private function listOrdersIn(string $market, string $token): TestResponse
    {
        $this->flushHeaders();

        return $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
            'Accept' => 'application/json',
            StorefrontResolver::HEADER => $market,
        ])->json('post', '/api/v3/seller/orders/list', ['limit' => 50, 'offset' => 1]);
    }
}
