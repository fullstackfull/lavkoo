<?php

namespace Tests\Feature\Monitoring;

use App\Models\Admin;
use App\Services\Monitoring\Support\Clock;
use App\Support\WorkForTheClock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ViewErrorBag;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\TestCase;

/** The page of the queues says who sends the letters and the parcel of an order in a shop without a worker, and how many wait. */
final class WhatAnOrderLeavesForTheClockIsSaidTest extends TestCase
{
    use OpensTheWholeShop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();
        View::share('errors', new ViewErrorBag());
        config(['monitoring.connection' => config('database.default'), 'queue.default' => 'sync']);
        Schema::hasTable('monitoring_scheduled_runs') || (require database_path('installation-tables/2026_08_24_000002_create_monitoring_operations_tables.php'))->up();
        $this->actingAs((new Admin())->forceFill(['id' => 1, 'admin_role_id' => 1, 'status' => 1, 'name' => 'Owner']), 'admin')->withoutMiddleware();
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    private function page(): string
    {
        return (string) $this->get(route('admin.monitoring.section', 'queues'))->assertOk()->getContent();
    }

    public function test_each_way_is_said_and_what_waits_is_counted(): void
    {
        $waits = translate('who_orders_waits_until_the_letters_and_the_parcel_of_the_order_are_sent');
        $byTheClock = translate('the_letters_and_the_parcel_of_an_order_are_sent_by_the_clock_of_the_shop_within_a_minute');

        $page = $this->page();
        $this->assertStringContainsString($waits, $page, 'no worker and no clock');
        $this->assertStringContainsString(route('admin.monitoring.section', 'scheduler'), $page);

        DB::table('monitoring_scheduled_runs')->insert(['task' => WorkForTheClock::TAKES_UP_WHAT_IS_KEPT, 'status' => 'success', 'started_at' => Clock::now()->subMinute()->toDateTimeString()]);
        WorkForTheClock::leave(static fn (): bool => true);

        $page = $this->page();
        $this->assertStringContainsString($byTheClock, $page);
        $this->assertStringNotContainsString($waits, $page);
        $this->assertStringContainsString(explode(':count', translate('orders_whose_letters_wait_for_the_clock_:count_the_first_for_:time'))[0] . '1', $page);

        config(['queue.default' => 'database']);
        $this->assertStringNotContainsString($byTheClock, $this->page(), 'a worker takes them');
    }
}
