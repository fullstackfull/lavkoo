<?php

namespace Tests\Feature\Storefront;

use App\Services\Marketplace\SellerMarketTotals;
use App\Services\SellerCenter\Lists\HomeMetrics;
use App\Services\SellerIntelligence\DailyBriefingService;
use App\Services\Vendor\VendorDashboardStatsService;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\SellsInSeveralCurrencies;
use Tests\TestCase;

/**
 * The four seller-facing revenue figures, with `gcc.seller.revenue_by_currency` ON (E-18).
 *
 * The owner's instruction was one sentence: do not add riyals, dirhams and dinars into one Revenue value with no currency named. Four figures
 * still did, each a single `SUM(...)` over every order of a window whatever currency the order was taken in, printed under the store's own
 * currency:
 *
 *   - the vendor dashboard's "revenue this month", and its percentage against the previous month ({@see VendorDashboardStatsService});
 *   - Seller Home's sales and average-order KPIs ({@see HomeMetrics::kpis()});
 *   - Seller Home's sales trend, one point per day ({@see HomeMetrics::trend()});
 *   - the daily briefing's revenue and its day-over-day percentage ({@see DailyBriefingService}), which the seller app reads from
 *     `GET api/v3/seller/seller-center/control-tower/briefing`.
 *
 * With the switch on each figure carries its currency, the sum across currencies is withheld rather than printed, and the comparison is
 * refused wherever it would be taken between two different currencies -- the same refusal, in the same words, that {@see SellerMarketTotals}
 * already gives the payout screen, the ledger statement, the stock value, the two seller reports, the reconciliation and the seller
 * analytics summary.
 *
 * Nothing here converts anything. There is no exchange rate in the change at all, because turning two currencies into one figure is a
 * financial decision the owner has not made.
 */
class SellerRevenueNamesItsCurrencyTest extends TestCase
{
    use DatabaseTransactions;
    use SellsInSeveralCurrencies;

    /** The dashboard's window and the window it is compared against, which `salesWithComparison` derives from the pair it is given. */
    private const MONTH_FROM = '2027-03-10 00:00:00';
    private const MONTH_TO = '2027-03-15 00:00:00';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildASellerSellingInAnyCurrency();
        $this->turnTheCurrencyNamingOn();
    }

    protected function tearDown(): void
    {
        $this->tearDownTheSellerSellingInAnyCurrency();

        parent::tearDown();
    }

    // ---- the seller of one currency, which is every seller today -------------------------------------------------------

    /** One currency: the figure the dashboard has always printed, with the code of the money it is in beside it. */
    public function test_a_dashboard_month_in_one_currency_keeps_its_figure_and_names_the_currency(): void
    {
        $this->aDeliveredSale(orderId: 1, amount: 400, currency: 'SAR', on: Carbon::parse('2027-03-12 09:00:00'));
        $this->aDeliveredSale(orderId: 2, amount: 100, currency: 'SAR', on: Carbon::parse('2027-03-13 09:00:00'));

        $summary = $this->dashboard()->salesSummary(sellerId: self::SELLER, from: self::MONTH_FROM, to: self::MONTH_TO);

        $this->assertSame(500.0, $summary['revenue']);
        $this->assertSame('SAR', $summary['currency_code']);
        $this->assertSame(2, $summary['orders']);
        $this->assertArrayNotHasKey('revenue_refused_because', $summary, 'a seller of one currency is refused nothing');
    }

    /**
     * An order from before the storefront snapshot names no currency and is the store's own money.
     *
     * This is the Saudi behaviour that must not move: every order on the platform today has an empty `currency_code`, so reading such a row
     * as a currency of its own would withhold a figure that was always right.
     */
    public function test_orders_that_name_no_currency_are_the_stores_own_money(): void
    {
        $this->aDeliveredSale(orderId: 1, amount: 300, currency: null, on: Carbon::parse('2027-03-12 09:00:00'));
        $this->aDeliveredSale(orderId: 2, amount: 200, currency: 'SAR', on: Carbon::parse('2027-03-13 09:00:00'));

        $summary = $this->dashboard()->salesSummary(sellerId: self::SELLER, from: self::MONTH_FROM, to: self::MONTH_TO);

        $this->assertSame(500.0, $summary['revenue'], 'the unlabelled order joins the store\'s own currency rather than opening a group of its own');
        $this->assertSame('SAR', $summary['currency_code']);
        $this->assertNull($summary['revenue_refused_because'] ?? null);
    }

    /** A month with no sales at all is a zero in the store's own money, which is what the card has always shown. */
    public function test_a_month_with_no_sales_is_a_zero_in_the_stores_own_currency(): void
    {
        $summary = $this->dashboard()->salesSummary(sellerId: self::SELLER, from: self::MONTH_FROM, to: self::MONTH_TO);

        $this->assertSame(['revenue' => 0.0, 'currency_code' => 'SAR', 'revenue_by_currency' => [['currency_code' => 'SAR', 'revenue' => 0.0]], 'orders' => 0], $summary);
    }

    // ---- the seller of two currencies ----------------------------------------------------------------------------------

    /** Two currencies: no single figure at all, each currency's own real figure, and the reason in the answer. */
    public function test_a_dashboard_month_of_two_currencies_has_no_single_figure(): void
    {
        $this->aDeliveredSale(orderId: 1, amount: 1000, currency: 'SAR', on: Carbon::parse('2027-03-12 09:00:00'));
        $this->aDeliveredSale(orderId: 2, amount: 200, currency: 'AED', on: Carbon::parse('2027-03-13 09:00:00'));

        $summary = $this->dashboard()->salesSummary(sellerId: self::SELLER, from: self::MONTH_FROM, to: self::MONTH_TO);

        $this->assertNull($summary['revenue'], 'a thousand riyals and two hundred dirhams are not 1200 of anything');
        $this->assertNull($summary['currency_code']);
        $this->assertSame(SellerMarketTotals::CURRENCIES_DIFFER, $summary['revenue_refused_because']);
        $this->assertSame(
            [['currency_code' => 'AED', 'revenue' => 200.0], ['currency_code' => 'SAR', 'revenue' => 1000.0]],
            $summary['revenue_by_currency'],
        );
        $this->assertSame(2, $summary['orders'], 'an order in Riyadh and an order in Dubai are two orders: a count is never withheld');
    }

    /** The mixed sum is not merely unlabelled: it is nowhere in the answer, so nothing downstream can pick it up. */
    public function test_the_mixed_sum_appears_nowhere_in_the_answer(): void
    {
        $this->aDeliveredSale(orderId: 1, amount: 1000, currency: 'SAR', on: Carbon::parse('2027-03-12 09:00:00'));
        $this->aDeliveredSale(orderId: 2, amount: 200, currency: 'AED', on: Carbon::parse('2027-03-13 09:00:00'));

        $comparison = $this->dashboard()->salesWithComparison(sellerId: self::SELLER, from: self::MONTH_FROM, to: self::MONTH_TO);

        $this->assertStringNotContainsString('1200', json_encode($comparison), 'the sum across currencies is never computed, so it cannot be published');
    }

    /** Three markets, three figures, one refusal: the shape does not change with the number of currencies. */
    public function test_three_currencies_give_three_figures_and_one_refusal(): void
    {
        $this->aDeliveredSale(orderId: 1, amount: 1000, currency: 'SAR', on: Carbon::parse('2027-03-12 09:00:00'));
        $this->aDeliveredSale(orderId: 2, amount: 200, currency: 'AED', on: Carbon::parse('2027-03-12 10:00:00'));
        $this->aDeliveredSale(orderId: 3, amount: 30, currency: 'KWD', on: Carbon::parse('2027-03-12 11:00:00'));

        $summary = $this->dashboard()->salesSummary(sellerId: self::SELLER, from: self::MONTH_FROM, to: self::MONTH_TO);

        $this->assertSame(['AED', 'KWD', 'SAR'], array_column($summary['revenue_by_currency'], 'currency_code'));
        $this->assertSame([200.0, 30.0, 1000.0], array_column($summary['revenue_by_currency'], 'revenue'));
        $this->assertNull($summary['revenue']);
        $this->assertSame(3, $summary['orders']);
    }

    /** Another seller's currencies are another seller's: they cannot withhold this seller's figure. */
    public function test_another_sellers_second_currency_withholds_nothing(): void
    {
        $this->aDeliveredSale(orderId: 1, amount: 400, currency: 'SAR', on: Carbon::parse('2027-03-12 09:00:00'));
        $this->aDeliveredSale(orderId: 2, amount: 900, currency: 'AED', on: Carbon::parse('2027-03-12 09:00:00'), sellerId: self::OTHER_SELLER);

        $summary = $this->dashboard()->salesSummary(sellerId: self::SELLER, from: self::MONTH_FROM, to: self::MONTH_TO);

        $this->assertSame(400.0, $summary['revenue']);
        $this->assertSame('SAR', $summary['currency_code']);
    }

    // ---- the comparison against the previous period --------------------------------------------------------------------

    /** Both windows in one and the same currency: the percentage the card has always shown, with the currency named. */
    public function test_a_comparison_within_one_currency_is_still_a_comparison(): void
    {
        $this->aDeliveredSale(orderId: 1, amount: 100, currency: 'SAR', on: Carbon::parse('2027-03-07 09:00:00'));
        $this->aDeliveredSale(orderId: 2, amount: 150, currency: 'SAR', on: Carbon::parse('2027-03-12 09:00:00'));

        $revenue = $this->dashboard()->salesWithComparison(sellerId: self::SELLER, from: self::MONTH_FROM, to: self::MONTH_TO)['revenue'];

        $this->assertSame(150.0, $revenue['current']);
        $this->assertSame(100.0, $revenue['previous']);
        $this->assertSame(50.0, $revenue['change']);
        $this->assertSame(VendorDashboardStatsService::DIR_UP, $revenue['direction']);
        $this->assertSame('comparable', $revenue['state']);
        $this->assertSame('SAR', $revenue['currency_code']);
    }

    /** The month is riyals and the month before it was dirhams: there is no percentage between them. */
    public function test_a_comparison_between_two_different_currencies_is_refused(): void
    {
        $this->aDeliveredSale(orderId: 1, amount: 100, currency: 'AED', on: Carbon::parse('2027-03-07 09:00:00'));
        $this->aDeliveredSale(orderId: 2, amount: 150, currency: 'SAR', on: Carbon::parse('2027-03-12 09:00:00'));

        $revenue = $this->dashboard()->salesWithComparison(sellerId: self::SELLER, from: self::MONTH_FROM, to: self::MONTH_TO)['revenue'];

        $this->assertNull($revenue['change'], 'a riyal figure over a dirham figure is not a percentage');
        $this->assertNull($revenue['current']);
        $this->assertNull($revenue['direction']);
        $this->assertSame(VendorDashboardStatsService::STATE_CURRENCIES_DIFFER, $revenue['state']);
        $this->assertSame(SellerMarketTotals::CURRENCIES_DIFFER, $revenue['revenue_refused_because']);
        $this->assertSame([['currency_code' => 'SAR', 'revenue' => 150.0]], $revenue['revenue_by_currency'], 'what the month itself earned is still said');
    }

    /** A month that mixes currencies has no figure to take a percentage of either. */
    public function test_a_month_that_mixes_currencies_has_no_comparison(): void
    {
        $this->aDeliveredSale(orderId: 1, amount: 100, currency: 'SAR', on: Carbon::parse('2027-03-07 09:00:00'));
        $this->aDeliveredSale(orderId: 2, amount: 150, currency: 'SAR', on: Carbon::parse('2027-03-12 09:00:00'));
        $this->aDeliveredSale(orderId: 3, amount: 20, currency: 'KWD', on: Carbon::parse('2027-03-13 09:00:00'));

        $revenue = $this->dashboard()->salesWithComparison(sellerId: self::SELLER, from: self::MONTH_FROM, to: self::MONTH_TO)['revenue'];

        $this->assertSame(VendorDashboardStatsService::STATE_CURRENCIES_DIFFER, $revenue['state']);
        $this->assertNull($revenue['current']);
        $this->assertSame(
            [['currency_code' => 'KWD', 'revenue' => 20.0], ['currency_code' => 'SAR', 'revenue' => 150.0]],
            $revenue['revenue_by_currency'],
        );
    }

    /** The order count is compared whatever the currencies are: a count has none. */
    public function test_the_order_comparison_is_untouched_by_the_currencies(): void
    {
        $this->aDeliveredSale(orderId: 1, amount: 100, currency: 'AED', on: Carbon::parse('2027-03-07 09:00:00'));
        $this->aDeliveredSale(orderId: 2, amount: 150, currency: 'SAR', on: Carbon::parse('2027-03-12 09:00:00'));
        $this->aDeliveredSale(orderId: 3, amount: 20, currency: 'KWD', on: Carbon::parse('2027-03-13 09:00:00'));

        $orders = $this->dashboard()->salesWithComparison(sellerId: self::SELLER, from: self::MONTH_FROM, to: self::MONTH_TO)['orders'];

        $this->assertSame(2.0, $orders['current']);
        $this->assertSame(1.0, $orders['previous']);
        $this->assertSame(100.0, $orders['change']);
        $this->assertArrayNotHasKey('currency_code', $orders, 'a count is not money and carries no currency');
    }

    // ---- Seller Home's KPI strip ---------------------------------------------------------------------------------------

    /** One currency: the sales and average-order KPIs are the figures of before, each naming its currency. */
    public function test_the_home_money_kpis_name_their_currency_in_one_currency(): void
    {
        $this->aDeliveredSale(orderId: 1, amount: 120, currency: 'SAR', on: Carbon::parse('2027-03-14 09:00:00'));
        $this->aDeliveredSale(orderId: 2, amount: 80, currency: 'SAR', on: Carbon::parse('2027-03-14 10:00:00'));

        $kpis = $this->keyedKpis('7d');

        $this->assertSame(200.0, $kpis['sales']['value']);
        $this->assertSame('SAR', $kpis['sales']['currency_code']);
        $this->assertNull($kpis['sales']['refused_because']);
        $this->assertSame(100.0, $kpis['avg_order_value']['value'], 'two orders of 200 in all');
        $this->assertSame('SAR', $kpis['avg_order_value']['currency_code']);
    }

    /** Two currencies: no sales figure, no average, each currency's own figure, and the counts untouched. */
    public function test_the_home_money_kpis_are_withheld_across_two_currencies(): void
    {
        $this->aDeliveredSale(orderId: 1, amount: 120, currency: 'SAR', on: Carbon::parse('2027-03-14 09:00:00'));
        $this->aDeliveredSale(orderId: 2, amount: 80, currency: 'AED', on: Carbon::parse('2027-03-14 10:00:00'));

        $kpis = $this->keyedKpis('7d');

        $this->assertNull($kpis['sales']['value']);
        $this->assertSame(SellerMarketTotals::CURRENCIES_DIFFER, $kpis['sales']['refused_because']);
        $this->assertSame(
            [['currency_code' => 'AED', 'revenue' => 80.0], ['currency_code' => 'SAR', 'revenue' => 120.0]],
            $kpis['sales']['by_currency'],
        );
        $this->assertNull($kpis['avg_order_value']['value']);
        $this->assertSame([], $kpis['avg_order_value']['by_currency'], 'the window\'s order count is not kept by currency, so neither average can be published');

        $this->assertSame(2.0, $kpis['orders']['value']);
        $this->assertSame(2.0, $kpis['units']['value']);
        $this->assertArrayNotHasKey('currency_code', $kpis['orders']);
    }

    /** The sales KPI is published, and only the comparison refused, when the week before it was another currency. */
    public function test_a_week_in_one_currency_keeps_its_figure_when_the_week_before_was_another(): void
    {
        $this->aDeliveredSale(orderId: 1, amount: 500, currency: 'KWD', on: Carbon::parse('2027-03-05 09:00:00'));
        $this->aDeliveredSale(orderId: 2, amount: 120, currency: 'SAR', on: Carbon::parse('2027-03-14 09:00:00'));

        $kpis = $this->keyedKpis('7d');

        $this->assertSame(120.0, $kpis['sales']['value'], 'this week is riyals and that figure is true');
        $this->assertSame('SAR', $kpis['sales']['currency_code']);
        $this->assertNull($kpis['sales']['delta'], 'but there is no percentage against a week of dinars');
        $this->assertSame(SellerMarketTotals::CURRENCIES_DIFFER, $kpis['sales']['refused_because']);
    }

    // ---- Seller Home's sales trend -------------------------------------------------------------------------------------

    /** One currency: the one line the chart has always drawn, with the currency named. */
    public function test_the_trend_is_one_line_in_one_currency(): void
    {
        $this->aDeliveredSale(orderId: 1, amount: 90, currency: 'SAR', on: Carbon::parse('2027-03-15 09:00:00'));

        $trend = app(HomeMetrics::class)->trend(sellerId: self::SELLER, period: 'today');

        $this->assertSame([90.0], $trend['current']);
        $this->assertSame([0.0], $trend['previous']);
        $this->assertSame('SAR', $trend['currency_code']);
        $this->assertNull($trend['refused_because']);
        $this->assertSame([], $trend['by_currency']);
    }

    /** Two currencies: no single line, and one real line per currency over the same labels. */
    public function test_the_trend_becomes_one_line_per_currency(): void
    {
        $this->aDeliveredSale(orderId: 1, amount: 90, currency: 'SAR', on: Carbon::parse('2027-03-15 09:00:00'));
        $this->aDeliveredSale(orderId: 2, amount: 7, currency: 'KWD', on: Carbon::parse('2027-03-15 10:00:00'));
        $this->aDeliveredSale(orderId: 3, amount: 4, currency: 'KWD', on: Carbon::parse('2027-03-14 10:00:00'));

        $trend = app(HomeMetrics::class)->trend(sellerId: self::SELLER, period: 'today');

        $this->assertSame([null], $trend['current'], 'a line of riyals plus dinars is not a line');
        $this->assertSame([null], $trend['previous']);
        $this->assertNull($trend['currency_code']);
        $this->assertSame(SellerMarketTotals::CURRENCIES_DIFFER, $trend['refused_because']);
        $this->assertSame([
            ['currency_code' => 'KWD', 'current' => [7.0], 'previous' => [4.0]],
            ['currency_code' => 'SAR', 'current' => [90.0], 'previous' => [0.0]],
        ], $trend['by_currency']);
    }

    // ---- the daily briefing, which is what the seller app reads ---------------------------------------------------------

    /** One currency: the figure and the day-over-day percentage of before, with the currency named. */
    public function test_the_briefing_names_the_currency_of_the_day(): void
    {
        $this->aDeliveredSale(orderId: 1, amount: 200, currency: 'SAR', on: Carbon::parse('2027-03-14 09:00:00'));
        $this->aDeliveredSale(orderId: 2, amount: 300, currency: 'SAR', on: Carbon::parse('2027-03-15 09:00:00'));

        $briefing = app(DailyBriefingService::class)->forSeller(sellerId: self::SELLER);

        $this->assertSame(300.0, $briefing['today']['revenue']);
        $this->assertSame('SAR', $briefing['today']['currency_code']);
        $this->assertSame(200.0, $briefing['previous_day']['revenue']);
        $this->assertSame(50.0, $briefing['change']['revenue']);
    }

    /** A day of two currencies has no revenue figure, and no percentage against the day before it. */
    public function test_the_briefing_withholds_a_day_that_mixes_currencies(): void
    {
        $this->aDeliveredSale(orderId: 1, amount: 200, currency: 'SAR', on: Carbon::parse('2027-03-14 09:00:00'));
        $this->aDeliveredSale(orderId: 2, amount: 300, currency: 'SAR', on: Carbon::parse('2027-03-15 09:00:00'));
        $this->aDeliveredSale(orderId: 3, amount: 50, currency: 'AED', on: Carbon::parse('2027-03-15 10:00:00'));

        $briefing = app(DailyBriefingService::class)->forSeller(sellerId: self::SELLER);

        $this->assertNull($briefing['today']['revenue']);
        $this->assertSame(SellerMarketTotals::CURRENCIES_DIFFER, $briefing['today']['revenue_refused_because']);
        $this->assertSame(
            [['currency_code' => 'AED', 'revenue' => 50.0], ['currency_code' => 'SAR', 'revenue' => 300.0]],
            $briefing['today']['revenue_by_currency'],
        );
        $this->assertNull($briefing['change']['revenue']);
        $this->assertSame(2, $briefing['today']['orders'], 'the count of the day\'s orders is not withheld: two orders were placed, in two currencies');
    }

    /** Two days in two different currencies: both figures are true and there is no percentage between them. */
    public function test_the_briefing_takes_no_percentage_between_two_currencies(): void
    {
        $this->aDeliveredSale(orderId: 1, amount: 200, currency: 'AED', on: Carbon::parse('2027-03-14 09:00:00'));
        $this->aDeliveredSale(orderId: 2, amount: 300, currency: 'SAR', on: Carbon::parse('2027-03-15 09:00:00'));

        $briefing = app(DailyBriefingService::class)->forSeller(sellerId: self::SELLER);

        $this->assertSame(300.0, $briefing['today']['revenue']);
        $this->assertSame('SAR', $briefing['today']['currency_code']);
        $this->assertSame(200.0, $briefing['previous_day']['revenue']);
        $this->assertSame('AED', $briefing['previous_day']['currency_code']);
        $this->assertNull($briefing['change']['revenue'], 'three hundred riyals is not 50% more than two hundred dirhams');
        $this->assertSame(0.0, $briefing['change']['orders'], 'one order each day, which is a comparison that means something');
    }

    // ---- the card the seller actually reads ----------------------------------------------------------------------------

    /**
     * The vendor dashboard's revenue card, rendered.
     *
     * The service withholding the figure is only half the job: the card read `$revenue['current'] ?? 0` and printed it through
     * `<x-ui.money>`, which puts the STORE's currency symbol in front of whatever number it is given -- so a withheld figure would have been
     * printed as a confident zero in riyals. It now prints each currency's own figure and the reason there is no single one.
     */
    public function test_the_dashboard_card_prints_each_currency_rather_than_a_zero(): void
    {
        $this->aDeliveredSale(orderId: 1, amount: 1000, currency: 'SAR', on: Carbon::parse('2027-03-12 09:00:00'));
        $this->aDeliveredSale(orderId: 2, amount: 200, currency: 'AED', on: Carbon::parse('2027-03-13 09:00:00'));

        $card = $this->theRevenueCard();

        $this->assertStringContainsString('1,000.00 SAR', $card);
        $this->assertStringContainsString('200.00 AED', $card);
        $this->assertStringContainsString(translate(SellerMarketTotals::CURRENCIES_DIFFER), $card, 'the reason is on the card, not only in the answer');
        $this->assertStringNotContainsString('1,200', $card, 'and the sum across currencies is nowhere on it');
        $this->assertStringNotContainsString('SR', $card, 'nor is a figure printed under the store\'s own symbol');
    }

    /** One currency: the card is what it has always been -- the figure under the store's symbol -- with the code of the money added. */
    public function test_the_dashboard_card_in_one_currency_keeps_its_figure(): void
    {
        $this->aDeliveredSale(orderId: 1, amount: 1000, currency: 'SAR', on: Carbon::parse('2027-03-12 09:00:00'));
        $this->aDeliveredSale(orderId: 2, amount: 200, currency: 'SAR', on: Carbon::parse('2027-03-07 09:00:00'));

        $card = $this->theRevenueCard();

        $this->assertStringContainsString('1,000SR', $card, 'the month\'s own sales, through the money component the card has always used');
        $this->assertStringContainsString('<div class="text-muted small">SAR</div>', $card, 'and the code of the money it is in');
        $this->assertStringNotContainsString(translate(SellerMarketTotals::CURRENCIES_DIFFER), $card);
        $this->assertStringContainsString('badge-soft-success', $card, 'the comparison against the month before is still made: 1,000 against 200');
    }

    /** A shop that sells only in Kuwait: its month stood as so many riyals, in the riyal's decimals and under its sign, above the code KWD (d:146). */
    public function test_the_dashboard_card_of_a_dinar_shop_is_in_dinars_to_the_fils(): void
    {
        DB::table('currencies')->insert(['code' => 'KWD', 'symbol' => 'KD', 'exchange_rate' => 1, 'status' => 1]);
        $this->aDeliveredSale(orderId: 1, amount: 12.831, currency: 'KWD', on: Carbon::parse('2027-03-12 09:00:00'));
        $this->aDeliveredSale(orderId: 2, amount: 0.335, currency: 'KWD', on: Carbon::parse('2027-03-13 09:00:00'));

        $card = $this->theRevenueCard();

        $this->assertStringContainsString('13.166KD', $card);
        $this->assertStringContainsString('<div class="text-muted small">KWD</div>', $card);
        $this->assertStringNotContainsString('SR', $card, 'and nothing of it is a riyal');
    }

    /** Beside another currency too, a dinar figure keeps its third decimal and a riyal figure its two. */
    public function test_the_dashboard_card_prints_each_currency_in_its_own_decimals(): void
    {
        $this->aDeliveredSale(orderId: 1, amount: 1000.555, currency: 'SAR', on: Carbon::parse('2027-03-12 09:00:00'));
        $this->aDeliveredSale(orderId: 2, amount: 12.831, currency: 'KWD', on: Carbon::parse('2027-03-13 09:00:00'));

        $card = $this->theRevenueCard();

        $this->assertStringContainsString('1,000.56 SAR', $card);
        $this->assertStringContainsString('12.831 KWD', $card);
    }

    // ---- what the measurement found, and what became of it -------------------------------------------------------------

    /**
     * `HomeMetrics::topProducts()` could not run at all, on either engine, and so had never shown a seller anything.
     *
     * This task was briefed to look at the per-product revenue of Seller Home's top-products card as a figure that could be a sum across
     * currencies. It was not, because the query was never answered: `Revenue::lines()` filters `created_at` UNQUALIFIED and `topProducts()`
     * then joined `products`, which has a `created_at` of its own, so the statement was ambiguous on every engine.
     *
     * It was recorded here and deliberately not fixed, because making the card start working is a behaviour change on the path where this
     * switch is OFF, and this task could not move what a seller is shown. **It has since been fixed**, with the currency requirement this
     * test's earlier note set as the condition: see `tests/Feature/Storefront/SellerHomeTopProductsCardTest`. What is kept here is the one
     * assertion this file is still the right home for -- that the card's figures obey E-18 like every other figure in it.
     *
     * Two corrections to what the earlier note said, both measured since:
     *
     * - `HomeController::safely()` hands the view `null`, and the view renders `null` as `<x-sc.skeleton>`, NOT as the card's empty state.
     *   Every seller saw a loading shimmer that never resolved, which is why nobody reported an empty card.
     * - The page is live. `routes/seller/routes.php:58` serves it as `seller/overview`.
     */
    public function test_the_top_products_card_obeys_the_same_currency_rule_as_every_other_figure_here(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->string('code')->nullable();
            $table->integer('current_stock')->default(0);
        });
        DB::table('products')->insert(['id' => 501, 'name' => 'A product', 'code' => 'SKU-1', 'current_stock' => 4]);
        $this->aDeliveredSale(orderId: 1, amount: 120, currency: 'SAR', on: Carbon::parse('2027-03-14 09:00:00'));

        $card = app(HomeMetrics::class)->topProducts(sellerId: self::SELLER, period: '7d');

        $this->assertSame('SAR', $card['currency_code'], 'one currency, and the card says which');
        $this->assertNull($card['refused_because']);
        $this->assertSame(120.0, $card['rows'][0]['revenue'], 'and the figure is the real one, which it could never reach before');

        $this->aDeliveredSale(orderId: 2, amount: 90, currency: 'AED', on: Carbon::parse('2027-03-14 10:00:00'));
        DB::table('order_details')->where('order_id', 2)->update(['product_id' => 501]);

        $refused = app(HomeMetrics::class)->topProducts(sellerId: self::SELLER, period: '7d');

        $this->assertSame(SellerMarketTotals::CURRENCIES_DIFFER, $refused['refused_because'], 'two currencies have no figure to rank by');
        $this->assertSame([], $refused['rows'], 'and the riyals are not added to the dirhams to make one');
    }

    /** The revenue card of the vendor dashboard, rendered from the figures the dashboard service hands the view. */
    private function theRevenueCard(): string
    {
        return view('vendor-views.partials._operational-kpis', [
            'salesComparison' => $this->dashboard()->salesWithComparison(sellerId: self::SELLER, from: self::MONTH_FROM, to: self::MONTH_TO),
            'inventoryAlerts' => ['low_stock' => 0, 'out_of_stock' => 0, 'threshold' => 5],
        ])->render();
    }

    private function dashboard(): VendorDashboardStatsService
    {
        return app(VendorDashboardStatsService::class);
    }

    /** @return array<string, array<string, mixed>> the KPI strip by its keys, so a test names the KPI it is about */
    private function keyedKpis(string $period): array
    {
        return array_column(app(HomeMetrics::class)->kpis(sellerId: self::SELLER, period: $period), null, 'key');
    }
}
