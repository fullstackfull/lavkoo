<?php

namespace Tests\Feature\AdminPanel;

use App\Services\Orders\OrdersByTheirWait;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\SellsInSeveralCurrencies;
use Tests\TestCase;

/** The line at the head of a list of orders: every order that waits stands in exactly one group, and the days of a group are the days its list asks for. */
class OrdersByTheirWaitTest extends TestCase
{
    use SellsInSeveralCurrencies;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildASellerSellingInAnyCurrency();
        Carbon::setTestNow('2026-12-28 09:00:00');
        foreach ([0, 1, 2, 3, 7, 8, 40] as $place => $days) {
            $this->aDeliveredSale(orderId: 700 + $place, amount: 10, currency: 'SAR', on: Carbon::now()->subDays($days)->setTime(23 - $place * 3, 30));
            DB::table('orders')->where('id', 700 + $place)->update(['order_status' => 'pending', 'payment_status' => $days > 7 ? 'paid' : 'unpaid']);
        }
        $this->aDeliveredSale(orderId: 720, amount: 10, currency: 'SAR', on: Carbon::now()->subDays(60));
    }

    protected function tearDown(): void
    {
        $this->tearDownTheSellerSellingInAnyCurrency();
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_every_waiting_order_stands_in_the_group_of_its_days(): void
    {
        $groups = app(OrdersByTheirWait::class)->of(stage: 'pending');

        $this->assertSame(['longer' => 2, 'week' => 2, 'days' => 2, 'today' => 1], array_map(static fn (array $group): int => $group['count'], $groups));
        $this->assertSame(['2026-11-18', '2026-12-20'], [$groups['longer']['from'], $groups['longer']['to']]);
        $this->assertSame(['2026-12-21', '2026-12-25'], [$groups['week']['from'], $groups['week']['to']]);
        $this->assertSame(['2026-12-28', '2026-12-28'], [$groups['today']['from'], $groups['today']['to']]);
    }

    public function test_the_groups_are_narrowed_like_the_list_but_not_by_the_days_it_asks_for(): void
    {
        $groups = app(OrdersByTheirWait::class)->of(
            stage: 'pending',
            filters: ['date_type' => 'custom_date', 'from' => '2026-12-28', 'to' => '2026-12-28'],
            whereIn: ['payment_status' => ['paid']],
        );

        $this->assertSame(['longer' => 2, 'week' => 0, 'days' => 0, 'today' => 0], array_map(static fn (array $group): int => $group['count'], $groups));
    }

    public function test_nothing_is_said_of_a_stage_in_which_nothing_waits_and_of_one_that_is_over(): void
    {
        $this->assertSame([], app(OrdersByTheirWait::class)->of(stage: 'confirmed'));
        $this->assertSame([], app(OrdersByTheirWait::class)->of(stage: 'delivered'));
        $this->assertSame([], app(OrdersByTheirWait::class)->of(stage: 'all'));
    }
}
