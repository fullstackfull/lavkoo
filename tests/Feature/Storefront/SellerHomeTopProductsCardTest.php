<?php

namespace Tests\Feature\Storefront;

use App\Services\Marketplace\SellerMarketTotals;
use App\Services\SellerCenter\Lists\HomeMetrics;
use App\Services\SellerCenter\Revenue;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\SellsInSeveralCurrencies;
use Tests\TestCase;

/**
 * Seller Home's top-products card, which **had never produced a row on any engine**.
 *
 * ## What was wrong
 *
 * `HomeMetrics::topProducts()` joined `products` onto the line query that {@see Revenue::lines()} builds, and that
 * query filters `created_at`, `delivery_status` and `seller_id` **unqualified**. `products` carries `created_at` as
 * well, so the predicate was ambiguous the moment the table was joined, and the statement failed before it could
 * return anything:
 *
 *     SQLite           ambiguous column name: created_at
 *     MySQL / MariaDB  1052 Column 'created_at' in WHERE is ambiguous
 *
 * Both measured. This is one of the few findings in this project that is NOT hidden by SQLite — it fails identically
 * everywhere, which is why "it has never worked" can be said flatly rather than per engine.
 *
 * ## Why nobody saw an error
 *
 * `Seller\HomeController:46` wraps each metric in `safely()`, which returns `null` on any throwable, and
 * `seller-views/home.blade.php:151` renders `null` as `<x-sc.skeleton>`. So the card showed a **loading shimmer that
 * never resolved** — not an error, and not the empty state either. `[]` was unreachable: every seller, with sales or
 * without, got the skeleton. The page is live at `seller/overview` (`routes/seller/routes.php:58`,
 * `Route::get('overview', HomeController::class)->name('home')`).
 *
 * ## The fix
 *
 * `products` is joined as a derived table of the four columns the card reads, under aliases, so nothing collides.
 * `Revenue::lines()` is deliberately untouched: qualifying its columns would rewrite the statement every other caller
 * issues, which {@see SellerRevenueDormancyPinTest} exists to prevent. {@see Revenue::totalsByCurrency()} already
 * solves the same problem the same way for `orders`, and its docblock names this exact trap.
 */
class SellerHomeTopProductsCardTest extends TestCase
{
    use DatabaseTransactions;
    use SellsInSeveralCurrencies;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildASellerSellingInAnyCurrency();

        /*
         * The two columns this card selects, at their production names. They go on here rather than into
         * `BuildsSellerMarketWorld`'s own `products` table, which seventeen other files share and whose opt-in
         * `GrantsSellerMarkets::giveProductsTheirStockColumns()` already adds `current_stock` -- putting it in the
         * create as well makes it a duplicate column for every test that opts in.
         */
        Schema::table('products', function (Blueprint $table): void {
            $table->string('code')->nullable();
            $table->integer('current_stock')->default(0);
        });
    }

    protected function tearDown(): void
    {
        $this->tearDownTheSellerSellingInAnyCurrency();
        parent::tearDown();
    }

    // ---- the card produces rows at all, which is the whole finding ---------------------------------------------------

    /** Three products sold in the window, ranked by revenue, each carrying what the card prints. */
    public function test_the_card_ranks_the_sellers_products_by_revenue(): void
    {
        $this->aProduct(id: 501, name: 'Paracetamol 500mg', sku: 'SKU-501', stock: 12);
        $this->aProduct(id: 502, name: 'Vitamin D3', sku: 'SKU-502', stock: 0);
        $this->aProduct(id: 503, name: 'Hand sanitiser', sku: 'SKU-503', stock: 7);

        $this->aDeliveredSaleOf(orderId: 1, productId: 501, amount: 100, on: '2027-03-14 09:00:00');
        $this->aDeliveredSaleOf(orderId: 2, productId: 502, amount: 400, on: '2027-03-14 10:00:00');
        $this->aDeliveredSaleOf(orderId: 3, productId: 503, amount: 250, on: '2027-03-13 10:00:00');

        $rows = $this->card();

        $this->assertSame(['Vitamin D3', 'Hand sanitiser', 'Paracetamol 500mg'], array_column($rows, 'name'), 'highest revenue first');
        $this->assertSame(
            ['id' => 502, 'name' => 'Vitamin D3', 'sku' => 'SKU-502', 'units' => 1, 'revenue' => 400.0, 'stock' => 0],
            $rows[0],
            'and each row carries the six fields the card prints, including the stock that makes it an out-of-stock warning',
        );
    }

    /** Several lines of one product are one row, with the units and the revenue added up. */
    public function test_repeat_sales_of_one_product_are_one_row(): void
    {
        $this->aProduct(id: 501, name: 'Paracetamol 500mg', sku: 'SKU-501', stock: 12);

        $this->aDeliveredSaleOf(orderId: 1, productId: 501, amount: 100, on: '2027-03-13 09:00:00', qty: 2);
        $this->aDeliveredSaleOf(orderId: 2, productId: 501, amount: 150, on: '2027-03-14 09:00:00', qty: 3);

        $rows = $this->card();

        $this->assertCount(1, $rows);
        $this->assertSame(5, $rows[0]['units']);
        $this->assertSame(650.0, $rows[0]['revenue'], 'two lines of this product, 100x2 and 150x3');
    }

    /**
     * **The state that was unreachable.** A seller with no sales must get `[]`, which the view renders as the empty
     * state. Before the fix every answer was `null` — the skeleton — whether the seller had sold anything or not, so
     * this assertion is the one that proves the card now has more than one outcome.
     */
    public function test_a_seller_with_no_sales_gets_the_empty_state_and_not_the_skeleton(): void
    {
        $this->aProduct(id: 501, name: 'Paracetamol 500mg', sku: 'SKU-501', stock: 12);

        $card = $this->theWholeCard();

        $this->assertSame(['rows' => [], 'currency_code' => null, 'refused_because' => null], $card, 'an empty list is the empty state; null would be the skeleton');
    }

    // ---- and it is still only this seller's, and still only this window ----------------------------------------------

    /** Another seller's sale of the same product is not in this seller's card. */
    public function test_another_sellers_sale_is_not_in_this_sellers_card(): void
    {
        $this->aProduct(id: 501, name: 'Paracetamol 500mg', sku: 'SKU-501', stock: 12);

        $this->aDeliveredSaleOf(orderId: 1, productId: 501, amount: 100, on: '2027-03-14 09:00:00');
        $this->aDeliveredSaleOf(orderId: 2, productId: 501, amount: 900, on: '2027-03-14 10:00:00', sellerId: self::SELLER + 1);

        $this->assertSame(100.0, $this->card()[0]['revenue'], "the other seller's 900.00 is not this seller's");
    }

    /**
     * Nor is the house's, which shares this seller's `seller_id`.
     *
     * `OrderDetail::ofSeller` is what keeps it out, by requiring the LINE's order to be a seller's order — its own
     * docblock says "the in-house shop's lines carry seller_id 1 too". Pinned here because this card reaches the
     * lines through that scope and would otherwise be the next surface to leak it.
     */
    public function test_the_houses_sale_is_not_in_this_sellers_card(): void
    {
        $this->aProduct(id: 501, name: 'Paracetamol 500mg', sku: 'SKU-501', stock: 12);

        $this->aDeliveredSaleOf(orderId: 1, productId: 501, amount: 100, on: '2027-03-14 09:00:00');
        $this->aDeliveredSaleOf(orderId: 2, productId: 501, amount: 900, on: '2027-03-14 10:00:00', sellerIs: 'admin');

        $this->assertSame(100.0, $this->card()[0]['revenue'], "the house's 900.00 is not this seller's");
    }

    /** A sale outside the window is outside the card, which is the predicate that used to be ambiguous. */
    public function test_a_sale_before_the_window_is_not_counted(): void
    {
        $this->aProduct(id: 501, name: 'Paracetamol 500mg', sku: 'SKU-501', stock: 12);

        $this->aDeliveredSaleOf(orderId: 1, productId: 501, amount: 100, on: '2027-03-14 09:00:00');
        $this->aDeliveredSaleOf(orderId: 2, productId: 501, amount: 900, on: '2027-01-05 09:00:00');

        $this->assertSame(100.0, $this->card()[0]['revenue'], 'the January sale is not in the last seven days');
    }

    /** A product nobody bought is not in a card that ranks what sells. */
    public function test_a_product_with_no_delivered_line_is_not_listed(): void
    {
        $this->aProduct(id: 501, name: 'Paracetamol 500mg', sku: 'SKU-501', stock: 12);
        $this->aProduct(id: 502, name: 'Never sold', sku: 'SKU-502', stock: 99);

        $this->aDeliveredSaleOf(orderId: 1, productId: 501, amount: 100, on: '2027-03-14 09:00:00');

        $this->assertSame(['Paracetamol 500mg'], array_column($this->card(), 'name'));
    }

    /** The card is capped, and keeps the highest earners rather than the first it found. */
    public function test_the_card_keeps_the_highest_earners_up_to_its_limit(): void
    {
        foreach (range(1, 4) as $n) {
            $this->aProduct(id: 500 + $n, name: 'Product ' . $n, sku: 'SKU-' . $n, stock: 5);
            $this->aDeliveredSaleOf(orderId: $n, productId: 500 + $n, amount: $n * 100, on: '2027-03-14 09:00:00');
        }

        $card = app(HomeMetrics::class)->topProducts(sellerId: self::SELLER, period: '7d', limit: 2);

        $this->assertSame(['Product 4', 'Product 3'], array_column($card['rows'], 'name'));
    }

    // ---- and the figure says which money it is in ---------------------------------------------------------------------

    /**
     * With `gcc.seller.revenue_by_currency` on and one currency in the window, the card is the same ranking with the
     * code of the money beside it — which is what the other seller-facing figures already do.
     */
    public function test_with_the_switch_on_one_currency_keeps_the_ranking_and_names_itself(): void
    {
        config(['gcc.seller.revenue_by_currency' => true]);

        $this->aProduct(id: 501, name: 'Paracetamol 500mg', sku: 'SKU-501', stock: 12);
        $this->aProduct(id: 502, name: 'Vitamin D3', sku: 'SKU-502', stock: 3);

        $this->aDeliveredSaleOf(orderId: 1, productId: 501, amount: 100, on: '2027-03-14 09:00:00');
        $this->aDeliveredSaleOf(orderId: 2, productId: 502, amount: 400, on: '2027-03-14 10:00:00');

        $card = $this->theWholeCard();

        $this->assertSame('SAR', $card['currency_code']);
        $this->assertNull($card['refused_because']);
        $this->assertSame(['Vitamin D3', 'Paracetamol 500mg'], array_column($card['rows'], 'name'));
    }

    /**
     * **The owner's instruction, on this card.** Two currencies in the window and there is no figure to rank by: a
     * riyal total and a dirham total are not comparable, and no exchange rate exists in this change. So the card
     * carries no rows and the reason the other six surfaces already give, rather than a ranking a seller cannot
     * trust or a revenue column that silently adds two monies together.
     */
    public function test_with_the_switch_on_two_currencies_refuse_the_ranking_rather_than_adding_them(): void
    {
        config(['gcc.seller.revenue_by_currency' => true]);

        $this->aProduct(id: 501, name: 'Paracetamol 500mg', sku: 'SKU-501', stock: 12);
        $this->aProduct(id: 502, name: 'Vitamin D3', sku: 'SKU-502', stock: 3);

        $this->aDeliveredSaleOf(orderId: 1, productId: 501, amount: 100, on: '2027-03-14 09:00:00');
        $this->aDeliveredSaleOf(orderId: 2, productId: 502, amount: 400, on: '2027-03-14 10:00:00', currency: 'AED');

        $card = $this->theWholeCard();

        $this->assertSame(SellerMarketTotals::CURRENCIES_DIFFER, $card['refused_because']);
        $this->assertSame([], $card['rows'], 'and no ranking at all, rather than one taken across two monies');
        $this->assertNull($card['currency_code']);
    }

    /** Money of two currencies ranks nothing, pieces do: the shelf stands by what was sold most, and says no money. */
    public function test_two_currencies_rank_the_shelf_by_the_pieces_sold(): void
    {
        $this->aProduct(id: 501, name: 'Paracetamol 500mg', sku: 'SKU-501', stock: 12);
        $this->aProduct(id: 502, name: 'Vitamin D3', sku: 'SKU-502', stock: 3);

        $this->aDeliveredSaleOf(orderId: 1, productId: 501, amount: 10, on: '2027-03-14 09:00:00', qty: 5);
        $this->aDeliveredSaleOf(orderId: 2, productId: 502, amount: 400, on: '2027-03-14 10:00:00', currency: 'AED');

        $shelf = app(HomeMetrics::class)->mostSold(sellerId: self::SELLER, period: '7d');

        $this->assertSame(['Paracetamol 500mg', 'Vitamin D3'], array_column($shelf, 'name'));
        $this->assertSame(['id' => 501, 'name' => 'Paracetamol 500mg', 'sku' => 'SKU-501', 'units' => 5, 'stock' => 12], $shelf[0]);
    }

    /** And with the switch OFF the same two currencies are the mixed sum the platform prints today, unchanged. */
    public function test_with_the_switch_off_two_currencies_are_the_mixed_sum_as_before(): void
    {
        $this->aProduct(id: 501, name: 'Paracetamol 500mg', sku: 'SKU-501', stock: 12);
        $this->aProduct(id: 502, name: 'Vitamin D3', sku: 'SKU-502', stock: 3);

        $this->aDeliveredSaleOf(orderId: 1, productId: 501, amount: 100, on: '2027-03-14 09:00:00');
        $this->aDeliveredSaleOf(orderId: 2, productId: 502, amount: 400, on: '2027-03-14 10:00:00', currency: 'AED');

        $card = $this->theWholeCard();

        $this->assertNull($card['refused_because'], 'the switch is what withholds a figure, and it is off');
        $this->assertNull($card['currency_code'], 'and no key of the change appears while it is off');
        $this->assertSame(['Vitamin D3', 'Paracetamol 500mg'], array_column($card['rows'], 'name'));
    }

    // ---- and the card the seller actually looks at ---------------------------------------------------------------------

    /**
     * The four states rendered, because the shape this service returns is read by a Blade template and a template
     * that indexes the wrong key fails at the seller's screen rather than here.
     *
     * Every other metric is passed as `null` so each of its own branches renders its skeleton, which leaves this card
     * as the only thing under test.
     */
    public function test_the_card_renders_each_of_its_four_states(): void
    {
        $rendered = $this->theCardRenderedWith(null);
        $this->assertStringContainsString(translate('this_part_did_not_answer'), $rendered, 'not answered says so and offers to ask again, where every seller used to get a skeleton that never ended');

        $rendered = $this->theCardRenderedWith(['rows' => [], 'currency_code' => null, 'refused_because' => null]);
        $this->assertStringContainsString(translate('no_sales_in_this_period'), $rendered, 'nothing sold is the empty state');

        $rendered = $this->theCardRenderedWith(['rows' => [], 'currency_code' => null, 'refused_because' => SellerMarketTotals::CURRENCIES_DIFFER]);
        $this->assertStringContainsString(translate(SellerMarketTotals::CURRENCIES_DIFFER), $rendered, 'and a refusal says why, in the words the other surfaces use');
        $this->assertStringNotContainsString(translate('the_products_that_sell_appear_here_ranked_by_revenue'), $rendered, 'a refusal is not "you sold nothing"');

        $rendered = $this->theCardRenderedWith([
            'rows' => [['id' => 501, 'name' => 'Paracetamol 500mg', 'sku' => 'SKU-501', 'units' => 3, 'revenue' => 450.0, 'stock' => 0]],
            'currency_code' => 'SAR',
            'refused_because' => null,
        ]);
        $this->assertStringContainsString('Paracetamol 500mg', $rendered);
        $this->assertStringContainsString('SKU-501', $rendered);
        $this->assertStringContainsString('450', $rendered);
        $this->assertStringContainsString('SAR', $rendered, 'the figure says which money it is in');
    }

    public function test_somebody_who_may_not_see_the_money_of_the_shop_reads_none_on_this_page(): void
    {
        $this->assertStringContainsString(translate('what_was_sold'), $this->theCardRenderedWith(null));

        session(['seller_staff_id' => 999999]);
        $rendered = $this->theCardRenderedWith(null);

        foreach (['what_was_sold', 'the_balance_service_did_not_answer', 'top_products'] as $part) {
            $this->assertStringNotContainsString(translate($part), $rendered);
        }
        $this->assertStringContainsString(translate('what_needs_you_today'), $rendered, 'and the page is still a page');
    }

    private function theCardRenderedWith(?array $topProducts): string
    {
        return view('seller-views.home', [
            'period' => '7d',
            'periods' => ['today', '7d', '30d', '90d'],
            'compare' => true,
            'kpis' => null,
            'trend' => null,
            'topProducts' => $topProducts,
            'briefing' => null,
            'summary' => null,
            'balances' => null,
            'withdrawable' => 0,
            'currency' => 'SAR',
            'health' => null,
        ])->render();
    }

    // ---- the rows ----------------------------------------------------------------------------------------------------

    /** The rows the card lists. */
    private function card(): array
    {
        return $this->theWholeCard()['rows'];
    }

    private function theWholeCard(): array
    {
        return app(HomeMetrics::class)->topProducts(sellerId: self::SELLER, period: '7d');
    }

    private function aProduct(int $id, string $name, string $sku, int $stock): void
    {
        DB::table('products')->insert([
            'id' => $id, 'name' => $name, 'code' => $sku, 'current_stock' => $stock,
            'created_at' => Carbon::parse('2027-01-01 00:00:00'), 'updated_at' => Carbon::parse('2027-01-01 00:00:00'),
        ]);
    }

    /**
     * One delivered line of a named product.
     *
     * `aDeliveredSale()` always writes line `500 + $orderId`, which is right for the revenue tests it was built for
     * and wrong here, where the product under test is the point. So the order comes from the trait and the line is
     * written here.
     */
    private function aDeliveredSaleOf(
        int $orderId,
        int $productId,
        float $amount,
        string $on,
        int $qty = 1,
        int $sellerId = self::SELLER,
        string $sellerIs = 'seller',
        string $currency = 'SAR',
    ): void {
        $at = Carbon::parse($on);
        $this->aDeliveredSale(orderId: $orderId, amount: $amount * $qty, currency: $currency, on: $at, sellerId: $sellerId, sellerIs: $sellerIs);

        DB::table('order_details')->where('order_id', $orderId)->delete();
        DB::table('order_details')->insert([
            'order_id' => $orderId, 'product_id' => $productId, 'seller_id' => $sellerId, 'qty' => $qty, 'price' => $amount,
            'discount' => 0, 'tax' => 0, 'tax_model' => 'exclude', 'delivery_status' => 'delivered', 'payment_status' => 'paid',
            'is_stock_decreased' => 1, 'variation' => '[]',
            'product_details' => json_encode(['id' => $productId, 'name' => 'Product ' . $productId, 'unit_price' => $amount]),
            'created_at' => $at, 'updated_at' => $at,
        ]);
    }
}
