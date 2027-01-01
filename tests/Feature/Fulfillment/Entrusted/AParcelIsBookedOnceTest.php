<?php

namespace Tests\Feature\Fulfillment\Entrusted;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Models\CarrierParcelUnit;
use App\Models\EntrustedParcel;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Decision\Accounts\CarrierAccountBook;
use App\Services\Fulfillment\ProviderRegistry;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedLabels;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedParcels;
use App\Services\Fulfillment\ReconciliationService;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Fulfillment\BostaSimulator;

class AParcelIsBookedOnceTest extends EntrustedTestCase
{
    /** @return array<string, array{string, string, string}> which account, what makes a parcel there, what it holds them in */
    public static function services(): array
    {
        return ['Bosta courier' => ['bostaShipping', 'createDelivery', 'deliveries'], 'Bosta warehouse' => ['bostaWarehouse', 'createOrder', 'orders'], 'Flextock' => ['flextock', 'createOrder', 'orders']];
    }

    #[DataProvider('services')]
    public function test_a_parcel_goes_once_however_often_it_is_released(string $opens, string $operation): void
    {
        $shipment = $this->parcelOf($this->orderOf([1 => [2, 200.0]]), $this->prepared($this->{$opens}()));

        $this->assertSame(0, $this->simulatorOf($opens)->callsTo($operation), 'making a parcel here sends nothing');
        $this->assertSame(FulfillmentStatus::Submitted, $this->release($shipment)->status);
        $this->release($shipment);

        $this->assertSame(1, $this->simulatorOf($opens)->callsTo($operation));
        $this->assertSame($this->factsOf($shipment)->our_number, $shipment->provider_reference);
        $this->assertSame(EntrustedParcel::MADE, $this->factsOf($shipment)->state);
    }

    #[DataProvider('services')]
    public function test_a_parcel_whose_answer_was_lost_is_found_by_our_number_and_not_booked_again(string $opens, string $operation): void
    {
        $company = $this->simulatorOf($opens);
        $shipment = $this->parcelOf($this->orderOf([1 => [2, 200.0]]), $this->prepared($this->{$opens}()));
        $company->loseAnswerOf($operation);

        $this->assertTrue($this->release($shipment)->status->isSendOutcomeUnknown());
        $this->release($shipment);
        $this->assertSame(1, $company->callsTo($operation), 'nobody asks twice for what may be there');

        $this->reconcile($shipment);

        $this->assertSame(FulfillmentStatus::Submitted, $shipment->refresh()->status);
        $this->assertSame(1, $company->callsTo($operation));
    }

    #[DataProvider('services')]
    public function test_a_request_lost_on_its_way_waits_for_a_person_and_then_goes_once(string $opens, string $operation, string $what): void
    {
        $company = $this->simulatorOf($opens);
        $shipment = $this->parcelOf($this->orderOf([1 => [2, 200.0]]), $this->prepared($this->{$opens}()));
        $company->dropBefore($operation);

        $this->release($shipment);
        $this->reconcile($shipment);

        $this->assertNotSame(FulfillmentStatus::Submitted, $shipment->refresh()->status, '"not there" so soon proves nothing');
        $this->assertSame(1, $company->callsTo($operation));
        $this->assertSame(EntrustedParcel::ASKED, $this->factsOf($shipment)->state);

        $shipment->forceFill(['status' => FulfillmentStatus::Pending])->save();
        $this->assertSame(FulfillmentStatus::Submitted, $this->release($shipment)->status);
        $this->assertCount(1, $opens === 'flextock' ? $this->flextock->held('sim-user', $what)
            : $this->bosta->held($opens === 'bostaShipping' ? BostaSimulator::SHIPPING : BostaSimulator::FULFILMENT, $opens === 'bostaShipping' ? 'sim-shipping-key' : 'sim-warehouse-key', $what));
    }

    public function test_an_order_sent_again_after_a_person_said_so_is_found_first_where_it_came_late(): void
    {
        $shipment = $this->parcelOf($this->orderOf([1 => [1, 100.0]]), $this->prepared($this->bostaShipping()));
        $this->bosta->loseAnswerOf('createDelivery');
        $this->release($shipment);

        $shipment->forceFill(['status' => FulfillmentStatus::Pending])->save();
        $this->release($shipment);

        $this->assertSame(1, $this->bosta->callsTo('createDelivery'));
        $this->assertSame(FulfillmentStatus::Submitted, $shipment->refresh()->status);
        $this->assertNotNull($shipment->tracking_number);
    }

    public function test_a_number_bosta_says_it_holds_already_is_looked_up_and_not_called_a_refusal(): void
    {
        $shipment = $this->parcelOf($this->orderOf([1 => [1, 100.0]]), $this->prepared($this->bostaShipping()));
        $this->bosta->answerOnce('createDelivery', ['success' => false, 'message' => 'uniqueBusinessReference must be unique'], 400);

        $this->assertTrue($this->release($shipment)->status->isSendOutcomeUnknown());
        $this->assertSame(1, $this->bosta->callsTo('searchDeliveries'));
    }

    public function test_the_same_order_number_in_two_shops_and_two_accounts_stays_apart(): void
    {
        $order = $this->orderOf([1 => [2, 200.0]]);
        $one = $this->prepared($this->bostaShipping('sim-one'));
        $two = $this->prepared($this->bostaShipping('sim-two'));
        $first = $this->release($this->parcelOf($order, $one, [1 => 1]));
        $second = $this->release($this->parcelOf($order, $two, [1 => 1]));

        $this->assertCount(1, $this->bosta->held(BostaSimulator::SHIPPING, 'sim-one', 'deliveries'));
        $this->assertCount(1, $this->bosta->held(BostaSimulator::SHIPPING, 'sim-two', 'deliveries'));
        $this->assertSame([$one->id, $two->id], [$this->factsOf($first)->carrier_account_id, $this->factsOf($second)->carrier_account_id]);

        // Another shop with an order of the same number on the same contract: its address, and so its mark, is another.
        $number = $this->factsOf($first)->our_number;
        $this->travelToAnotherShop();
        $there = $this->parcelOf($this->orderOf([1 => [1, 100.0]]), $this->prepared($this->bostaShipping('sim-one-again')));
        $this->assertSame($first->reference, $there->reference, 'both shops call it the same');
        $this->assertNotSame($number, $this->factsOf($there)->our_number, 'and the company hears two numbers');
    }

    public function test_goods_that_lie_in_an_order_to_a_warehouse_are_not_given_to_a_courier_too(): void
    {
        $order = $this->orderOf([1 => [2, 200.0], 2 => [1, 50.0]]);
        $warehouse = $this->prepared($this->flextock(stock: ['SKU1' => 10, 'SKU2' => 10]));
        $courier = $this->prepared($this->bostaShipping());
        $this->release($this->parcelOf($order, $warehouse, [1 => 2]));

        $this->assertRefused('these_units_are_in_another_parcel_or_not_the_shops', fn () => $this->parcelOf($order, $courier, [1 => 1]));
        $this->release($this->parcelOf($order, $courier, [2 => 1]));
        $this->assertRefused('nothing_of_this_order_is_left_to_send', fn () => $this->parcelOf($order, $courier));
        $this->assertSame(3, (int) CarrierParcelUnit::sum('quantity'));
        $this->assertSame(1, $this->bosta->callsTo('createDelivery'));
    }

    public function test_the_waybill_of_an_order_to_bostas_warehouse_is_tied_and_followed_and_no_delivery_is_booked(): void
    {
        $shipment = $this->release($this->parcelOf($this->orderOf([1 => [2, 200.0]]), $this->prepared($this->bostaWarehouse())));
        $this->assertNull($shipment->tracking_number);

        $this->bosta->changeOrder('sim-warehouse-key', $this->factsOf($shipment)->remote_id, [
            'displayStatus' => 'Shipped', 'shipment' => ['trackingNumber' => '99887766', 'shippingPartnerName' => 'bosta', 'trackingUrl' => 'https://bosta.co/track/99887766'],
        ]);
        $this->poll();

        $shipment->refresh();
        $this->assertSame(['99887766', FulfillmentStatus::InTransit, 'Shipped'], [$shipment->tracking_number, $shipment->status, $shipment->provider_status]);
        $this->assertSame('bosta', $this->factsOf($shipment)->carrier_name);
        $this->assertSame(0, $this->bosta->callsTo('createDelivery'));
    }

    public function test_a_parcel_booked_elsewhere_is_followed_and_never_booked(): void
    {
        $account = $this->bostaShipping();
        $order = $this->orderOf([1 => [1, 100.0]]);
        $this->assertRefused('entrusted_company_does_not_know_the_number', static fn () => app(EntrustedParcels::class)->follow($order, $account->id, $account->service, '555'));
        $this->assertSame(0, ProviderFulfillment::count());

        $other = $this->release($this->parcelOf($this->orderOf([1 => [1, 100.0]], orderId: 101), $this->prepared($account)));
        $number = $other->tracking_number;
        $this->assertRefused('entrusted_number_is_followed_already', static fn () => app(EntrustedParcels::class)->follow($order, $account->id, $account->service, $number));
        $this->bosta->answerOnce('viewDelivery', ['success' => true, 'data' => ['trackingNumber' => '777', 'state' => ['code' => 10, 'value' => 'Pickup requested']]]);
        $followed = app(EntrustedParcels::class)->follow($order, $account->id, $account->service, '777');
        $this->release($followed);

        $this->assertSame([FulfillmentStatus::Submitted, '777'], [$followed->status, $followed->tracking_number]);
        $this->assertSame(1, $this->bosta->callsTo('createDelivery'), 'only the other one was booked');
    }

    public function test_a_label_is_printed_twice_and_bought_never(): void
    {
        $shipment = $this->release($this->parcelOf($this->orderOf([1 => [1, 100.0]]), $this->prepared($this->bostaShipping())));

        $this->assertStringStartsWith('%PDF', app(EntrustedLabels::class)->of($shipment->id));
        $this->assertSame(app(EntrustedLabels::class)->of($shipment->id), app(EntrustedLabels::class)->of($shipment->id));
        $this->assertSame([1, 3], [$this->bosta->callsTo('createDelivery'), $this->bosta->callsTo('labels')]);
        $this->assertDatabaseMissing('provider_api_logs', ['operation' => 'bosta_labels', 'response_summary' => base64_encode('%PDF-1.4 label of ' . $shipment->tracking_number)]);
    }

    public function test_flextocks_own_code_is_believed_only_after_flextock_knows_it(): void
    {
        $account = $this->prepared($this->flextock());
        $shipment = $this->release($this->parcelOf($this->orderOf([1 => [1, 100.0]]), $account));
        $this->assertRefused('flextock_code_is_needed', static fn () => app(EntrustedLabels::class)->of($shipment->id));
        $this->assertRefused('entrusted_company_does_not_answer', static fn () => app(EntrustedParcels::class)->learnCode($shipment->id, 'FTT-OT-WRONG'));

        app(EntrustedParcels::class)->learnCode($shipment->id, $this->flextock->codeOf('sim-user', $this->factsOf($shipment)->our_number));

        $this->assertStringStartsWith('%PDF', app(EntrustedLabels::class)->of($shipment->id));
        $this->cancel($shipment);
        $this->assertSame('canceled', $this->flextock->held('sim-user', 'orders')[$this->factsOf($shipment)->our_number]['status']);
    }

    public function test_cancelling_is_asked_for_and_refused_where_the_parcel_has_left(): void
    {
        $account = $this->prepared($this->bostaShipping());
        $waiting = $this->release($this->parcelOf($this->orderOf([1 => [1, 100.0]]), $account));
        $gone = $this->release($this->parcelOf($this->orderOf([1 => [1, 100.0]], orderId: 101), $account));
        $this->bosta->move('sim-shipping-key', $gone->tracking_number, ['code' => 30, 'value' => 'In transit between Hubs']);

        $this->cancel($waiting);
        $this->cancel($gone);
        $this->poll();

        $this->assertSame([FulfillmentStatus::Cancelled, FulfillmentStatus::InTransit], [$waiting->refresh()->status, $gone->refresh()->status]);
    }

    public function test_who_brings_the_parcel_is_what_the_contract_with_flextock_says(): void
    {
        $order = $this->orderOf([1 => [1, 100.0]]);
        $account = $this->prepared($this->flextock());
        $this->assertRefused('flextock_delivers_itself', fn () => $this->parcelOf($order, $account, own_courier_code: 'ARKZ', own_waybill: '123'));

        $this->setting($account, ['delivery_by' => 'shop']);
        $this->assertRefused('flextock_needs_the_waybill_of_the_shop', fn () => $this->parcelOf($order, $account));
        $this->setting($account, ['delivery_by' => null]);
        $this->assertRefused('flextock_contract_does_not_say_who_delivers', fn () => $this->parcelOf($order, $account));

        $this->setting($account, ['delivery_by' => 'shop']);
        $this->release($this->parcelOf($order, $account, own_courier_code: 'ARKZ', own_waybill: '1234567'));
        $sent = $this->flextock->lastTo('createOrder')['body'];
        $this->assertTrue($sent['requires_self_delivery']);
        $this->assertSame(['courier_name_code' => 'ARKZ', 'tracking_number' => '1234567'], $sent['shipment_data']);
    }

    public function test_an_order_of_another_country_is_not_taken(): void
    {
        $account = $this->prepared($this->bostaShipping());

        $this->assertRefused('entrusted_account_is_of_another_country', fn () => $this->parcelOf($this->orderOf([1 => [1, 100.0]], overrides: ['storefront_country' => 'SA']), $account));
        $this->assertRefused('entrusted_account_is_of_another_country', fn () => $this->parcelOf($this->orderOf([1 => [1, 100.0]], orderId: 101, overrides: ['storefront_country' => null]), $account));
        $this->assertSame(0, ProviderFulfillment::count());
    }

    public function test_an_expired_token_is_renewed_and_the_order_goes_once(): void
    {
        $account = $this->prepared($this->flextock());
        foreach ([false, true] as $at => $renewingToo) {
            $this->flextock->expireTokens($renewingToo);
            $shipment = $this->parcelOf($this->orderOf([1 => [1, 100.0]], orderId: 100 + $at), $account);
            $this->assertSame(FulfillmentStatus::Submitted, $this->release($shipment)->status);
        }
        $this->assertCount(2, $this->flextock->held('sim-user', 'orders'));
        $this->assertSame(2, $this->flextock->callsTo('signIn'));
    }

    private function simulatorOf(string $opens): object
    {
        return $opens === 'flextock' ? $this->flextock : $this->bosta;
    }

    private function reconcile(ProviderFulfillment $shipment): void
    {
        app(ReconciliationService::class)->reconcile($shipment->id);
    }

    private function cancel(ProviderFulfillment $shipment): object
    {
        $account = $this->configOf($this->accountOf($shipment));

        return app(ProviderRegistry::class)->adapter($account->provider, $account->account())->cancel($shipment);
    }

    /** @param array<string, mixed> $settings */
    private function setting(OpenedAccount $account, array $settings): void
    {
        CarrierAccountBook::of($account->provider)->save($account->id, settings: $settings);
    }

    private function travelToAnotherShop(): void
    {
        config(['app.url' => 'https://another-shop.example']);
        foreach (['entrusted_parcels', 'entrusted_parcel_units', 'carrier_parcels', 'carrier_parcel_units', 'carrier_desks', 'provider_fulfillments', 'orders', 'order_details', 'carrier_accounts', 'entrusted_places'] as $table) {
            DB::table($table)->delete();
        }
    }
}
