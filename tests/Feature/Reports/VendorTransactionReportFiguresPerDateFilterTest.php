<?php

namespace Tests\Feature\Reports;

use Carbon\Carbon;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsReportScreenSales;

/**
 * Where a shop's two money books draw each of its sales, for each date filter: what it keeps of a sale, and what a discount cost it.
 *
 * The companion of {@see EarningReportFiguresPerDateFilterTest}. Until 2026-12-28 this file held the six chart statements of
 * `Vendor/TransactionReportController` that grouped by `DATE_FORMAT(created_at, '%D')` or by a weekday's name. The pages are drawn anew and those
 * statements are gone: both skylines come from the sales the page has read anyway ({@see \App\Services\Reports\WhatWasSoldOverTime::ofRead()}). What
 * they answered is still held here, on the page itself: two sales of the same weekday stand on their own days, and the year, the week and the day put
 * a sale where it was made.
 */
class VendorTransactionReportFiguresPerDateFilterTest extends ApiAddressTestCase
{
    use BuildsReportScreenSales;

    private const KEPT = '/vendor/transaction/order-list';

    private const SPENT = '/vendor/transaction/expense-list';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildReportScreenWorld();
        $this->setSetting('currency_model', 'single_currency');
        // The middle of the month that runs: the month and the year of a filter are asked of PHP's own clock, which does not travel.
        $this->travelTo(now()->startOfMonth()->addDays(16)->setTime(14, 30));
        $this->openThePanel(of: 'vendor');
    }

    public function test_two_sales_of_the_same_weekday_stand_on_their_own_days_of_the_month(): void
    {
        $this->aSaleWithACoupon(1, on: now()->startOfMonth()->setTime(9, 0), amount: 100, coupon: 10);
        $this->aSaleWithACoupon(2, on: now()->startOfMonth()->addDays(7)->setTime(9, 0), amount: 200, coupon: 20);

        $this->assertEquals([0 => 100.0, 7 => 200.0], $this->towers(page: self::KEPT, filter: 'this_month'));
        $this->assertEquals([0 => 10.0, 7 => 20.0], $this->towers(page: self::SPENT, filter: 'this_month'));
    }

    public function test_the_year_the_week_and_the_day_put_a_sale_where_it_was_made(): void
    {
        $this->aSaleWithACoupon(1, on: now(), amount: 100, coupon: 10);

        foreach (['this_year' => now()->month - 1, 'this_week' => (int) now()->startOfWeek()->diffInDays(now()), 'today' => 14] as $filter => $place) {
            $this->assertEquals([$place => 100.0], $this->towers(page: self::KEPT, filter: $filter), $filter);
            $this->assertEquals([$place => 10.0], $this->towers(page: self::SPENT, filter: $filter), $filter);
        }
    }

    public function test_the_days_a_shop_chose_itself_hold_only_their_own_sales(): void
    {
        $this->aSaleWithACoupon(1, on: now()->subDays(2), amount: 100, coupon: 10);
        $this->aSaleWithACoupon(2, on: now()->subDays(12), amount: 200, coupon: 20);
        $days = ['from' => now()->subDays(3)->toDateString(), 'to' => now()->toDateString()];

        $this->assertEquals([1 => 100.0], $this->towers(page: self::KEPT, filter: 'custom_date', days: $days));
        $this->assertEquals([1 => 10.0], $this->towers(page: self::SPENT, filter: 'custom_date', days: $days));
    }

    private function aSaleWithACoupon(int $order, Carbon $on, float $amount, float $coupon): void
    {
        $when = ['created_at' => $on, 'updated_at' => $on];
        $this->sell($order, $amount, self::RIYALS, $when + [
            'coupon_code' => 'SHOP', 'discount_type' => 'coupon_discount', 'coupon_discount_bearer' => 'seller', 'discount_amount' => $coupon,
        ], $when, $when);
    }

    /** @return array<int, float> the places of the skyline that hold something, and what they hold */
    private function towers(string $page, string $filter, array $days = []): array
    {
        $served = $this->get($page . '?' . http_build_query(['date_type' => $filter] + $days))->assertOk();
        $drawn = $page === self::KEPT ? $served->viewData('kept')['overTime'] : $served->viewData('spent');

        return array_filter(array_values($drawn['blocks'])[0]['values'] ?? []);
    }
}
