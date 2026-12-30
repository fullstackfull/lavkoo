<?php

namespace Tests\Feature\Analytics;

use App\Events\OrderChangedStatus;
use App\Services\Analytics\Analytics;
use App\Services\Analytics\AnalyticsEvent;
use App\Services\Analytics\EventRecorder;
use App\Services\Analytics\Reporting\WhatEachCurrencyTook;
use App\Services\Analytics\Reporting\Window;
use App\Services\Analytics\VisitorContext;
use App\Services\Privacy\ConsentRules;
use App\Services\Refund\RefundClaims;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Tests\Support\SetsAnOperatingRule;
use Tests\TestCase;

/** Whoever delivers, cancels or takes back an order, the figures of the shop hear of it once, and the seller's own system too. */
final class AnOrderThatIsDeliveredOrCancelledIsCountedTest extends TestCase
{
    use SetsAnOperatingRule;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-06-15 12:00:00');
        $this->operatingRule(key: 'language', value: []);
        $this->operatingRule(key: ConsentRules::RULE, value: '{}');
        $this->operatingRule(key: 'analytics_enabled', value: true);
        $this->plainTable(name: 'analytics_events', columns: 'id name category visitor_id session_id channel user_type user_id entity_type entity_id vendor_id value currency quantity path properties dedupe_key is_bot is_internal occurred_at');
        $this->plainTable(name: 'analytics_daily', columns: 'id date dimension dimension_key sessions visitors new_visitors pageviews events bounces engaged_sessions duration_seconds cart_adds checkouts orders revenue computed_at updated_at created_at');
        Schema::dropIfExists('orders');
        Schema::create('orders', static function ($table): void {
            $table->id();
            $table->string('order_status', 50)->default('pending');
            $table->string('payment_method', 100);
            $table->double('order_amount')->default(0);
            $table->string('currency_code')->nullable();
            $table->string('seller_is')->nullable();
            $table->bigInteger('seller_id')->nullable();
            $table->timestamps();
        });
        foreach ([1 => 100, 2 => 40, 3 => 25] as $id => $amount) {
            DB::table('orders')->insert(['id' => $id, 'order_status' => 'pending', 'payment_method' => 'cash_on_delivery', 'seller_is' => 'admin', 'order_amount' => $amount, 'currency_code' => 'SAR']);
        }
    }

    public function test_every_road_an_order_moves_on_is_counted_once_and_by_its_name(): void
    {
        $claims = app(RefundClaims::class);
        $this->assertTrue($claims->claimOrderStatus(orderId: 1, status: 'delivered'));
        $this->assertFalse($claims->claimOrderStatus(orderId: 1, status: 'delivered'));
        $claims->claimCancellationByItsCustomer(orderId: 2);
        $claims->claimOrderStatus(orderId: 3, status: 'returned');
        app(EventRecorder::class)->flush();

        $this->assertSame(
            [[AnalyticsEvent::ORDER_DELIVERED, '1', 100.0], [AnalyticsEvent::ORDER_CANCELLED, '2', 40.0], [AnalyticsEvent::ORDER_RETURNED, '3', 25.0]],
            DB::table('analytics_events')->orderBy('id')->get()->map(static fn (object $event): array => [$event->name, (string) $event->entity_id, (float) $event->value])->all(),
        );
    }

    public function test_a_move_a_person_of_the_shop_makes_counts_and_is_nobodys_visit(): void
    {
        $this->mock(VisitorContext::class, static function ($context): void {
            $context->shouldReceive('isInternal')->andReturn(true);
            $context->shouldReceive('visitorId')->andReturn('the-panel');
            $context->shouldReceive('userType')->andReturn('admin');
            $context->shouldReceive('userId')->andReturn(1);
            $context->shouldIgnoreMissing();
        });
        app(RefundClaims::class)->claimOrderStatus(orderId: 1, status: 'delivered');
        app(EventRecorder::class)->flush();

        $event = DB::table('analytics_events')->sole();
        $this->assertSame([EventRecorder::NOBODY, 0, null], [$event->visitor_id, (int) $event->is_internal, $event->user_id]);
    }

    public function test_a_move_that_is_rolled_back_is_told_to_nobody(): void
    {
        Event::fake([OrderChangedStatus::class]);
        DB::beginTransaction();
        app(RefundClaims::class)->claimOrderStatus(orderId: 1, status: 'delivered');
        DB::rollBack();

        Event::assertNotDispatched(OrderChangedStatus::class);
    }

    public function test_what_was_cancelled_is_taken_off_what_was_sold(): void
    {
        foreach ([1 => 100.0, 2 => 40.0] as $order => $amount) {
            app(Analytics::class)->orderPlaced(orderId: $order, amount: $amount, currency: 'SAR');
        }
        app(RefundClaims::class)->claimCancellationByItsCustomer(orderId: 2);
        app(EventRecorder::class)->flush();

        $till = app(WhatEachCurrencyTook::class)->in(Window::make('7d'))['SAR'];
        $this->assertEquals([140.0, 40.0, 2], [$till['revenue'], $till['lost'], $till['orders']]);
    }
}
