<?php

namespace Tests\Feature\Security;

use App\Services\Marketplace\SellerMarketTotals;
use App\Services\Vendor\VendorDashboardStatsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\SellsInSeveralCurrencies;
use Tests\TestCase;

/**
 * The vendor dashboard's revenue, order count and trend must hold the seller's own sales and nothing else.
 *
 * ## Why this can go wrong at all
 *
 * `orders` identifies a sale by a PAIR of columns, not one. `CartManager.php:593` and `OrderManager.php:3049` both
 * write `'seller_id' => ($product->added_by == 'admin') ? 1 : $product->user_id`, so **the platform's own in-house
 * orders are stored as `seller_id = 1`** with `seller_is = 'admin'`, while a vendor's are stored with that vendor's
 * user id and `seller_is = 'seller'`. Seller 1 is an ordinary registered vendor — the first one — so a query that
 * filters on `seller_id` alone cannot tell that vendor's sales from the house's.
 *
 * The platform knows this everywhere else. `OrderDetail::ofSeller` pairs them. `Tests\Feature\Security\
 * SellerApiOrderScopingTest` already asserts the seller API refuses the in-house order that shares its id.
 * `VendorDashboardStatsService::inventoryAlerts()` pairs `user_id` with `added_by = 'seller'` in the method directly
 * above the ones under test. The schema itself carries `idx_orders_seller_is_seller_id` (added
 * `2026_02_25_163505`), which says the pair is the access key. Three queries in that service filtered on `seller_id`
 * alone:
 *
 *   salesSummary()            revenue and order count for the window
 *   salesSummaryByCurrency()  the same, grouped by the currency each order was taken in
 *   hasOrdersBefore()         whether there is any history to compare the window against
 *
 * ## Why the existing tests could not catch it
 *
 * `BuildsSellerMarketWorld` seeds an in-house order deliberately — `sellerId: self::SELLER, sellerIs: 'admin'` — but
 * `SellsInSeveralCurrencies::buildASellerSellingInAnyCurrency()` clears every seeded order so each test can state
 * exactly what was sold. Correct for what those tests are about, and it removed the one row that would have shown
 * this. So the orders here are stated explicitly, in-house ones included.
 *
 * Each test asserts the in-house row IS in the table before asserting it is not counted, because "excluded" and
 * "never inserted" produce the same number.
 */
class VendorDashboardCountsOnlyTheSellersOwnOrdersTest extends TestCase
{
    use DatabaseTransactions;
    use SellsInSeveralCurrencies;

    private const MONTH_FROM = '2027-03-10 00:00:00';
    private const MONTH_TO = '2027-03-15 00:00:00';

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildASellerSellingInAnyCurrency();
    }

    protected function tearDown(): void
    {
        $this->tearDownTheSellerSellingInAnyCurrency();
        parent::tearDown();
    }

    // ---- the figure the seller reads off the card ---------------------------------------------------------------------

    /**
     * One sale of the seller's and one of the house's, in the same window, under the same `seller_id`.
     *
     * Before the fix this answered 1,400.00 and two orders: the seller was shown the platform's trading as their own.
     */
    public function test_an_in_house_sale_is_not_counted_as_the_sellers_revenue(): void
    {
        $this->aDeliveredSale(orderId: 1, amount: 400, currency: 'SAR', on: Carbon::parse('2027-03-12 09:00:00'));
        $this->anInHouseSale(orderId: 2, amount: 1000, currency: 'SAR', on: Carbon::parse('2027-03-13 09:00:00'));

        $this->assertSame(1, $this->inHouseOrdersUnderThisSellersId(), 'the in-house row is there to be wrongly counted');

        $summary = $this->dashboard()->salesSummary(sellerId: self::SELLER, from: self::MONTH_FROM, to: self::MONTH_TO);

        $this->assertSame(400.0, $summary['revenue'], "the house's 1,000.00 is not this seller's money");
        $this->assertSame(1, $summary['orders'], "nor is it one of this seller's orders");
    }

    /** And a seller who sold nothing is told they sold nothing, however well the house did. */
    public function test_a_seller_with_no_sales_of_their_own_reads_zero(): void
    {
        $this->anInHouseSale(orderId: 1, amount: 1000, currency: 'SAR', on: Carbon::parse('2027-03-12 09:00:00'));

        $summary = $this->dashboard()->salesSummary(sellerId: self::SELLER, from: self::MONTH_FROM, to: self::MONTH_TO);

        $this->assertSame(0.0, $summary['revenue']);
        $this->assertSame(0, $summary['orders']);
    }

    // ---- with the currency naming on, the leak also WITHHELD a figure the seller was entitled to ----------------------

    /**
     * The second consequence, and the worse one. With `gcc.seller.revenue_by_currency` on, a window holding more than
     * one currency carries no combined figure at all — correctly, because adding riyals to dirhams is not addition.
     *
     * So an in-house order in another currency did not merely inflate this seller's revenue: it **refused** it. A
     * seller who trades only in riyals read "currencies differ" and no revenue at all, because the house took a
     * dirham order that shared their `seller_id`.
     */
    public function test_an_in_house_sale_in_another_currency_does_not_withhold_the_sellers_own_figure(): void
    {
        $this->turnTheCurrencyNamingOn();

        $this->aDeliveredSale(orderId: 1, amount: 400, currency: 'SAR', on: Carbon::parse('2027-03-12 09:00:00'));
        $this->anInHouseSale(orderId: 2, amount: 90, currency: 'AED', on: Carbon::parse('2027-03-13 09:00:00'));

        $this->assertSame(1, $this->inHouseOrdersUnderThisSellersId());

        $summary = $this->dashboard()->salesSummary(sellerId: self::SELLER, from: self::MONTH_FROM, to: self::MONTH_TO);

        $this->assertSame(400.0, $summary['revenue'], 'one currency, one figure');
        $this->assertSame('SAR', $summary['currency_code']);
        $this->assertSame(1, $summary['orders']);
        $this->assertArrayNotHasKey(
            'revenue_refused_because',
            $summary,
            "this seller sells in one currency; the house's dirhams are not a reason to withhold their riyals",
        );
    }

    /** The grouped figures hold the seller's currencies only, so nothing downstream can add the house's back in. */
    public function test_the_per_currency_breakdown_holds_only_the_sellers_own_currencies(): void
    {
        $this->turnTheCurrencyNamingOn();

        $this->aDeliveredSale(orderId: 1, amount: 400, currency: 'SAR', on: Carbon::parse('2027-03-12 09:00:00'));
        $this->aDeliveredSale(orderId: 2, amount: 50, currency: 'AED', on: Carbon::parse('2027-03-12 10:00:00'));
        $this->anInHouseSale(orderId: 3, amount: 7000, currency: 'KWD', on: Carbon::parse('2027-03-13 09:00:00'));

        $summary = $this->dashboard()->salesSummary(sellerId: self::SELLER, from: self::MONTH_FROM, to: self::MONTH_TO);

        $this->assertSame(SellerMarketTotals::CURRENCIES_DIFFER, $summary['revenue_refused_because'], 'this seller really does hold two');
        $this->assertSame(2, $summary['orders'], 'their two orders, not three');
        $this->assertSame(
            ['AED' => 50.0, 'SAR' => 400.0],
            $this->figuresByCurrency($summary),
            'and no KWD line, which is the house trading and not this seller',
        );
    }

    // ---- and the comparison must not invent a baseline out of the house's history -------------------------------------

    /**
     * `salesWithComparison` reports `no_baseline` rather than a percentage when the seller has no earlier trading,
     * precisely so that the card never prints a fabricated trend. `hasOrdersBefore()` answered that question with
     * `seller_id` alone, so the HOUSE's earlier orders gave this seller a history they never had.
     *
     * Measured before the fix, this one mislabels rather than fabricates: the state read `new` instead of
     * `no_baseline`, because the seller's own previous window was then genuinely empty and growth from zero is `new`.
     * Both are honest non-numeric states, so the damage here is a wrong word. The fabricated PERCENTAGE is the next
     * test, where the seller does have a previous month and the house's 9,000.00 landed in it.
     */
    public function test_the_houses_earlier_trading_is_not_this_sellers_baseline(): void
    {
        $this->aDeliveredSale(orderId: 1, amount: 400, currency: 'SAR', on: Carbon::parse('2027-03-12 09:00:00'));
        $this->anInHouseSale(orderId: 2, amount: 1000, currency: 'SAR', on: Carbon::parse('2027-03-01 09:00:00'));

        $this->assertSame(1, $this->inHouseOrdersUnderThisSellersId());

        $comparison = $this->dashboard()->salesWithComparison(sellerId: self::SELLER, from: self::MONTH_FROM, to: self::MONTH_TO);

        $this->assertSame('no_baseline', $comparison['revenue']['state'], 'this seller has no earlier month to be compared with');
        $this->assertNull($comparison['revenue']['change'], 'and so there is no percentage to print');
        $this->assertSame(400.0, $comparison['revenue']['current']);
    }

    /** A seller who really does have history still gets their comparison, and it is theirs alone. */
    public function test_a_sellers_own_earlier_month_is_still_compared(): void
    {
        $this->aDeliveredSale(orderId: 1, amount: 400, currency: 'SAR', on: Carbon::parse('2027-03-12 09:00:00'));
        $this->aDeliveredSale(orderId: 2, amount: 200, currency: 'SAR', on: Carbon::parse('2027-03-06 09:00:00'));
        $this->anInHouseSale(orderId: 3, amount: 9000, currency: 'SAR', on: Carbon::parse('2027-03-06 10:00:00'));

        $comparison = $this->dashboard()->salesWithComparison(sellerId: self::SELLER, from: self::MONTH_FROM, to: self::MONTH_TO);

        $this->assertSame(400.0, $comparison['revenue']['current']);
        $this->assertSame(200.0, $comparison['revenue']['previous'], "their own previous month, not the house's 9,000.00");
        $this->assertSame(100.0, $comparison['revenue']['change']);
        $this->assertSame('up', $comparison['revenue']['direction']);
    }

    // ---- what must keep working ---------------------------------------------------------------------------------------

    /**
     * The teeth check for every exclusion above: the same rows, read by the same service, for the seller they really
     * belong to. If `seller_is = 'seller'` were filtering too much, these figures would be wrong too.
     */
    public function test_the_sellers_own_orders_are_all_still_counted(): void
    {
        $this->aDeliveredSale(orderId: 1, amount: 400, currency: 'SAR', on: Carbon::parse('2027-03-12 09:00:00'));
        $this->aDeliveredSale(orderId: 2, amount: 100, currency: 'SAR', on: Carbon::parse('2027-03-13 09:00:00'));
        $this->aDeliveredSale(orderId: 3, amount: 25, currency: 'SAR', on: Carbon::parse('2027-03-14 09:00:00'));

        $summary = $this->dashboard()->salesSummary(sellerId: self::SELLER, from: self::MONTH_FROM, to: self::MONTH_TO);

        $this->assertSame(525.0, $summary['revenue']);
        $this->assertSame(3, $summary['orders']);
    }

    /** An order of ANOTHER seller's is excluded as it always was, and by a different column. */
    public function test_another_sellers_order_is_still_not_counted(): void
    {
        $this->aDeliveredSale(orderId: 1, amount: 400, currency: 'SAR', on: Carbon::parse('2027-03-12 09:00:00'));
        $this->aDeliveredSale(orderId: 2, amount: 800, currency: 'SAR', on: Carbon::parse('2027-03-13 09:00:00'), sellerId: self::SELLER + 1);

        $summary = $this->dashboard()->salesSummary(sellerId: self::SELLER, from: self::MONTH_FROM, to: self::MONTH_TO);

        $this->assertSame(400.0, $summary['revenue']);
        $this->assertSame(1, $summary['orders']);
    }

    // ---- the rows ----------------------------------------------------------------------------------------------------

    /**
     * An in-house sale: the platform's own shop, stored under `seller_id = 1` because that is what the cart and the
     * order writer both do with a product `added_by` admin.
     */
    private function anInHouseSale(int $orderId, float $amount, ?string $currency, Carbon $on): void
    {
        $this->aDeliveredSale(orderId: $orderId, amount: $amount, currency: $currency, on: $on, sellerId: self::SELLER, sellerIs: 'admin');
    }

    private function inHouseOrdersUnderThisSellersId(): int
    {
        return DB::table('orders')->where('seller_id', self::SELLER)->where('seller_is', 'admin')->count();
    }

    /** @return array<string, float> currency code => figure, ordered by code so the assertion reads the same anywhere. */
    private function figuresByCurrency(array $summary): array
    {
        $figures = [];
        foreach ($summary['revenue_by_currency'] ?? [] as $line) {
            $figures[(string) $line['currency_code']] = (float) $line['revenue'];
        }
        ksort($figures);

        return $figures;
    }

    private function dashboard(): VendorDashboardStatsService
    {
        return app(VendorDashboardStatsService::class);
    }
}
