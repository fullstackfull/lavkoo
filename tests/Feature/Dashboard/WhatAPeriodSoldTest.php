<?php

namespace Tests\Feature\Dashboard;

use App\Services\Dashboard\DashboardPeriod;
use App\Services\Dashboard\SalesFigures;
use App\Services\Dashboard\SalesGoals;
use App\Services\Reports\ReportWindow;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\SellsInSeveralCurrencies;
use Tests\Support\TeachesSqliteTheDateFunctionsOfMysql;
use Tests\TestCase;

/** The figures the dashboard counts up and draws, for sales in several markets and currencies. Today is Monday, 15 March 2027, at noon. */
class WhatAPeriodSoldTest extends TestCase
{
    use SellsInSeveralCurrencies;
    use TeachesSqliteTheDateFunctionsOfMysql;

    private int $orders = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildASellerSellingInAnyCurrency();
        $this->teachSqliteTheDateFunctionsOfMysql();
        $this->switchStorefrontsOn();
        DB::table('currencies')->insert(array_map(static fn (string $code): array => ['name' => $code, 'symbol' => $code, 'code' => $code, 'exchange_rate' => '1', 'status' => 1], ['KWD', 'OMR']));
        Schema::dropIfExists('order_transactions');
        Schema::create('order_transactions', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->string('seller_is')->nullable();
            $table->string('status')->nullable();
            $table->decimal('seller_amount', 40, 20);
            $table->decimal('admin_commission', 40, 20);
            $table->string('currency_code', 8)->nullable();
            $table->decimal('currency_rate', 20, 8)->nullable();
            $table->timestamps();
        });
        Cache::flush();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('order_transactions');
        $this->tearDownTheSellerSellingInAnyCurrency();

        parent::tearDown();
    }

    public function test_money_of_two_currencies_stands_in_two_blocks_and_the_first_market_is_in_front(): void
    {
        $this->anOrder(on: '2027-03-10 09:00', amount: 40, market: 'KW', currency: 'KWD');
        $this->anOrder(on: '2027-03-10 10:00', amount: 100, market: 'SA', currency: 'SAR');
        $this->anOrder(on: '2027-03-11 10:00', amount: 150, market: 'SA', currency: 'SAR');

        $figures = $this->figuresOf($this->thisMonth());

        $this->assertSame([['SAR', 250.0], ['KWD', 40.0]], array_map(static fn (array $block): array => [$block['currency'], $block['value']], $figures['sales']));
        $this->assertSame(3, $figures['orders']['value']);
    }

    public function test_an_order_from_before_the_markets_is_counted_in_the_money_of_the_first_one(): void
    {
        $this->anOrder(on: '2027-03-10 09:00', amount: 70, market: null, currency: null);
        $this->anOrder(on: '2027-03-10 10:00', amount: 30, market: 'SA', currency: 'SAR');

        $this->assertSame([['SAR', 100.0]], array_map(static fn (array $block): array => [$block['currency'], $block['value']], $this->figuresOf($this->thisMonth())['sales']));
    }

    public function test_a_currency_the_platform_no_longer_keeps_is_not_added_to_another(): void
    {
        $this->anOrder(on: '2027-03-10 09:00', amount: 5000, market: 'QA', currency: 'QAR');
        $this->anOrder(on: '2027-03-10 10:00', amount: 30, market: 'SA', currency: 'SAR');

        $this->assertSame([30.0, 5000.0], array_column($this->figuresOf($this->thisMonth())['sales'], 'value'));
    }

    public function test_a_month_is_held_against_as_much_of_the_month_before_as_has_gone_by(): void
    {
        $this->anOrder(on: '2027-03-02 09:00', amount: 150, market: 'SA', currency: 'SAR');
        $this->anOrder(on: '2027-02-02 09:00', amount: 100, market: 'SA', currency: 'SAR');
        $this->anOrder(on: '2027-02-15 13:00', amount: 900, market: 'SA', currency: 'SAR');

        $figures = $this->figuresOf($this->thisMonth());

        $this->assertSame([150.0, 100.0, 50.0], [$figures['sales'][0]['value'], $figures['sales'][0]['before'], $figures['sales'][0]['change']]);
        $this->assertSame([1, 1], [$figures['orders']['value'], $figures['orders']['before']]);
        $this->assertSame(100.0, $figures['sales'][0]['series_before'][1]);
        $this->assertCount(15, $figures['sales'][0]['series_before']);
    }

    public function test_a_currency_that_was_only_sold_before_falls_to_nothing_instead_of_disappearing(): void
    {
        $this->anOrder(on: '2027-02-03 09:00', amount: 60, market: 'KW', currency: 'KWD');

        $block = $this->figuresOf($this->thisMonth())['sales'][0];

        $this->assertSame(['KWD', 0.0, 60.0, -100.0], [$block['currency'], $block['value'], $block['before'], $block['change']]);
    }

    public function test_a_line_stops_at_today_and_is_never_drawn_as_a_fall_into_the_days_to_come(): void
    {
        $this->anOrder(on: '2027-03-15 08:00', amount: 20, market: 'SA', currency: 'SAR');

        $series = $this->figuresOf($this->thisMonth())['sales'][0]['series'];

        $this->assertCount(31, $series);
        $this->assertSame([0.0, 20.0, null], [$series[13], $series[14], $series[15]]);
    }

    public function test_an_order_that_is_not_paid_is_an_order_and_not_yet_a_sale(): void
    {
        $this->anOrder(on: '2027-03-10 09:00', amount: 100, market: 'SA', currency: 'SAR');
        $this->anOrder(on: '2027-03-10 09:00', amount: 500, market: 'SA', currency: 'SAR', paid: false);

        $figures = $this->figuresOf($this->thisMonth());

        $this->assertSame([2, 1, 100.0], [$figures['orders']['value'], $figures['orders']['paid'], $figures['sales'][0]['value']]);
    }

    public function test_an_average_order_is_counted_over_the_paid_ones_and_there_is_none_where_none_was_paid(): void
    {
        $this->anOrder(on: '2027-03-10 09:00', amount: 100, market: 'SA', currency: 'SAR');
        $this->anOrder(on: '2027-03-10 18:00', amount: 50, market: 'SA', currency: 'SAR', soldBy: 'admin');
        $this->anOrder(on: '2027-03-11 09:00', amount: 25, market: null, currency: null);
        $this->anOrder(on: '2027-03-11 09:00', amount: 900, market: 'SA', currency: 'SAR', paid: false);
        $this->anOrder(on: '2027-02-03 09:00', amount: 40, market: 'SA', currency: 'SAR');
        $this->anOrder(on: '2027-02-03 09:00', amount: 900, market: 'SA', currency: 'SAR', paid: false);
        $this->anOrder(on: '2027-03-10 09:00', amount: 10, market: 'KW', currency: 'KWD', paid: false);

        [$riyals, $dinars] = $this->figuresOf($this->thisMonth())['sales'];

        $this->assertSame([3, 175.0, 58.33, 40.0], [$riyals['paid'], $riyals['value'], $riyals['average'], $riyals['average_before']]);
        $this->assertStringContainsString('58.33', $riyals['average_text']);
        $this->assertSame([2.0, 1.0, 0.0, null], [$riyals['paid_series'][9], $riyals['paid_series'][10], $riyals['paid_series'][11], $riyals['paid_series'][15]]);
        $this->assertSame([15, 1.0], [count($riyals['paid_series_before']), $riyals['paid_series_before'][2]]);
        $this->assertSame(['KWD', 0, 0.0, null, null, null], [$dinars['currency'], $dinars['paid'], $dinars['value'], $dinars['average'], $dinars['average_text'], $dinars['average_before']]);
    }

    public function test_what_did_not_stay_sold_is_told_in_its_own_money_on_the_day_it_was_ordered(): void
    {
        $this->anOrder(on: '2027-03-10 09:00', amount: 100, market: 'SA', currency: 'SAR');
        $this->anOrder(on: '2027-03-10 12:00', amount: 30, market: 'SA', currency: 'SAR', status: 'returned');
        $this->anOrder(on: '2027-03-11 09:00', amount: 5, market: 'SA', currency: 'SAR', paid: false, status: 'failed');
        $this->anOrder(on: '2027-02-03 09:00', amount: 60, market: 'SA', currency: 'SAR', paid: false, status: 'canceled');
        $this->anOrder(on: '2027-03-12 09:00', amount: 20, market: 'KW', currency: 'KWD');
        $this->anOrder(on: '2027-03-12 09:00', amount: 2.5, market: 'KW', currency: 'KWD', paid: false, status: 'canceled');

        [$riyals, $dinars] = $this->figuresOf($this->thisMonth())['sales'];

        $this->assertSame([130.0, 35.0, 60.0], [$riyals['value'], $riyals['back'], $riyals['back_before']]);
        $this->assertStringContainsString('35.00', $riyals['back_text']);
        $this->assertSame([30.0, 5.0, 0.0, null], [$riyals['back_series'][9], $riyals['back_series'][10], $riyals['back_series'][11], $riyals['back_series'][15]]);
        $this->assertSame([15, 60.0], [count($riyals['back_series_before']), $riyals['back_series_before'][2]]);
        $this->assertSame(['KWD', 20.0, 2.5, 0.0], [$dinars['currency'], $dinars['value'], $dinars['back'], $dinars['back_before']]);
        $this->assertSame([2.5], array_column($this->figuresOf($this->thisMonth(market: 'KW'))['sales'], 'back'));
    }

    public function test_a_currency_with_nothing_but_a_canceled_order_stands_with_a_sale_of_zero(): void
    {
        $this->anOrder(on: '2027-03-10 09:00', amount: 100, market: 'SA', currency: 'SAR');
        $this->anOrder(on: '2027-03-12 09:00', amount: 12, market: 'KW', currency: 'KWD', paid: false, status: 'canceled');

        $sales = $this->figuresOf($this->thisMonth())['sales'];

        $this->assertSame(['SAR', 'KWD'], array_column($sales, 'currency'));
        $this->assertSame([0.0, 0, 12.0], [$sales[1]['value'], $sales[1]['paid'], $sales[1]['back']]);
    }

    public function test_where_nothing_was_ordered_nothing_came_back_and_no_order_is_averaged(): void
    {
        $block = $this->figuresOf($this->thisMonth(market: 'OM'))['sales'][0];

        $this->assertSame([0.0, 0, null, null, 0.0], [$block['value'], $block['paid'], $block['average'], $block['average_text'], $block['back']]);
        $this->assertSame([31, 31, null], [count($block['paid_series']), count($block['back_series']), $block['back_series'][15]]);
    }

    #[DataProvider('periods')]
    public function test_the_places_of_a_period_and_of_the_one_before_are_written_so_that_each_can_stand_alone(string $type, string $marks, ?string $marksBefore, ?string $pointedAtBefore): void
    {
        $period = $this->periodOf(type: $type);
        $described = $period->described();
        $sold = $this->figuresOf($period)['orders'];

        $this->assertSame([$marks, $marksBefore, $pointedAtBefore], [$described['marks'][0], $described['before_marks'][0] ?? null, $described['before_long_labels'][0] ?? null]);
        $this->assertCount(count($sold['series']), $described['marks']);
        $this->assertCount(count($sold['series_before']), $described['before_marks'] ?? []);
        $this->assertCount(count($sold['series_before']), $described['before_long_labels'] ?? []);
    }

    public static function periods(): array
    {
        return [
            'a day' => [ReportWindow::TODAY, '00:00', '00:00', 'Sunday 00:00'],
            'a week' => [ReportWindow::THIS_WEEK, 'Monday', 'Monday', 'Monday 8 March'],
            'a month' => [ReportWindow::THIS_MONTH, '1 March', '1 February', 'Monday 1 February'],
            'a year' => [ReportWindow::THIS_YEAR, 'January', 'January', 'January 2026'],
            'everything there is, which began five years ago' => [DashboardPeriod::EVERYTHING, '2022', null, null],
        ];
    }

    public function test_what_the_house_sold_and_what_the_vendors_sold_is_together_what_was_sold(): void
    {
        $this->anOrder(on: '2027-03-10 09:00', amount: 100, market: 'SA', currency: 'SAR', soldBy: 'admin');
        $this->anOrder(on: '2027-03-10 11:00', amount: 40, market: 'SA', currency: 'SAR');

        $block = $this->figuresOf($this->thisMonth())['sales'][0];

        $this->assertSame([140.0, 100.0, 40.0], [$block['series'][9], $block['in_house'][9], $block['vendors'][9]]);
    }

    public function test_the_money_handed_out_is_shared_between_the_house_the_vendors_and_the_commission(): void
    {
        $kuwait = $this->anOrder(on: '2027-03-09 09:00', amount: 10, market: 'KW', currency: 'KWD');
        $saudi = $this->anOrder(on: '2027-03-09 09:00', amount: 200, market: 'SA', currency: 'SAR');
        $own = $this->anOrder(on: '2027-03-09 09:00', amount: 50, market: 'SA', currency: 'SAR', soldBy: 'admin');
        $this->aShare(order: $kuwait, currency: 'KWD', seller: 9, commission: 1);
        $this->aShare(order: $saudi, currency: 'SAR', seller: 180, commission: 20);
        $this->aShare(order: $own, currency: 'SAR', seller: 50, commission: 0, soldBy: 'admin');
        $this->aShare(order: $saudi, currency: 'SAR', seller: 700, commission: 70, status: 'hold');

        [$riyals, $dinars] = $this->figuresOf($this->thisMonth())['shares'];

        $this->assertSame(['SAR', 50.0, 180.0, 20.0], [$riyals['currency'], $riyals['in_house'][9], $riyals['vendors'][9], $riyals['commission'][9]]);
        $this->assertSame(['KWD', 9.0, 1.0], [$dinars['currency'], $dinars['vendors'][9], $dinars['commission'][9]]);
        $this->assertSame(['KWD'], array_column($this->figuresOf($this->thisMonth(market: 'KW'))['shares'], 'currency'));
    }

    public function test_one_market_shows_its_own_orders_and_a_market_without_a_sale_a_zero_in_its_own_money(): void
    {
        $this->anOrder(on: '2027-03-10 09:00', amount: 100, market: 'SA', currency: 'SAR');
        $this->anOrder(on: '2027-03-10 09:00', amount: 10, market: 'KW', currency: 'KWD');

        $kuwait = $this->figuresOf($this->thisMonth(market: 'KW'));
        $oman = $this->figuresOf($this->thisMonth(market: 'OM'));

        $this->assertSame([1, 'KWD', 10.0], [$kuwait['orders']['value'], $kuwait['sales'][0]['currency'], $kuwait['sales'][0]['value']]);
        $this->assertCount(1, $kuwait['sales']);
        $this->assertSame([0, 'OMR', 0.0], [$oman['orders']['value'], $oman['sales'][0]['currency'], $oman['sales'][0]['value']]);
    }

    public function test_an_order_stands_at_one_stage_and_every_stage_is_named(): void
    {
        $this->anOrder(on: '2027-03-10 09:00', status: 'pending');
        $this->anOrder(on: '2027-03-10 09:00', status: 'pending');
        $this->anOrder(on: '2027-03-10 09:00', status: 'out_for_delivery');

        $this->assertSame(
            ['pending' => 2, 'confirmed' => 0, 'processing' => 0, 'out_for_delivery' => 1, 'delivered' => 0, 'returned' => 0, 'canceled' => 0, 'failed' => 0],
            app(SalesFigures::class)->stagesOf(period: $this->thisMonth()),
        );
    }

    public function test_an_order_is_laid_on_the_day_and_the_hour_it_was_placed(): void
    {
        $this->anOrder(on: '2027-03-14 21:15');
        $this->anOrder(on: '2027-03-15 09:40');
        $this->anOrder(on: '2027-03-08 09:05');

        $hours = app(SalesFigures::class)->hoursOf(period: $this->thisMonth());

        $this->assertSame([1, 2, 3], [$hours[0][21], $hours[1][9], array_sum(array_map(array_sum(...), $hours))]);
        $this->assertSame([7, 24], [count($hours), count($hours[6])]);
    }

    public function test_the_hours_of_a_short_period_are_read_from_four_whole_weeks(): void
    {
        $day = new DashboardPeriod(type: ReportWindow::TODAY, window: ReportWindow::make(type: ReportWindow::TODAY), market: 'KW');
        $habit = $day->longEnoughForAHabit();

        $this->assertSame(['2027-02-16', '2027-03-15', 'KW'], [$habit->window->from->toDateString(), $habit->window->to->toDateString(), $habit->market]);

        $year = new DashboardPeriod(type: ReportWindow::THIS_YEAR, window: ReportWindow::make(type: ReportWindow::THIS_YEAR));
        $this->assertSame($year, $year->longEnoughForAHabit());
    }

    public function test_an_order_comes_from_the_storefront_the_till_or_the_channel_that_brought_it(): void
    {
        Schema::create('external_order_mappings', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->string('sales_channel');
        });
        $this->anOrder(on: '2027-03-10 09:00');
        $this->anOrder(on: '2027-03-10 09:00');
        $this->anOrder(on: '2027-03-10 09:00', type: 'POS');
        DB::table('external_order_mappings')->insert(['order_id' => $this->anOrder(on: '2027-03-10 09:00'), 'sales_channel' => 'noon']);

        try {
            $this->assertSame(['noon' => 1, 'pos' => 1, 'storefront' => 2], collect(app(SalesFigures::class)->sourcesOf(period: $this->thisMonth()))->sortKeys()->all());
        } finally {
            Schema::drop('external_order_mappings');
        }
    }

    public function test_a_goal_is_reached_by_the_paid_orders_of_its_own_market_in_its_own_money(): void
    {
        $this->anOrder(on: '2027-03-10 09:00', amount: 300, market: 'SA', currency: 'SAR');
        $this->anOrder(on: '2027-03-10 09:00', amount: 700, market: 'SA', currency: 'SAR', paid: false);
        $this->anOrder(on: '2027-02-27 09:00', amount: 900, market: 'SA', currency: 'SAR');
        $this->anOrder(on: '2027-03-10 09:00', amount: 50, market: 'KW', currency: 'KWD');
        $goals = app(SalesGoals::class);
        $goals->set(market: 'SA', goal: 1000.0);
        $goals->set(market: 'KW', goal: 40.0);

        [$saudi, $kuwait] = $goals->progress(market: null);

        $this->assertSame(['SA', 300.0, 30.0, 17, 31], [$saudi['market'], $saudi['reached'], $saudi['percent'], $saudi['days_left'], $saudi['days_in_all']]);
        $this->assertStringContainsString('41.18', $saudi['needed_a_day_text']);
        $this->assertSame(['KW', 125.0, null], [$kuwait['market'], $kuwait['percent'], $kuwait['needed_a_day_text']]);
        $this->assertSame(['KW'], array_column($goals->progress(market: 'KW'), 'market'));
    }

    /** A goal of another country was set while the shop sold there too: it is kept, and nobody of a shop of one country is asked how far it has come (DEF-PORT-61). */
    public function test_a_shop_of_one_country_reads_its_own_goal_alone(): void
    {
        config(['gcc.storefronts.enabled' => false]);
        $goals = app(SalesGoals::class);
        $goals->set(market: 'SA', goal: 1000.0);
        $goals->set(market: 'KW', goal: 40.0);

        $this->assertSame(['SA'], array_column($goals->progress(market: null), 'market'));
        $this->assertSame(['SA' => 1000.0, 'KW' => 40.0], $goals->all());
    }

    public function test_a_goal_of_nothing_takes_the_goal_away(): void
    {
        $goals = app(SalesGoals::class);
        $goals->set(market: 'SA', goal: 1000.0);
        $goals->set(market: 'KW', goal: 40.0);
        $goals->set(market: 'SA', goal: null);

        $this->assertSame(['KW' => 40.0], $goals->all());
        $this->assertSame([], $goals->progress(market: 'SA'));
    }

    private function thisMonth(?string $market = null): DashboardPeriod
    {
        return $this->periodOf(type: ReportWindow::THIS_MONTH, market: $market);
    }

    private function periodOf(string $type, ?string $market = null): DashboardPeriod
    {
        $window = $type === DashboardPeriod::EVERYTHING ? ReportWindow::since(first: Carbon::today()->subYears(5)) : ReportWindow::make(type: $type);

        return new DashboardPeriod(type: $type, window: $window, market: $market);
    }

    private function figuresOf(DashboardPeriod $period): array
    {
        return app(SalesFigures::class)->of(period: $period);
    }

    private function anOrder(string $on, float $amount = 10, ?string $market = 'SA', ?string $currency = 'SAR', bool $paid = true, string $soldBy = 'seller', string $status = 'delivered', string $type = 'default_type'): int
    {
        $this->aDeliveredSale(orderId: ++$this->orders, amount: $amount, currency: $currency, on: Carbon::parse($on), sellerIs: $soldBy);
        DB::table('orders')->where('id', $this->orders)->update([
            'storefront_country' => $market, 'payment_status' => $paid ? 'paid' : 'unpaid', 'order_status' => $status, 'order_type' => $type,
        ]);

        return $this->orders;
    }

    private function aShare(int $order, string $currency, float $seller, float $commission, string $soldBy = 'seller', string $status = 'disburse'): void
    {
        DB::table('order_transactions')->insert([
            'order_id' => $order, 'seller_is' => $soldBy, 'status' => $status, 'seller_amount' => $seller, 'admin_commission' => $commission,
            'currency_code' => $currency, 'currency_rate' => 1, 'created_at' => '2027-03-10 10:00:00', 'updated_at' => '2027-03-10 10:00:00',
        ]);
    }
}
