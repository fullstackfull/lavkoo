<?php

namespace Tests\Feature\Fulfillment\Oto;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Models\OtoAccount;
use App\Models\OtoNotification;
use App\Models\OtoParcel;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Providers\Oto\OtoAccounts;
use App\Services\Fulfillment\Providers\Oto\OtoBooking;
use App\Services\Fulfillment\Providers\Oto\OtoNotifications;
use App\Services\Fulfillment\Providers\Oto\OtoOffer;
use App\Services\Fulfillment\Providers\Oto\OtoSweep;
use App\Services\Fulfillment\Providers\Oto\OtoSwitch;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;

class WhatOtoTellsIsBelievedOnlyAsFarAsItIsSignedTest extends OtoTestCase
{
    private const SECRET = 'sim-webhook-secret';
    private const AUTHORIZATION = 'sim-webhook-authorization';

    private OtoAccount $account;

    private ProviderFulfillment $shipment;

    protected function setUp(): void
    {
        parent::setUp();
        $this->account = $this->listening($this->accountThatSends());
        $this->shipment = $this->release($this->parcelOf($this->orderOf([1 => [1, 40.0]]), $this->account));
    }

    public function test_a_signed_message_moves_the_parcel_once_however_often_it_comes(): void
    {
        $number = $this->oto->settle('sim-refresh-one', $this->shipment->reference);
        $body = $this->message('shipmentCreated');

        $this->tell($body)->assertOk()->assertJson(['status' => 'kept']);
        foreach (range(1, 9) as $ignored) {
            $this->tell($body)->assertOk()->assertJson(['status' => 'repeated']);
        }
        $this->assertSame(1, OtoNotification::count());
        $this->assertSame(FulfillmentStatus::Submitted, $this->shipment->refresh()->status, 'answered before it is worked on');

        $this->work();
        $this->assertSame([FulfillmentStatus::Processing, $number], [$this->shipment->refresh()->status, $this->shipment->tracking_number]);
        $this->assertSame(1, DB::table('provider_fulfillment_events')->where('source', 'webhook')->count());
    }

    public function test_what_is_forged_stale_or_from_tomorrow_changes_nothing(): void
    {
        $this->tell(['status' => 'delivered'] + $this->message('pickedUp'))->assertUnauthorized();
        $this->tell($this->message('delivered'), authorization: 'guessed')->assertUnauthorized();
        $this->tell(['signature' => null] + $this->message('delivered'))->assertUnauthorized();
        $this->tell($this->message('delivered', now()->addHours(3)))->assertUnprocessable();
        $this->assertSame(0, OtoNotification::count());

        $this->tell($this->message('delivered', now()->subDays(3)))->assertOk();
        $this->work();
        $this->assertSame(FulfillmentStatus::Submitted, $this->shipment->refresh()->status, 'an old message is a reason to ask and not a fact');
    }

    public function test_fields_the_signature_does_not_cover_are_asked_for_and_not_copied(): void
    {
        $number = $this->oto->settle('sim-refresh-one', $this->shipment->reference);
        $this->tell(['trackingNumber' => 'FORGED', 'trackingUrl' => 'https://evil.example.test', 'driverPhone' => '966500000001'] + $this->message('shipmentCreated'))->assertOk();
        $this->work();

        $this->assertSame($number, $this->shipment->refresh()->tracking_number);
        $everything = json_encode([DB::table('oto_notifications')->get(), DB::table('oto_parcels')->get(), DB::table('provider_fulfillments')->get()]);
        foreach (['FORGED', 'evil.example', '966500000001'] as $word) {
            $this->assertStringNotContainsString($word, $everything);
        }
    }

    public function test_messages_in_the_wrong_order_end_where_the_last_one_says(): void
    {
        $this->oto->settle('sim-refresh-one', $this->shipment->reference);
        $start = now();
        $this->travel(4)->hours();
        foreach ([[3, 'delivered'], [1, 'pickedUp'], [2, 'outForDelivery']] as [$hour, $word]) {
            $this->tell($this->message($word, $start->copy()->addHours($hour)))->assertOk();
        }
        $this->oto->move('sim-refresh-one', $this->shipment->reference, 'delivered');
        $this->work();

        $this->assertSame(FulfillmentStatus::Delivered, $this->shipment->refresh()->status);
    }

    public function test_one_account_never_speaks_for_a_parcel_of_another(): void
    {
        $other = $this->listening($this->otoAccount(refreshToken: 'sim-refresh-two', open: OtoSwitch::cases()));

        $this->tell($this->message('delivered'), account: $other)->assertOk();
        $this->work();

        $this->assertSame('unknown_order', OtoNotification::firstOrFail()->outcome);
        $this->assertSame(FulfillmentStatus::Submitted, $this->shipment->refresh()->status);
    }

    public function test_a_shut_or_unknown_account_takes_no_message(): void
    {
        $this->accounts()->save(id: $this->account->id, settings: ['switches' => [OtoSwitch::Tracking->value => false]]);
        $this->tell($this->message('delivered'))->assertNotFound();
        $this->accounts()->save(id: $this->account->id, enabled: false, settings: ['switches' => [OtoSwitch::Tracking->value => true]]);
        $this->tell($this->message('delivered'))->assertNotFound();
        $this->postJson('/api/fulfillment-webhooks/oto/' . str_repeat('a', 32) . '/orderStatus', [])->assertNotFound();
        $this->assertSame(0, OtoNotification::count());
    }

    public function test_our_own_order_that_comes_back_is_not_a_sale(): void
    {
        $orders = DB::table('orders')->count();
        foreach ([$this->shipment->reference, 'OID-OF-ANOTHER-CHANNEL'] as $number) {
            $this->tell(['order' => ['incrementId' => $number, 'grandTotal' => 1], 'timestamp' => now()->getTimestampMs()], 'newOrders')->assertOk();
        }
        $this->work();

        $this->assertSame(['our_own_order', 'not_an_order_of_ours'], OtoNotification::orderBy('id')->pluck('outcome')->all());
        $this->assertSame($orders, DB::table('orders')->count());
    }

    public function test_a_refusal_of_the_carrier_is_checked_and_then_another_carrier_may_take_it(): void
    {
        $error = fn (int $later): array => ['orderId' => $this->shipment->reference, 'errorMessage' => 'refused', 'timestamp' => (string) now()->addSeconds($later)->getTimestampMs(), 'signature' => 'x'];
        $this->oto->carrierRefuses('sim-refresh-one', $this->shipment->reference);
        $this->tell($error(0), 'shipmentError')->assertOk();
        $this->work();
        $this->assertSame([FulfillmentStatus::NeedsAttention, OtoParcel::REFUSED], [$this->shipment->refresh()->status, $this->factsOf($this->shipment)->shipment_state]);

        $offer = new OtoOffer(optionId: 2828, name: 'SMSA Express', carrier: 'smsa', service: 'express', delivery: 'toCustomerDoorstep', contract: OtoOffer::OF_OTO, price: 21, currency: 'SAR');
        $config = $this->accounts()->account($this->account->id);
        $booking = app(OtoBooking::class);
        $this->assertTrue($booking->bookAgain($this->shipment, $this->factsOf($this->shipment), $config, $offer)->isAccepted());
        $this->assertFalse($booking->bookAgain($this->shipment, $this->factsOf($this->shipment), $config, $offer)->isAccepted(), 'pressed twice, booked once');
        $this->oto->settle('sim-refresh-one', $this->shipment->reference);

        $this->tell($error(60), 'shipmentError')->assertOk();
        $this->work();
        $this->assertSame(OtoParcel::MADE, $this->factsOf($this->shipment)->shipment_state, 'a shipment stands, whatever the message says');
        $this->assertSame(1, $this->oto->shipmentsOf('sim-refresh-one', $this->shipment->reference));
        $this->travel(1)->minutes();
        $this->poll();
        $this->assertSame(FulfillmentStatus::Processing, $this->shipment->refresh()->status);
    }

    public function test_what_never_arrived_is_found_by_the_sweep(): void
    {
        $this->oto->settle('sim-refresh-one', $this->shipment->reference);
        $this->oto->move('sim-refresh-one', $this->shipment->reference, 'outForDelivery');
        $this->assertSame(1, app(OtoSweep::class)->run());
        $this->assertSame(FulfillmentStatus::OutForDelivery, $this->shipment->refresh()->status);
    }

    public function test_an_order_left_open_at_oto_is_closed_by_the_sweep_and_its_units_are_free(): void
    {
        $this->oto->settle('sim-refresh-one', $this->shipment->reference);
        $this->oto->dropBefore('cancelOrder');
        app(\App\Services\Fulfillment\FulfillmentCancellation::class)->cancel($this->shipment->id);
        $this->assertSame(OtoParcel::MADE, $this->factsOf($this->shipment)->order_state);

        app(OtoSweep::class)->run();
        $this->assertSame(OtoParcel::CANCELLED, $this->factsOf($this->shipment)->order_state);
        $this->poll();
        $this->assertSame(FulfillmentStatus::Cancelled, $this->shipment->refresh()->status);
    }

    private function listening(OtoAccount $account): OtoAccount
    {
        return $this->accounts()->save(id: $account->id, secrets: [OtoAccounts::WEBHOOK_SECRET => self::SECRET, OtoAccounts::WEBHOOK_AUTHORIZATION => self::AUTHORIZATION]);
    }

    /** @return array<string, mixed> */
    private function message(string $status, mixed $at = null): array
    {
        return $this->oto->notification('sim-refresh-one', $this->shipment->reference, self::SECRET, $status, $at);
    }

    /** @param array<string, mixed> $body */
    private function tell(array $body, string $kind = 'orderStatus', string $authorization = self::AUTHORIZATION, ?OtoAccount $account = null): TestResponse
    {
        return $this->postJson('/api/fulfillment-webhooks/oto/' . ($account ?? $this->account)->public_key . '/' . $kind, $body, ['Authorization' => $authorization]);
    }

    private function work(): void
    {
        Queue::assertPushed(\App\Jobs\Fulfillment\WorkOnOtoNotification::class);
        OtoNotification::whereNull('handled_at')->orderBy('id')->pluck('id')->each(static fn (int $id) => app(OtoNotifications::class)->work($id));
    }
}
