<?php

namespace Tests\Feature\Reports;

use App\Models\Order;
use App\Services\Dashboard\DashboardPeriod;
use App\Services\Reports\ReportWindow;
use App\Services\Reports\WhatWasSoldOverTime;
use Carbon\Carbon;
use Closure;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsReportScreenSales;

/**
 * The skyline above a report is drawn from the orders the report handed over and from no others: a line for each currency they were sold in, every
 * order on its own day, with the period before beside it where the database can add it up.
 */
class TheSkylineOfAReportIsDrawnFromItsOwnOrdersTest extends ApiAddressTestCase
{
    use BuildsReportScreenSales;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildReportScreenWorld();
        $this->travelTo(Carbon::parse('2026-06-15 12:00:00'));
        $this->sell(1, 10.0, self::RIYALS, ['created_at' => '2026-06-03 09:00:00']);
        $this->sell(2, 30.0, self::RIYALS, ['created_at' => '2026-06-03 20:00:00']);
        $this->sell(3, 10.136, self::DINARS, ['created_at' => '2026-06-05 09:00:00']);
        $this->sell(4, 5.0, self::RIYALS, ['created_at' => '2026-05-04 09:00:00']);
        $this->printABlockPerCurrency();
    }

    public function test_every_order_stands_on_its_own_day_in_the_money_it_was_sold_in(): void
    {
        $blocks = $this->drawn(orders: fn (ReportWindow $window) => $window->apply(Order::query(), 'created_at'))['blocks'];

        $this->assertCount(2, $blocks);
        [$dinars, $riyals] = array_values($blocks);
        $this->assertSame([2 => 40.0], array_filter($riyals['values']), 'two sales of the third of June stand in one tower');
        $this->assertSame([2 => 2.0], array_filter($riyals['orders']));
        $this->assertSame([4 => 10.136], array_filter($dinars['values']), 'a dinar keeps its third decimal and is added to no riyal');
        $this->assertSame([3 => 5.0], array_filter($riyals['before']), 'the month before is laid beside it, day under day');
        $this->assertSame([], $dinars['before'], 'a currency nothing was sold in before has no line before');
    }

    public function test_orders_that_were_already_read_draw_the_same_line(): void
    {
        $period = new DashboardPeriod(type: 'this_month', window: ReportWindow::make(type: 'this_month'));
        $orders = $period->window->apply(Order::query(), 'created_at')->get();
        $read = app(WhatWasSoldOverTime::class)->ofRead(orders: $orders, period: $period, amountOf: static fn (object $order): float => (float) $order->order_amount);
        $summed = $this->drawn(orders: static fn (ReportWindow $window) => $window->apply(Order::query(), 'created_at'));

        foreach ($summed['blocks'] as $key => $block) {
            $this->assertEquals(array_filter($block['values']), array_filter($read['blocks'][$key]['values']));
            $this->assertSame($block['text'], $read['blocks'][$key]['text']);
        }
        $this->assertNull($read['period']['before'], 'what was not read is not promised');
    }

    /** The report's own narrowing is all there is: an order it left out, as it leaves out another country's for a member of staff, is in no tower. */
    public function test_an_order_the_report_leaves_out_is_in_no_tower(): void
    {
        $blocks = $this->drawn(orders: static fn (ReportWindow $window) => $window->apply(Order::query(), 'created_at')->where('orders.currency_code', 'KWD'))['blocks'];

        $this->assertCount(1, $blocks);
        $this->assertSame([10.136], array_values(array_filter(array_values($blocks)[0]['values'])));
    }

    private function drawn(Closure $orders): array
    {
        return app(WhatWasSoldOverTime::class)->of(orders: $orders, period: new DashboardPeriod(type: 'this_month', window: ReportWindow::make(type: 'this_month')));
    }
}
