<?php

namespace Tests\Feature\Fulfillment\Entrusted;

use App\Enums\Fulfillment\CarrierOperation;
use App\Enums\Fulfillment\FulfillmentStatus;
use App\Models\CarrierAccount;
use App\Models\EntrustedNotice;
use App\Models\ProviderFulfillment;
use App\Models\ProviderFulfillmentEvent;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedNotices;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedSweep;
use Illuminate\Testing\TestResponse;

/** A message says that something happened; what happened is asked of the company, and a parcel never goes a step back. */
class WhatACompanySaysLaterTest extends EntrustedTestCase
{
    private const KEY = 'sim-webhook-key';

    public function test_a_message_makes_the_shop_ask_and_its_own_word_is_not_believed(): void
    {
        $shipment = $this->booked();
        $this->bosta->move('sim-shipping-key', $shipment->tracking_number, ['code' => 30, 'value' => 'In transit between Hubs']);

        $this->notice($shipment, ['trackingNumber' => $shipment->tracking_number, 'state' => 45, 'timeStamp' => now()->getTimestampMs()])->assertOk()->assertJson(['status' => 'kept']);
        $this->worked();

        $this->assertSame(FulfillmentStatus::InTransit, $shipment->refresh()->status, 'the message said delivered, and the company says it is on the way');
        $this->assertSame('30 In transit between Hubs [SEND]', $shipment->provider_status);
    }

    public function test_the_same_message_again_is_kept_once_and_asks_once(): void
    {
        $shipment = $this->booked();
        $this->bosta->move('sim-shipping-key', $shipment->tracking_number, ['code' => 30, 'value' => 'In transit']);
        $body = ['trackingNumber' => $shipment->tracking_number, 'state' => 30, 'timeStamp' => 1798761600000];
        $this->notice($shipment, $body)->assertJson(['status' => 'kept']);
        $this->worked();
        $asked = $this->bosta->callsTo('viewDelivery');

        $this->notice($shipment, $body)->assertOk()->assertJson(['status' => 'repeated']);
        $this->worked();

        $this->assertSame([1, $asked], [EntrustedNotice::count(), $this->bosta->callsTo('viewDelivery')]);
        $this->assertSame(1, ProviderFulfillmentEvent::where('provider_fulfillment_id', $shipment->id)->where('provider_status', 'like', '30 %')->count());
    }

    public function test_a_late_answer_takes_no_step_back_and_its_word_stays_readable(): void
    {
        $shipment = $this->booked();
        $this->bosta->move('sim-shipping-key', $shipment->tracking_number, ['code' => 45, 'value' => 'Delivered']);
        $this->poll();
        $this->assertSame(FulfillmentStatus::Delivered, $shipment->refresh()->status);

        $this->bosta->move('sim-shipping-key', $shipment->tracking_number, ['code' => 30, 'value' => 'In transit']);
        $this->notice($shipment, ['trackingNumber' => $shipment->tracking_number, 'state' => 30, 'timeStamp' => 1798761600000])->assertOk();
        $this->worked();

        $this->assertSame(FulfillmentStatus::Delivered, $shipment->refresh()->status);
    }

    public function test_a_message_without_the_right_header_or_number_or_account_keeps_nothing(): void
    {
        $shipment = $this->booked();
        $body = ['trackingNumber' => $shipment->tracking_number, 'state' => 45];

        $this->notice($shipment, $body, 'wrong')->assertUnauthorized();
        $this->notice($shipment, $body, '')->assertUnauthorized();
        $this->notice($shipment, ['trackingNumber' => '999', 'state' => 45])->assertOk()->assertJson(['status' => 'unknown']);
        $this->notice($shipment, ['state' => 45])->assertUnprocessable();
        $this->postJson(route('fulfillment.webhooks.entrusted', ['account' => str_repeat('a', 26)]), $body)->assertNotFound();

        $this->assertSame(0, EntrustedNotice::count());
    }

    public function test_an_account_that_does_not_listen_is_not_there(): void
    {
        $shipment = $this->booked(open: [CarrierOperation::BookParcel, CarrierOperation::ReadPlaces, CarrierOperation::Track]);

        $this->notice($shipment, ['trackingNumber' => $shipment->tracking_number, 'state' => 45])->assertNotFound();
    }

    public function test_a_message_to_one_account_says_nothing_of_a_parcel_of_another(): void
    {
        $shipment = $this->booked();
        $other = $this->bostaShipping('sim-other', settings: [], secrets: ['webhook_key' => self::KEY]);

        $this->notice($shipment, ['trackingNumber' => $shipment->tracking_number, 'state' => 45], about: $other->id)->assertJson(['status' => 'unknown']);
    }

    public function test_a_warehouse_that_sends_no_header_only_makes_the_shop_ask(): void
    {
        $shipment = $this->release($this->parcelOf($this->orderOf([1 => [1, 100.0]]), $this->prepared($this->bostaWarehouse(secrets: ['webhook_key' => self::KEY]))));
        $id = $this->factsOf($shipment)->remote_id;
        $this->bosta->changeOrder('sim-warehouse-key', $id, ['displayStatus' => 'Successful']);

        $this->notice($shipment, ['id' => $id, 'status' => 'CANCELLED'], '')->assertOk();
        $this->worked();

        $this->assertSame([FulfillmentStatus::Delivered, 'Successful'], [$shipment->refresh()->status, $shipment->provider_status]);
    }

    public function test_where_no_message_comes_the_state_is_asked_for_and_many_are_asked_at_once(): void
    {
        $account = $this->prepared($this->flextock());
        $parcels = array_map(fn (int $at): ProviderFulfillment => $this->release($this->parcelOf($this->orderOf([1 => [1, 100.0]], orderId: 100 + $at), $account)), [0, 1, 2]);
        foreach (['Delivered', 'Partially Delivered', 'Canceled'] as $at => $word) {
            $this->flextock->move('sim-user', $this->factsOf($parcels[$at])->our_number, $word, tracking: 'T' . $at);
        }
        ProviderFulfillment::query()->update(['last_synced_at' => null]);

        app(EntrustedSweep::class)->run();

        $this->assertSame([FulfillmentStatus::Delivered, FulfillmentStatus::PartiallyDelivered, FulfillmentStatus::Cancelled], array_map(static fn (ProviderFulfillment $one): FulfillmentStatus => $one->refresh()->status, $parcels));
        $this->assertSame(1, $this->flextock->callsTo('orderStatus'));
        $this->assertSame('T0', $parcels[0]->tracking_number);
    }

    public function test_a_word_nobody_knows_moves_nothing(): void
    {
        $shipment = $this->booked();
        $this->bosta->move('sim-shipping-key', $shipment->tracking_number, ['code' => 102, 'value' => 'Investigation']);
        $this->poll();

        $this->assertSame(FulfillmentStatus::Submitted, $shipment->refresh()->status);
    }

    private function booked(?array $open = null): ProviderFulfillment
    {
        return $this->release($this->parcelOf($this->orderOf([1 => [1, 100.0]]), $this->prepared($this->bostaShipping(open: $open, secrets: ['webhook_key' => self::KEY]))));
    }

    /** @param array<string, mixed> $body */
    private function notice(ProviderFulfillment $shipment, array $body, string $header = self::KEY, ?int $about = null): TestResponse
    {
        $address = CarrierAccount::findOrFail($about ?? $this->factsOf($shipment)->carrier_account_id)->public_key;

        return $this->postJson(route('fulfillment.webhooks.entrusted', ['account' => $address]), $body, $header === '' ? [] : ['Authorization' => $header]);
    }

    private function worked(): void
    {
        EntrustedNotice::whereNull('handled_at')->pluck('id')->each(static fn (int $id) => app(EntrustedNotices::class)->work($id));
    }
}
