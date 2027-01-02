<?php

namespace Tests\Feature\Fulfillment\Oto;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\ProviderCode;
use App\Models\Order;
use App\Models\OtoParcel;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\FulfillmentAggregator;
use App\Services\Fulfillment\FulfillmentCancellation;
use App\Services\Fulfillment\FulfillmentMoney;
use App\Services\Fulfillment\Providers\Oto\OtoAccounts;
use App\Services\Fulfillment\Providers\Oto\OtoAdapter;
use App\Services\Fulfillment\Providers\Oto\OtoParcels;
use App\Services\Fulfillment\Providers\Oto\OtoRefusal;
use App\Services\Fulfillment\Providers\Oto\OtoSwitch;
use App\Services\Fulfillment\ReconciliationService;
use App\Services\Fulfillment\ShipmentAccounts;
use App\Services\Fulfillment\ShipmentTracker;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;

/** From the plan of a parcel to its end, against the simulator: no unit twice, no parcel twice, no cash twice. */
class AParcelIsSentOnceThroughOtoTest extends OtoTestCase
{
    public function test_a_parcel_is_planned_released_booked_and_delivered(): void
    {
        $account = $this->accountThatSends();
        $shipment = $this->parcelOf($this->orderOf([1 => [2, 80.0]]), $account);

        $this->assertSame(FulfillmentStatus::Pending, $shipment->refresh()->status);
        $this->assertSame(0, $this->oto->callsTo('createOrder'), 'making a parcel here sends nothing');

        $shipment = $this->release($shipment);
        $sent = $this->oto->lastTo('createOrder');
        $this->assertSame(FulfillmentStatus::Submitted, $shipment->status);
        $this->assertSame($shipment->reference, $shipment->provider_reference);
        $this->assertSame(['paid', 0, 80, 'SAR'], [$sent['payment_method'], $sent['amount_due'], $sent['amount'], $sent['currency']]);
        $this->assertSame('Riyadh', $sent['customer']['city']);
        $this->assertSame('966551234567', $sent['customer']['mobile']);
        $this->assertSame([['productId' => 1, 'name' => 'Product 1', 'sku' => 'SKU1', 'quantity' => 2, 'price' => 40, 'rowTotal' => 80, 'currency' => 'SAR', 'itemOrigin' => 'SA']], $sent['items']);
        $this->assertSame(7109, $this->oto->lastTo('createShipment')['deliveryOptionId'], 'the cheapest of the allowed ones, not the cheapest of all');

        $number = $this->oto->settle('sim-refresh-one', $shipment->reference);
        $this->poll();
        $this->assertSame([$number, FulfillmentStatus::Processing], [$shipment->refresh()->tracking_number, $shipment->status]);
        $this->assertSame(OtoParcel::MADE, $this->factsOf($shipment)->shipment_state);

        $this->oto->move('sim-refresh-one', $shipment->reference, 'delivered');
        $this->poll();
        $this->assertSame(FulfillmentStatus::Delivered, $shipment->refresh()->status);
        $this->assertSame(FulfillmentAggregator::DELIVERED, app(FulfillmentAggregator::class)->summarize(100)->status);
    }

    public function test_with_the_sending_switches_shut_nothing_leaves(): void
    {
        $account = $this->accountThatSends();
        $shipment = $this->parcelOf($this->orderOf([1 => [1, 40.0]]), $account);
        $this->accounts()->save(id: $account->id, settings: ['switches' => [OtoSwitch::Booking->value => false]]);

        $this->assertSame(FulfillmentStatus::Held, $this->release($shipment)->status);
        $this->assertSame(0, $this->oto->callsTo('createOrder'));
    }

    public function test_a_rehearsal_sends_nothing_and_keeps_no_name(): void
    {
        $account = $this->accountThatSends(settings: ['dry_run' => true]);
        $shipment = $this->release($this->parcelOf($this->orderOf([1 => [1, 40.0]]), $account));

        $this->assertSame(FulfillmentStatus::DryRun, $shipment->status);
        $this->assertSame(0, $this->oto->callsTo('createOrder'));
        $this->assertStringNotContainsString('0551234567', json_encode($shipment->meta));
        $this->assertStringNotContainsString('966551234567', json_encode($shipment->meta));
    }

    /** @return array<string, array{0: string, 1: bool}> */
    public static function lostAnswers(): array
    {
        return ['the order was made' => ['createOrder', true], 'the order never arrived' => ['createOrder', false], 'the shipment was asked for' => ['createShipment', true], 'the shipment was never asked for' => ['createShipment', false]];
    }

    #[DataProvider('lostAnswers')]
    public function test_a_lost_answer_is_looked_for_and_never_sent_again_by_itself(string $endpoint, bool $wasDone): void
    {
        $shipment = $this->parcelOf($this->orderOf([1 => [1, 40.0]]), $this->accountThatSends());
        $wasDone ? $this->oto->loseAnswerOf($endpoint) : $this->oto->dropBefore($endpoint);
        $shipment = $this->release($shipment);
        $this->assertSame(FulfillmentStatus::ReconcilePending, $shipment->status);

        $asked = $this->oto->callsTo($endpoint);
        $this->release($shipment);
        foreach (range(1, 10) as $ignored) {
            app(ReconciliationService::class)->reconcile($shipment->id);
        }
        $this->assertSame($asked, $this->oto->callsTo($endpoint), 'it was asked once and only looked for since');

        if ($endpoint === 'createOrder' && $wasDone) {
            $this->assertSame(FulfillmentStatus::Submitted, $shipment->refresh()->status, 'the order stands at OTO, so its shipment, never asked for, was');
            $this->assertSame(1, $this->oto->callsTo('createShipment'));

            return;
        }
        $this->assertSame(FulfillmentStatus::ReconcilePending, $shipment->refresh()->status, 'not proved, so a person decides');

        if ($endpoint === 'createShipment' && $wasDone) {
            $this->oto->settle('sim-refresh-one', $shipment->reference);
            app(ReconciliationService::class)->reconcile($shipment->id);
            $this->assertSame(FulfillmentStatus::Submitted, $shipment->refresh()->status);
            $this->assertSame(1, $this->oto->shipmentsOf('sim-refresh-one', $shipment->reference));

            return;
        }
        $this->assertTrue(app(ShipmentTracker::class)->confirmNotCreated($shipment->id, 'looked in the panel of OTO'));
        $this->assertSame(FulfillmentStatus::Submitted, $this->release($shipment)->status);
        $this->oto->settle('sim-refresh-one', $shipment->reference);
        $this->assertSame(1, $this->oto->shipmentsOf('sim-refresh-one', $shipment->reference));
    }

    public function test_a_person_who_is_wrong_about_a_lost_shipment_does_not_make_a_second_one(): void
    {
        $shipment = $this->parcelOf($this->orderOf([1 => [1, 40.0]]), $this->accountThatSends());
        $this->oto->loseAnswerOf('createShipment');
        $shipment = $this->release($shipment);
        app(ShipmentTracker::class)->confirmNotCreated($shipment->id, 'did not see it');

        $this->assertSame(FulfillmentStatus::Submitted, $this->release($shipment)->status, 'OTO answered that the shipment exists');
        $this->oto->settle('sim-refresh-one', $shipment->reference);
        $this->assertSame(1, $this->oto->shipmentsOf('sim-refresh-one', $shipment->reference));
        $this->assertSame(1000.0 - 16, $this->oto->credit('sim-refresh-one'));
    }

    public function test_an_order_booked_in_one_step_is_never_booked_in_two(): void
    {
        $shipment = $this->release($this->parcelOf($this->orderOf([1 => [1, 40.0]]), $this->accountThatSends(settings: ['booking_way' => OtoParcel::WITH_THE_ORDER])));

        $this->assertSame(FulfillmentStatus::Submitted, $shipment->status);
        $this->assertTrue($this->oto->lastTo('createOrder')['createShipment']);
        $this->assertSame(0, $this->oto->callsTo('createShipment'));
        $this->oto->settle('sim-refresh-one', $shipment->reference);
        $this->poll();
        $this->assertSame(1, $this->oto->shipmentsOf('sim-refresh-one', $shipment->reference));
    }

    public function test_the_same_number_of_another_shop_at_the_same_account_is_not_taken_for_ours(): void
    {
        $account = $this->accountThatSends();
        $other = $this->release($this->parcelOf($this->orderOf([1 => [1, 40.0]]), $account));
        OtoParcel::query()->delete();
        DB::table('oto_parcel_units')->delete();
        DB::table('provider_fulfillments')->delete();
        $mine = $this->release($this->parcelOf($this->orderOf([2 => [3, 99.0]], orderId: 101), $account));
        DB::table('oto_parcels')->where('provider_fulfillment_id', $mine->id)->update(['order_number' => $other->reference, 'order_state' => 'none', 'shipment_state' => 'none', 'oto_id' => null]);
        DB::table('provider_fulfillments')->where('id', $mine->id)->update(['status' => 'pending', 'provider_reference' => null]);

        $mine = $this->release($mine);

        $this->assertSame([FulfillmentStatus::Failed, 'oto_number_is_taken'], [$mine->status, $mine->last_error_code]);
    }

    public function test_cash_of_an_order_in_three_parcels_adds_up_to_what_is_owed(): void
    {
        $account = $this->accountThatSends();
        $order = $this->orderOf([1 => [3, 100.0]], overrides: ['payment_method' => 'cash_on_delivery', 'payment_status' => 'unpaid', 'order_amount' => 110.0]);
        $parcels = array_map(fn (int $ignored): ProviderFulfillment => $this->parcelOf($order, $account, [1 => 1])->refresh(), [1, 2, 3]);

        $this->assertSame([36.66, 36.66, 36.68], array_map(static fn (ProviderFulfillment $parcel): float => (float) $parcel->cod_amount, $parcels));
        $this->assertSame([33.33, 33.33, 33.34], array_map(static fn (ProviderFulfillment $parcel): float => (float) $parcel->items_total, $parcels));
        foreach ($parcels as $parcel) {
            $this->assertSame(FulfillmentStatus::Submitted, $this->release($parcel)->status);
        }
        $this->assertSame(110.0, round((float) ProviderFulfillment::sum('cod_amount'), 2));
        $this->expectException(OtoRefusal::class);
        $this->parcelOf($order, $account);
    }

    public function test_a_cancelled_parcel_gives_its_cash_and_units_to_the_next_one(): void
    {
        $account = $this->accountThatSends();
        $order = $this->orderOf([1 => [2, 100.0]], overrides: ['payment_method' => 'cash_on_delivery', 'payment_status' => 'unpaid']);
        $first = $this->release($this->parcelOf($order, $account));
        $this->oto->settle('sim-refresh-one', $first->reference);
        $this->assertSame('requested', app(FulfillmentCancellation::class)->cancel($first->id));
        $this->poll();
        $this->assertSame(FulfillmentStatus::Cancelled, $first->refresh()->status);
        $this->assertSame('canceled', $this->oto->order('sim-refresh-one', $first->reference)['status']);

        $second = $this->parcelOf($order, $account)->refresh();
        $this->assertSame([100.0, 2], [(float) $second->cod_amount, $second->generation]);
    }

    public function test_units_stay_held_until_the_order_at_oto_is_closed_too(): void
    {
        $account = $this->accountThatSends();
        $order = $this->orderOf([1 => [1, 40.0]]);
        $first = $this->release($this->parcelOf($order, $account));
        $this->oto->settle('sim-refresh-one', $first->reference);
        $this->oto->dropBefore('cancelOrder');
        app(FulfillmentCancellation::class)->cancel($first->id);
        DB::table('provider_fulfillments')->where('id', $first->id)->update(['status' => 'cancelled']);

        $this->assertSame(OtoParcel::MADE, $this->factsOf($first)->order_state);
        $this->expectException(OtoRefusal::class);
        $this->parcelOf($order, $account);
    }

    public function test_a_parcel_the_courier_has_is_not_cancelled(): void
    {
        $shipment = $this->release($this->parcelOf($this->orderOf([1 => [1, 40.0]]), $this->accountThatSends()));
        $this->oto->settle('sim-refresh-one', $shipment->reference);
        $this->oto->move('sim-refresh-one', $shipment->reference, 'pickedUp');

        $this->assertSame('refused', app(FulfillmentCancellation::class)->cancel($shipment->id));
        $this->assertSame(0, $this->oto->callsTo('cancelOrder'));
    }

    public function test_a_later_payment_carries_no_cash(): void
    {
        $order = $this->orderOf([1 => [1, 40.0]], overrides: ['payment_method' => 'tabby', 'payment_status' => 'paid']);

        $this->assertSame(0.0, (float) $this->parcelOf($order, $this->accountThatSends())->refresh()->cod_amount);
    }

    public function test_one_delivered_parcel_is_not_a_delivered_order(): void
    {
        $account = $this->accountThatSends();
        $order = $this->orderOf([1 => [2, 80.0]]);
        $shipment = $this->release($this->parcelOf($order, $account, [1 => 1]));
        $this->oto->settle('sim-refresh-one', $shipment->reference);
        $this->oto->move('sim-refresh-one', $shipment->reference, 'delivered');
        $this->poll();

        $summary = app(FulfillmentAggregator::class)->summarize(100);
        $this->assertSame([FulfillmentAggregator::PARTIALLY_DELIVERED, false], [$summary->status, $summary->allRequiredFinished]);
    }

    public function test_a_dearer_price_after_it_lapsed_waits_for_the_shop_and_changes_nothing_for_the_customer(): void
    {
        $account = $this->accountThatSends();
        $shipment = $this->parcelOf($this->orderOf([1 => [1, 40.0]]), $account);
        $this->travel(2)->hours();
        $offers = $this->oto::offers();
        $offers[1]['price'] = 18;
        $this->oto->change('sim-refresh-one', ['options' => $offers]);

        $held = $this->release($shipment);
        $this->assertSame([FulfillmentStatus::Failed, 'oto_price_changed'], [$held->status, $held->last_error_code]);
        $this->assertSame([0, 18.0], [$this->oto->callsTo('createOrder'), $this->factsOf($shipment)->price_to_review]);

        app(OtoParcels::class)->acceptPrice($this->factsOf($shipment));
        app(ShipmentTracker::class)->release($shipment->id, 'admin');
        $this->assertSame(FulfillmentStatus::Submitted, $this->release($shipment)->status);
        $this->assertSame([18.0, 40.0], [$this->factsOf($shipment)->carrier_price, (float) $shipment->refresh()->total_amount]);
    }

    public function test_printing_makes_no_second_parcel_and_leaves_no_address_behind(): void
    {
        $shipment = $this->release($this->parcelOf($this->orderOf([1 => [1, 40.0]]), $this->accountThatSends()));
        $adapter = app(OtoAdapter::class)->forAccount($shipment->accountOf(OtoAccounts::identity()));
        $this->assertNull($adapter->labelUrl($shipment), 'no label before the carrier took it');
        $this->oto->settle('sim-refresh-one', $shipment->reference);
        $this->poll();

        $labels = array_map(static fn (int $ignored): ?string => $adapter->labelUrl($shipment), [1, 2, 3]);
        $this->assertCount(1, array_unique($labels));
        $this->assertStringContainsString('/print/awb?enc=', $labels[0]);
        $this->assertSame(1, $this->oto->shipmentsOf('sim-refresh-one', $shipment->reference));
        $this->assertStringNotContainsString('awb?enc', json_encode(DB::table('provider_fulfillments')->get()) . json_encode(DB::table('oto_parcels')->get()));
    }

    public function test_an_order_somebody_else_brings_is_not_sent(): void
    {
        $account = $this->accountThatSends();
        Schema::hasColumn('orders', 'delivery_man_id') || Schema::table('orders', static fn (Blueprint $table) => $table->unsignedBigInteger('delivery_man_id')->nullable());
        $order = $this->orderOf([1 => [1, 40.0]], overrides: ['delivery_man_id' => 5]);

        $this->expectException(OtoRefusal::class);
        $this->parcelOf($order, $account);
    }

    public function test_what_a_supplier_sends_is_not_in_our_parcel(): void
    {
        $account = $this->accountThatSends();
        $this->makeProduct(9);
        $order = $this->orderOf([1 => [1, 40.0]]);
        $this->addLine(100, 9, 1, 25.0, ProviderCode::TorodPoint);

        $shipment = $this->parcelOf($order, $account);

        $this->assertSame([1], DB::table('oto_parcel_units')->where('provider_fulfillment_id', $shipment->id)->pluck('product_id')->all());
    }

    public function test_a_shipment_of_torod_is_still_counted_by_its_own_lines(): void
    {
        $this->enableProvider(ProviderCode::TorodPoint);
        $shipment = $this->routeSingleProviderOrder(ProviderCode::TorodPoint);
        $account = app(ShipmentAccounts::class)->toSend($shipment, $shipment->providerIdentity());

        $this->assertSame(200.0, app(FulfillmentMoney::class)->ofShipment(Order::find(100), $shipment->providerIdentity(), $shipment, $account)->itemsTotal);
    }
}
