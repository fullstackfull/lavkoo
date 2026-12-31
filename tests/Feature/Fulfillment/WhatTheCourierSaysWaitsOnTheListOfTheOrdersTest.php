<?php

namespace Tests\Feature\Fulfillment;

use App\Models\Admin;
use App\Repositories\OrderRepository;
use App\Services\DeliverySyria\DeliverySyriaStatus;
use App\Services\DeliverySyria\FinishedByTheCourier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsCourierWebhookWorld;
use Tests\Support\Refund\CancelsPlacedOrders;

/** A courier that says "delivered" finishes no order by itself; the list of the orders says how many wait for a person, and shows them. */
class WhatTheCourierSaysWaitsOnTheListOfTheOrdersTest extends ApiAddressTestCase
{
    use BuildsCourierWebhookWorld, CancelsPlacedOrders;

    private const LIST = '/admin/orders/list/all';

    protected function setUp(): void
    {
        parent::setUp();

        $this->createOrderPipelineTables();
        $this->buildWhatACancellationReads();
        Schema::dropIfExists('order_status_histories');
        $this->buildTheTablesOnlyTheCourierWebhookWrites();
        $this->switchTheCourierIntegrationOn();

        $this->reported(301, 'out_for_delivery', DeliverySyriaStatus::DELIVERED);
        $this->reported(302, 'processing', DeliverySyriaStatus::DELIVERED);
        $this->reported(303, 'delivered', DeliverySyriaStatus::DELIVERED);
        $this->reported(304, 'out_for_delivery', DeliverySyriaStatus::CANCELED);
        $this->reported(305, 'out_for_delivery', DeliverySyriaStatus::SHIPPED);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('delivery_syria_parcels');
        Schema::dropIfExists('order_status_histories');
        $this->dropWhatACancellationReads();

        parent::tearDown();
    }

    private function reported(int $order, string $status, int $code): void
    {
        DB::table('orders')->insert([
            'id' => $order, 'customer_id' => 1, 'order_amount' => 10, 'payment_method' => 'cash_on_delivery', 'payment_status' => 'unpaid', 'order_status' => $status,
            'order_type' => 'default_type', 'seller_id' => 1, 'seller_is' => 'admin', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->aParcelDispatchedThroughUs(orderId: $order, invoice: (string) $order, tracking: 'T' . $order);
        DB::table('delivery_syria_parcels')->where('order_id', $order)->update(['courier_status' => $code]);
    }

    /** @return list<int> */
    private function listed(string $report): array
    {
        return app(OrderRepository::class)->getListWhereIn(orderBy: ['id' => 'asc'], filters: ['order_status' => 'all', 'courier_says' => $report], dataLimit: 'all')->pluck('id')->all();
    }

    public function test_only_the_orders_that_still_wait_for_a_yes_are_counted_and_listed(): void
    {
        $this->assertSame(['delivered' => 2, 'canceled' => 1], FinishedByTheCourier::waiting());
        $this->assertSame([[301, 302], [304]], [$this->listed('delivered'), $this->listed('canceled')]);

        DB::table('orders')->where('id', 304)->update(['order_status' => 'canceled']);
        $this->assertSame(['delivered' => 2], FinishedByTheCourier::waiting());
    }

    public function test_a_shop_without_this_courier_is_asked_nothing(): void
    {
        $this->switchTheCourierIntegrationOn(enabled: false);

        $this->assertSame([], FinishedByTheCourier::waiting());
        $this->assertNull(FinishedByTheCourier::asked('delivered'));
    }

    public function test_the_list_shows_the_count_and_offers_the_one_answer(): void
    {
        View::getFinder()->prependLocation(base_path('tests/Support/views'));
        $this->actingAs(Admin::findOrFail(1), 'admin');

        $this->get(self::LIST)->assertOk()->assertSee('courier_says=delivered')->assertSee('courier_says=canceled');
        $page = $this->get(self::LIST . '?courier_says=delivered')->assertOk();
        $this->assertSame([302, 301], $page->viewData('orders')->pluck('id')->sortDesc()->values()->all());
        $page->assertSee('data-k-bulk-status="delivered"', false)->assertDontSee('data-k-bulk-status="canceled"', false);
        $this->get(self::LIST . '?courier_says=anything')->assertOk();
    }
}
