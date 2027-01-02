<?php

namespace Tests\Feature\Fulfillment\Aramex;

use App\Enums\Fulfillment\CarrierOperation;
use App\Enums\Fulfillment\CarrierRole;
use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\HoldReason;
use App\Enums\Fulfillment\StateOfAnAsk;
use App\Models\CarrierParcel;
use App\Models\DirectParcel;
use App\Models\DirectPickup;
use App\Models\OtoGoodsKind;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Depots\MoneyOfACarrier;
use App\Services\Fulfillment\Depots\NotDone;
use App\Services\Fulfillment\OwnGoods\TransportClearance;
use App\Services\Fulfillment\Providers\Aramex\AramexAccount;
use App\Services\Fulfillment\Providers\Aramex\AramexPickups;
use App\Services\Fulfillment\Providers\Aramex\AramexPlaces;
use App\Services\Fulfillment\Providers\Aramex\AramexSweep;
use App\Services\Fulfillment\Providers\Direct\DirectRefusal;
use App\Services\Fulfillment\Statements\StatementsOfACarrier;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Steps, visits of the courier, goods that come back, cities, and two accounts side by side. */
class WhatFollowsAShipmentOfAramexTest extends AramexTestCase
{
    public function test_a_late_and_a_repeated_step_take_nothing_back(): void
    {
        $this->accountThatSends();
        $parcel = $this->parcelOf($this->orderOf([1 => [1, 400.0]]));
        $this->release($parcel);
        $at = static fn (int $minutes): string => now()->addMinutes($minutes)->format('Y-m-d\TH:i:s');
        $this->travel(3)->hours();

        $this->aramex->step('20001', '44000000001', 'SIM-DONE', $at(-60));
        $this->poll();
        $this->poll();
        $this->assertSame([FulfillmentStatus::Delivered, 'SIM-DONE'], [$this->shipmentOf($parcel)->status, $parcel->refresh()->status_word]);

        $this->aramex->step('20001', '44000000001', 'SIM-GOES', $at(-120));
        $this->poll();
        $this->assertSame([FulfillmentStatus::Delivered, 'SIM-DONE'], [$this->shipmentOf($parcel)->status, $parcel->refresh()->status_word]);
    }

    public function test_a_step_whose_meaning_was_not_given_is_shown_as_it_is_and_moves_nothing(): void
    {
        $this->accountThatSends();
        $parcel = $this->parcelOf($this->orderOf([1 => [1, 400.0]]));
        $this->release($parcel);
        $this->travel(1)->hours();
        $this->aramex->step('20001', '44000000001', 'SIM-NEW', now()->subMinutes(5)->format('Y-m-d\TH:i:s'), 'Held at the branch');
        $this->poll();

        $this->assertSame(FulfillmentStatus::Submitted, $this->shipmentOf($parcel)->status);
        $this->assertSame(['SIM-NEW', 'Held at the branch'], [$parcel->refresh()->status_word, $parcel->status_text]);
    }

    public function test_calling_off_the_courier_leaves_the_shipment_as_it_was(): void
    {
        $account = $this->accountThatSends();
        $parcel = $this->parcelOf($this->orderOf([1 => [1, 400.0]]));
        $this->release($parcel);
        $pickup = $this->visit($account, collect([$parcel]));

        $this->assertSame([DirectParcel::MADE, 'sim-guid-SIMP1'], [$pickup->state, $pickup->carrier_guid]);
        $this->assertSame('44000000001', $this->aramex->lastTo('CreatePickup')['Pickup']['ExistingShipments']['ExistingShipment']['Number']);

        app(AramexPickups::class)->callOff($pickup, $account, 'Not today');
        $this->assertSame([DirectParcel::MADE, FulfillmentStatus::Submitted, null], [$pickup->refresh()->cancel_state, $this->shipmentOf($parcel)->status, $parcel->refresh()->pickup_id]);
        $this->assertSame(1, $this->aramex->callsTo('CreateShipments'));
    }

    public function test_a_visit_whose_answer_was_lost_is_looked_for_by_our_reference_and_not_asked_again(): void
    {
        $account = $this->accountThatSends();
        $parcel = $this->parcelOf($this->orderOf([1 => [1, 400.0]]));
        $this->release($parcel);
        $this->aramex->loseAnswerOf('CreatePickup');
        $pickup = $this->visit($account, collect([$parcel]));
        $this->assertSame(DirectParcel::ASKED, $pickup->state);

        $this->assertSame(DirectParcel::MADE, app(AramexPickups::class)->lookForIt($pickup, $account)->state);
        $this->assertSame(1, $this->aramex->callsTo('CreatePickup'));
        $this->expectException(DirectRefusal::class);
        $this->visit($account, collect([$parcel->refresh()]));
    }

    public function test_part_of_a_delivered_parcel_comes_back_once_and_without_cash(): void
    {
        $this->accountThatSends();
        $order = $this->orderOf([1 => [3, 600.0]]);
        $sent = $this->parcelOf($order);
        $this->release($sent);

        $this->assertThrows(fn () => $this->bringBack($sent, [1 => 1]), NotDone::class);
        ProviderFulfillment::whereKey($sent->provider_fulfillment_id)->update(['status' => FulfillmentStatus::Delivered->value]);

        $step = $this->bringBack($sent, [1 => 1], 'form-1');
        $back = $this->returnOf($step);
        $this->assertSame([StateOfAnAsk::Done, $back->waybill_number], [$step->state, $step->external_key]);
        $asked = $this->aramex->lastTo('CreateShipments')['Shipments']['Shipment'];
        $this->assertSame(['SIM-BACK', 'Mona Adel', 'Store', '1 x Product 1'], [
            $asked['Details']['ProductType'], $asked['Shipper']['Contact']['PersonName'], $asked['Consignee']['Contact']['PersonName'], $asked['Details']['DescriptionOfGoods'],
        ]);
        $this->assertArrayNotHasKey('CashOnDeliveryAmount', $asked['Details']);
        $this->assertSame([null, FulfillmentStatus::Delivered], [$back->provider_fulfillment_id, $this->shipmentOf($sent)->status]);

        $this->assertSame([$step->id, 2], [$this->bringBack($sent, [1 => 1], 'form-1')->id, $this->aramex->callsTo('CreateShipments')], 'the same form twice is one return');
        $this->assertThrows(fn () => $this->bringBack($sent, [1 => 3]), NotDone::class);
        $this->assertSame(2, $this->returnOf($this->bringBack($sent, [1 => 2]))->goods()->sum('quantity'));
        $this->assertSame($sent->provider_fulfillment_id, app(MoneyOfACarrier::class)->parcelOf('aramex', (string) $sent->account_id, null, $back->waybill_number)?->id, 'its fee is the fee of the parcel it came out of');
    }

    public function test_a_return_whose_answer_was_lost_is_looked_for_and_is_settled_by_what_aramex_says(): void
    {
        $this->accountThatSends();
        $sent = $this->parcelOf($this->orderOf([1 => [1, 400.0]]));
        $this->release($sent);
        ProviderFulfillment::whereKey($sent->provider_fulfillment_id)->update(['status' => FulfillmentStatus::Delivered->value]);
        $this->aramex->loseAnswerOf('CreateShipments');
        $step = $this->bringBack($sent);
        $this->assertSame([StateOfAnAsk::Unknown, DirectParcel::ASKED], [$step->state, $this->returnOf($step)->booking_state]);
        $this->assertThrows(fn () => $this->bringBack($sent), NotDone::class);

        $this->travel(1)->hours();
        app(AramexSweep::class)->run();
        $this->assertSame([StateOfAnAsk::Done, '44000000002', 2], [$step->refresh()->state, $step->external_key, $this->aramex->callsTo('CreateShipments')]);
    }

    public function test_the_sweep_asks_about_deliveries_and_returns_once_there_is_a_parcel(): void
    {
        $this->accountThatSends();
        $this->assertSame(0, app(AramexSweep::class)->run());
        $order = $this->orderOf([1 => [1, 400.0]]);
        $sent = $this->parcelOf($order);
        $this->release($sent);
        ProviderFulfillment::whereKey($sent->provider_fulfillment_id)->update(['status' => FulfillmentStatus::Delivered->value]);
        $back = $this->returnOf($this->bringBack($sent));
        $this->travel(1)->hours();
        $this->aramex->step('20001', $back->refresh()->waybill_number, 'SIM-GOES', now()->subMinutes(5)->format('Y-m-d\TH:i:s'));

        $this->assertSame(1, app(AramexSweep::class)->run());
        $this->assertSame('SIM-GOES', $back->refresh()->status_word);
        $this->assertSame(FulfillmentStatus::Delivered, $this->shipmentOf($sent)->status);
    }

    /** The contract of Aramex has no operation that reads what it collected, so a statement comes in a file and pays no order. */
    public function test_a_statement_comes_in_a_file_and_is_kept_beside_what_was_to_be_collected(): void
    {
        $account = $this->accountThatSends();
        $parcel = $this->parcelOf($this->orderOf([1 => [1, 400.0]]));
        $this->release($parcel);
        $calls = count($this->aramex->calls);
        $row = [$parcel->waybill_number, 'ST-9', '390', '20', 'EGP', '2027-01-01'];

        $statement = $this->statementOf($account->config, [$row]);
        $this->assertNull($this->cashOf($parcel)->taken, 'looking counts nothing');
        app(StatementsOfACarrier::class)->take($statement, by: 1);
        $this->assertSame(['-10.000000', true], [$this->cashOf($parcel)->difference()->toStorage(), $this->cashOf($parcel)->isOpen()]);
        $this->assertThrows(fn () => $this->statementOf($account->config, [$row]), NotDone::class);
        $this->assertSame('unpaid', $parcel->fulfillment->order->payment_status);
        $this->assertCount($calls, $this->aramex->calls);

        $shut = $this->accountOf(open: [CarrierOperation::Track]);
        $this->assertThrows(fn () => $this->statementOf($shut->config, [['1', 'ST-10', '5', '', 'EGP', '2027-01-01']]), NotDone::class);
    }

    /** What stops the goods of every company stops them here too, before Aramex hears of them. */
    public function test_goods_nobody_cleared_for_the_road_wait_and_go_once_they_are(): void
    {
        $account = $this->accountThatSends();
        $order = $this->orderOf([1 => [1, 400.0]]);
        $details = json_decode(DB::table('order_details')->where('order_id', $order->id)->value('product_details'), associative: true);
        DB::table('order_details')->where('order_id', $order->id)->update(['product_details' => json_encode(['category_ids' => [['id' => 7]]] + $details)]);
        OtoGoodsKind::create(['category_id' => 7, 'kind' => 'perfume']);
        $parcel = $this->parcelOf($order);

        $waiting = $this->release($parcel);
        $this->assertSame([FulfillmentStatus::Held, HoldReason::GOODS_NOT_CLEARED, 0], [$waiting->status, $waiting->hold_reason, $this->aramex->callsTo('CreateShipments')]);

        app(TransportClearance::class)->clear('aramex', (string) $account->config->accountId, 'perfume', proof: 'made up', road: 'EG:EG');
        $this->assertSame(FulfillmentStatus::Submitted, $this->release($parcel)->status);
        $this->assertSame((string) $account->config->accountId, CarrierParcel::sole()->account_key);
    }

    public function test_two_cities_of_one_name_are_told_apart_by_their_state(): void
    {
        $account = $this->accountThatSends();
        $places = app(AramexPlaces::class);
        $scope = AramexPlaces::scopeOf($account, 'EG');
        $rows = [];
        $after = null;
        do {
            $page = $places->page($scope, AramexPlaces::CITY, $after);
            $this->assertFalse($page['proves_the_end'], 'the contract does not say a list is whole');
            $rows = [...$rows, ...$page['rows']];
            $after = $page['next'];
        } while ($after !== null);

        $alike = collect($rows)->where('name', 'El Salam')->values();
        $this->assertSame(['C', 'GZ'], $alike->pluck('fields.StateOrProvinceCode')->all());
        $this->assertCount(2, $alike->pluck('id')->unique());
        $states = collect($places->page($scope, AramexPlaces::STATE)['rows'])->pluck('id');
        $this->assertSame([], $alike->pluck('parent')->diff($states)->all());

        $parcel = $this->parcelOf($this->orderOf([1 => [1, 400.0]], placeId: 2));
        $this->assertSame(['El Salam', 'GZ'], [$parcel->city_word, $parcel->state_word]);
        $this->expectExceptionMessage(translate('direct_city_is_not_linked'));
        $this->parcelOf($this->orderOf([2 => [1, 400.0]], 101, placeId: 3));
    }

    public function test_a_place_aramex_does_not_come_to_is_refused_before_a_price_is_asked(): void
    {
        $this->accountThatSends(settings: ['service_mode' => 1], facts: ['serviced' => false]);

        try {
            $this->parcelOf($this->orderOf([1 => [1, 400.0]]));
            $this->fail('refused');
        } catch (DirectRefusal $refusal) {
            $this->assertSame(translate('direct_carrier_does_not_come_there'), $refusal->getMessage());
        }
        $this->assertSame(0, $this->aramex->callsTo('CalculateRate'));
    }

    /** Both accounts count from the same first number, so the number alone says nothing. */
    public function test_one_number_in_two_accounts_is_two_shipments(): void
    {
        $this->accountThatSends();
        $one = $this->parcelOf($this->orderOf([1 => [1, 400.0]]));
        $this->accountOf(open: [CarrierOperation::BookParcel, CarrierRole::CashAtTheDoor, CarrierOperation::Track], number: '20002');
        $other = $this->parcelOf($this->orderOf([2 => [1, 400.0]], 101));
        $this->release($one);
        $this->release($other);

        $this->assertSame([$one->waybill_number, $one->waybill_number], ['44000000001', $other->waybill_number]);
        $this->assertNotSame($one->account_id, $other->account_id);
        $this->travel(1)->hours();
        $this->aramex->step('20002', '44000000001', 'SIM-DONE', now()->subMinutes(5)->format('Y-m-d\TH:i:s'));
        $this->poll();
        $this->assertSame([FulfillmentStatus::Submitted, FulfillmentStatus::Delivered], [$this->shipmentOf($one)->status, $this->shipmentOf($other)->status]);
    }

    /** One account that only carries, one that only tells, one that only brings back: none does the work of another. */
    public function test_each_role_is_opened_by_itself(): void
    {
        $order = $this->orderOf([1 => [1, 400.0]], overrides: ['payment_status' => 'paid', 'payment_method' => 'card']);
        $this->accountOf(open: [CarrierOperation::BookParcel]);
        $parcel = $this->parcelOf($order);
        $this->release($parcel);
        $this->assertSame('44000000001', $parcel->waybill_number);
        $this->poll();
        $this->assertSame(0, $this->aramex->callsTo('TrackShipments'), 'delivery only');

        $kept = $this->aramex->shipments('20001');
        $this->accountOf(open: [CarrierOperation::Track], facts: ['shipments' => $kept]);
        $this->travel(1)->hours();
        $this->aramex->step('20001', '44000000001', 'SIM-DONE', now()->subMinutes(5)->format('Y-m-d\TH:i:s'));
        $this->poll();
        $this->assertSame(FulfillmentStatus::Delivered, $this->shipmentOf($parcel)->status);
        $this->assertThrows(fn () => $this->parcelOf($this->orderOf([2 => [1, 400.0]], 101)), DirectRefusal::class);

        $this->accountOf(open: [CarrierOperation::BookReturn], facts: ['next' => 44000000009]);
        $this->assertSame(StateOfAnAsk::Done, $this->bringBack($parcel)->state);
        $this->assertThrows(fn () => $this->parcelOf($this->orderOf([3 => [1, 400.0]], 102)), DirectRefusal::class);
    }

    private function visit(AramexAccount $account, Collection $parcels): DirectPickup
    {
        return app(AramexPickups::class)->ask($account, 'MAIN', $parcels, now()->addHours(2), now()->addHours(5), now()->addHours(6));
    }

    private function shipmentOf(DirectParcel $parcel): ProviderFulfillment
    {
        return ProviderFulfillment::findOrFail($parcel->provider_fulfillment_id);
    }
}
