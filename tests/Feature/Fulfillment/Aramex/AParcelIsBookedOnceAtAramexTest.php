<?php

namespace Tests\Feature\Fulfillment\Aramex;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Models\DirectParcel;
use App\Services\Fulfillment\ProviderOrderDispatcher;
use App\Services\Fulfillment\Providers\Aramex\AramexAccount;
use App\Services\Fulfillment\Providers\Aramex\AramexAdapter;
use App\Services\Fulfillment\Providers\Aramex\AramexBooking;
use App\Services\Fulfillment\Providers\Direct\DirectRefusal;
use App\Services\Fulfillment\ReconciliationService;
use App\Services\Fulfillment\ShipmentTracker;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/** One parcel, one shipment at Aramex: after a lost answer, after two presses at once, after printing again. */
class AParcelIsBookedOnceAtAramexTest extends AramexTestCase
{
    public function test_the_number_is_reserved_first_and_the_shipment_is_made_under_it(): void
    {
        $this->accountThatSends();
        $parcel = $this->parcelOf($this->orderOf([1 => [2, 400.0]]), lengthCm: 30.0, widthCm: 20.0, heightCm: 10.0);
        $this->assertSame([1.0, 1.2, 85.5, 10.5, 'EGP'], [$parcel->weight_kg, $parcel->volumetric_kg, $parcel->price, $parcel->price_tax, $parcel->price_currency]);

        $shipment = $this->release($parcel);

        $this->assertSame([FulfillmentStatus::Submitted, '44000000001', '44000000001'], [$shipment->status, $shipment->provider_reference, $parcel->waybill_number]);
        $asked = $this->aramex->lastTo('CreateShipments')['Shipments']['Shipment'];
        $this->assertSame(['44000000001', $parcel->reference, 'Cairo', 'C', 'SIM-DOM', 'SIM-DAY'], [
            $asked['Number'], $asked['Reference1'], $asked['Consignee']['PartyAddress']['City'], $asked['Consignee']['PartyAddress']['StateOrProvinceCode'], $asked['Details']['ProductGroup'], $asked['Details']['ProductType'],
        ]);
        $this->assertSame(['CurrencyCode' => 'EGP', 'Value' => '400'], $asked['Details']['CashOnDeliveryAmount']);
        $this->assertSame(2.5, $parcel->charged_kg, 'what it is charged by is what Aramex said');
    }

    /** The elements of a contract that says `sequence` stand in its order, or the real one turns the request away. */
    public function test_the_request_keeps_the_order_of_the_contract(): void
    {
        $this->accountThatSends();
        $this->release($this->parcelOf($this->orderOf([1 => [1, 400.0]])));

        $asked = $this->aramex->lastTo('CreateShipments');
        $this->assertSame(['ClientInfo', 'Transaction', 'Shipments'], array_keys($asked));
        $this->assertSame(['UserName', 'Password', 'AccountNumber', 'AccountPin', 'AccountEntity', 'AccountCountryCode'], array_keys($asked['ClientInfo']));
        $this->assertSame(['Reference1', 'Reference2', 'Shipper', 'Consignee', 'ShippingDateTime', 'DueDate', 'Details', 'Number'], array_keys($asked['Shipments']['Shipment']));
        $this->assertSame(
            ['Dimensions', 'ActualWeight', 'ChargeableWeight', 'DescriptionOfGoods', 'GoodsOriginCountry', 'NumberOfPieces', 'ProductGroup', 'ProductType', 'PaymentType', 'PaymentOptions', 'CashOnDeliveryAmount', 'Services'],
            array_keys($asked['Shipments']['Shipment']['Details']),
        );
    }

    /** @return array<string, array{0: bool}> */
    public static function lostAnswers(): array
    {
        return ['the shipment was made' => [true], 'the request never arrived' => [false]];
    }

    #[DataProvider('lostAnswers')]
    public function test_a_lost_answer_is_looked_for_by_its_number_and_never_sent_again_by_itself(bool $wasDone): void
    {
        $this->accountThatSends();
        $parcel = $this->parcelOf($this->orderOf([1 => [1, 400.0]]));
        $wasDone ? $this->aramex->loseAnswerOf('CreateShipments') : $this->aramex->dropBefore('CreateShipments');
        $this->assertSame(FulfillmentStatus::ReconcilePending, $this->release($parcel)->status);

        $this->release($parcel);
        foreach (range(1, 3) as $ignored) {
            app(ReconciliationService::class)->reconcile($parcel->provider_fulfillment_id);
        }
        $this->assertSame(1, $this->aramex->callsTo('CreateShipments'));
        $shipment = $parcel->fulfillment()->first();
        if ($wasDone) {
            $this->assertSame([FulfillmentStatus::Submitted, '44000000001'], [$shipment->status, $shipment->provider_reference], 'its label was there, so it stands');

            return;
        }

        $this->assertSame(FulfillmentStatus::ReconcilePending, $shipment->status, 'not proved, so a person decides');
        $this->assertTrue(app(ShipmentTracker::class)->confirmNotCreated($shipment->id, 'looked at Aramex'));
        $this->assertSame(FulfillmentStatus::Submitted, $this->release($parcel)->status);
        $this->assertSame(['44000000001'], array_map(strval(...), array_keys($this->aramex->shipments('20001'))), 'under the same number');
        $this->assertSame(1, $this->aramex->callsTo('ReserveShipmentNumberRange'));
    }

    public function test_a_person_who_is_wrong_about_a_lost_shipment_does_not_make_a_second_one(): void
    {
        $this->accountThatSends();
        $parcel = $this->parcelOf($this->orderOf([1 => [1, 400.0]]));
        $this->aramex->loseAnswerOf('CreateShipments');
        $this->release($parcel);
        app(ShipmentTracker::class)->confirmNotCreated($parcel->provider_fulfillment_id, 'looked and did not see it');

        $this->assertSame(FulfillmentStatus::Submitted, $this->release($parcel)->status);
        $this->assertCount(1, $this->aramex->shipments('20001'));
        $this->assertSame(1, $this->aramex->callsTo('CreateShipments'));
    }

    public function test_where_the_number_comes_with_the_answer_a_lost_one_always_waits_for_a_person(): void
    {
        $account = $this->accountThatSends(settings: ['number_way' => AramexAccount::NUMBER_WITH_THE_ANSWER]);
        $parcel = $this->parcelOf($this->orderOf([1 => [1, 400.0]]));
        $this->aramex->loseAnswerOf('CreateShipments');
        $this->release($parcel);
        app(ReconciliationService::class)->reconcile($parcel->provider_fulfillment_id);

        $this->assertSame(FulfillmentStatus::ReconcilePending, $parcel->fulfillment()->first()->status);
        $this->assertSame([0, 1], [$this->aramex->callsTo('ReserveShipmentNumberRange'), $this->aramex->callsTo('CreateShipments')]);
        $this->assertSame('aramex_has_no_search', app(AramexBooking::class)->lookForIt($parcel, $account)->errorCode);
    }

    public function test_a_lost_reservation_makes_no_shipment_and_another_number_is_taken(): void
    {
        $this->accountThatSends();
        $parcel = $this->parcelOf($this->orderOf([1 => [1, 400.0]]));
        $this->aramex->loseAnswerOf('ReserveShipmentNumberRange');
        $shipment = $this->release($parcel);
        $this->assertNull($parcel->waybill_number);
        $this->assertSame([], $this->aramex->shipments('20001'));

        DB::table('provider_fulfillments')->where('id', $shipment->id)->update(['next_attempt_at' => null]);
        $this->release($parcel);
        $this->assertSame(['44000000002'], array_map(strval(...), array_keys($this->aramex->shipments('20001'))));
    }

    /** Two presses at the same moment: the second stands where the first has asked already and has no answer yet. */
    public function test_two_at_once_send_it_once(): void
    {
        $account = $this->accountThatSends();
        $parcel = $this->parcelOf($this->orderOf([1 => [1, 400.0]]));
        $first = DirectParcel::findOrFail($parcel->id);
        $second = DirectParcel::findOrFail($parcel->id);

        $this->assertTrue(app(AramexBooking::class)->send($first, $account)->isAccepted());
        $this->assertFalse(app(AramexBooking::class)->send($second, $account)->isAccepted());
        app(ProviderOrderDispatcher::class)->dispatch(fulfillmentId: $parcel->provider_fulfillment_id, manual: true);
        app(ProviderOrderDispatcher::class)->dispatch(fulfillmentId: $parcel->provider_fulfillment_id, manual: true);

        $this->assertSame(1, $this->aramex->callsTo('CreateShipments'));
        $this->assertCount(1, $this->aramex->shipments('20001'));
    }

    /** Two shops on one account of Aramex: a number that carries the parcel of the other shop is never taken for ours. */
    public function test_a_number_that_belongs_to_another_shop_is_not_taken_for_ours(): void
    {
        $account = $this->accountThatSends(settings: ['reference_prefix' => 'SHOP1-']);
        $parcel = $this->parcelOf($this->orderOf([1 => [1, 400.0]]));
        $this->assertStringStartsWith('SHOP1-', $parcel->reference);
        $this->aramex->dropBefore('CreateShipments');
        $this->release($parcel);
        $this->aramex->takenByAnother('20001', $parcel->waybill_number, 'SHOP2-' . substr($parcel->reference, 6));
        $this->aramex->step('20001', $parcel->waybill_number, 'SIM-GOES', now()->format('Y-m-d\TH:i:s'));

        $this->assertSame('aramex_number_is_taken', app(AramexBooking::class)->lookForIt($parcel, $account)->errorCode);
        $this->assertSame(DirectParcel::ASKED, $parcel->refresh()->booking_state);
    }

    public function test_the_same_units_are_not_put_in_a_second_parcel(): void
    {
        $this->accountThatSends();
        $order = $this->orderOf([1 => [1, 400.0]]);
        $this->parcelOf($order);

        $this->expectException(DirectRefusal::class);
        $this->parcelOf($order);
    }

    public function test_printing_again_buys_nothing_and_shows_the_same_waybill(): void
    {
        $this->accountThatSends();
        $parcel = $this->parcelOf($this->orderOf([1 => [1, 400.0]]));
        $shipment = $this->release($parcel);
        $adapter = app(AramexAdapter::class)->forAccount(AramexAccount::ofCountry('EG')->config->account());

        $first = $adapter->labelUrl($shipment);
        $this->assertSame('https://ws.aramex.net/simulated/44000000001.pdf', $first);
        $this->assertSame($first, $adapter->labelUrl($shipment));
        $this->assertSame([1, 2], [$this->aramex->callsTo('CreateShipments'), $this->aramex->callsTo('PrintLabel')]);
    }

    public function test_a_refusal_is_told_and_may_be_sent_again_under_the_same_number(): void
    {
        $this->accountThatSends();
        $parcel = $this->parcelOf($this->orderOf([1 => [1, 400.0]]));
        $this->aramex->refuseOnce('CreateShipments');

        $shipment = $this->release($parcel);
        $this->assertSame([FulfillmentStatus::Failed, 'SIM-REFUSED'], [$shipment->status, $shipment->last_error_code]);
        $this->assertSame([DirectParcel::NONE, '44000000001'], [$parcel->booking_state, $parcel->waybill_number]);
    }

    public function test_a_price_that_rose_since_waits_for_somebody_of_the_shop(): void
    {
        $account = $this->accountThatSends();
        $parcel = $this->parcelOf($this->orderOf([1 => [1, 400.0]]));
        $this->aramex->change('20001', ['price' => 120.0]);
        $this->travel(2)->hours();

        $this->assertSame('aramex_price_changed', app(AramexBooking::class)->send($parcel, $account)->errorCode);
        $this->assertSame(0, $this->aramex->callsTo('CreateShipments'));
        $this->assertSame(120.0, $parcel->refresh()->price_to_review);

        $this->assertTrue(app(AramexBooking::class)->acceptPrice($parcel));
        $this->assertTrue(app(AramexBooking::class)->send($parcel->refresh(), $account)->isAccepted());
    }

    public function test_a_price_that_is_missing_is_never_taken_for_nothing(): void
    {
        $this->accountThatSends(facts: ['price' => 0]);

        $this->expectExceptionMessage(translate('direct_carrier_gives_no_price'));
        $this->parcelOf($this->orderOf([1 => [1, 400.0]]));
    }

    public function test_neither_the_log_nor_the_trial_run_holds_a_secret_or_a_customer(): void
    {
        $this->accountThatSends();
        $parcel = $this->parcelOf($this->orderOf([1 => [1, 400.0]]));
        $preview = json_encode(app(AramexAdapter::class)->forAccount(AramexAccount::ofCountry('EG')->config->account())->submit($parcel->fulfillment()->first(), dryRun: true));
        $this->release($parcel);
        app(AramexAdapter::class)->forAccount(AramexAccount::ofCountry('EG')->config->account())->labelUrl($parcel->fulfillment()->first());

        $kept = $preview . json_encode(DB::table('provider_api_logs')->get());
        $this->assertGreaterThan(3, DB::table('provider_api_logs')->count());
        foreach (['sim-password', 'sim-pin', 'sim-user@', 'Mona Adel', '1012345678', 'Tahrir', 'simulated\/44000000001.pdf'] as $private) {
            $this->assertStringNotContainsString($private, $kept);
        }
    }

    public function test_cancelling_a_shipment_is_said_to_be_impossible_and_asks_nothing(): void
    {
        $this->accountThatSends();
        $parcel = $this->parcelOf($this->orderOf([1 => [1, 400.0]]));
        $shipment = $this->release($parcel);
        $before = count($this->aramex->calls);

        $this->assertSame(translate('aramex_cancels_no_shipment_by_request'), app(AramexAdapter::class)->cancel($shipment)->message);
        $this->assertCount($before, $this->aramex->calls);
    }
}
