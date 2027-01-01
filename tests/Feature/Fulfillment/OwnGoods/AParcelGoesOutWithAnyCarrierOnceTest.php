<?php

namespace Tests\Feature\Fulfillment\OwnGoods;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\HoldReason;
use App\Enums\Fulfillment\ProviderCode;
use App\Models\CarrierParcelUnit;
use App\Models\OtoGoodsKind;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\CustomerFulfillmentPresenter;
use App\Services\Fulfillment\FulfillmentAggregator;
use App\Services\Fulfillment\FulfillmentRecovery;
use App\Services\Fulfillment\OwnGoods\BasketSplit;
use App\Services\Fulfillment\OwnGoods\FrozenDecision;
use App\Services\Fulfillment\OwnGoods\TransportClearance;
use App\Services\Fulfillment\OwnGoods\UnitsOfAnOrder;
use App\Services\Fulfillment\ProviderConnectionManager;
use App\Services\Fulfillment\ReconciliationService;
use App\Services\Fulfillment\Data\StatusSnapshot;
use Illuminate\Support\Facades\DB;
use LogicException;

/** The goods of the shop go out with any company, each unit in one parcel and each parcel booked once. */
class AParcelGoesOutWithAnyCarrierOnceTest extends OwnGoodsTestCase
{
    public function test_an_account_nobody_switched_on_makes_no_parcel_and_writes_nothing(): void
    {
        $account = $this->carrierAccount(switches: []);
        $order = $this->orderOf([1 => [2, 80.0]]);

        $this->assertNotDone(fn () => $this->direct($order, $account));
        $this->assertSame([0, 0], [ProviderFulfillment::count(), CarrierParcelUnit::count()]);
    }

    public function test_a_parcel_is_booked_under_one_reference_and_keeps_what_was_decided(): void
    {
        $shipment = $this->release($this->direct($this->orderOf([1 => [2, 80.0]]), $this->carrierAccount()));
        $decided = $this->decisionOf($shipment);

        $this->assertSame([FulfillmentStatus::Submitted, 'TSWIFT-1'], [$shipment->status, $shipment->tracking_number]);
        $this->assertSame([$decided->booking_reference], array_column($this->swift->asked, 'reference'));
        $this->assertSame(['next_day', 'rule:1:v2', 21.5, 'SAR'], [$decided->service, $decided->rule_reference, (float) $decided->price, $decided->price_currency]);

        $this->release($shipment);
        $this->assertCount(1, $this->swift->asked, 'a second release of a booked parcel asks nobody');
        $this->assertNotDone(fn () => $this->parcels()->decideAgain($decided, new FrozenDecision(role: 'shipping_only', service: 'same_day')));
        foreach ([$decided, CarrierParcelUnit::firstOrFail()] as $record) {
            try {
                $record->forceFill(['updated_at' => now()->addDay()])->save();
                $this->fail('it changed');
            } catch (LogicException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_a_unit_that_goes_out_directly_does_not_also_go_out_through_oto(): void
    {
        $order = $this->orderOf([1 => [2, 80.0]]);
        $oto = $this->accountThatSends();
        $swift = $this->carrierAccount();

        $this->direct($order, $swift, [1 => 1]);
        $this->parcelOf($order, $oto);
        $this->assertSame([1, 1], [CarrierParcelUnit::sum('quantity') + 0, (int) DB::table('oto_parcel_units')->sum('quantity')]);

        $this->assertNotDone(fn () => $this->direct($order, $swift));
        $this->assertNotDone(fn () => $this->direct($order, $this->carrierAccount(self::HILL), [1 => 1]));
        $this->assertSame(2, ProviderFulfillment::count());
    }

    public function test_an_older_app_reads_a_direct_parcel_as_it_read_every_other_and_learns_no_company(): void
    {
        $order = $this->orderOf([1 => [2, 80.0]]);
        $swift = $this->carrierAccount();
        $this->release($this->direct($order, $swift, [1 => 1]));
        $this->release($this->parcelOf($order, $this->accountThatSends()));

        ['shipments' => [$direct, $oto]] = app(CustomerFulfillmentPresenter::class)->forOrder($order->id);

        $this->assertSame(array_keys($oto), array_keys($direct));
        $this->assertSame([['name', 'quantity'], $oto['status']], [array_keys($direct['items'][0]), $direct['status']]);
        $this->assertStringNotContainsStringIgnoringCase(self::SWIFT, (string) json_encode(array_diff_key($direct, ['tracking_number' => 0, 'tracking_url' => 0])));
    }

    public function test_an_answer_that_was_lost_waits_and_nobody_else_is_asked(): void
    {
        $order = $this->orderOf([1 => [1, 40.0]]);
        $this->swift->losesItsAnswer = true;
        $shipment = $this->release($this->direct($order, $this->carrierAccount()));

        $this->assertSame(FulfillmentStatus::ReconcilePending, $shipment->status);
        $this->assertSame('Waiting for the booking to be confirmed', translate($shipment->status->labelKey()));
        $this->release($shipment);
        app(FulfillmentRecovery::class)->dispatchDue();
        $this->assertNotDone(fn () => $this->direct($order, $this->carrierAccount(self::HILL)));
        $this->assertNotDone(fn () => $this->parcels()->decideAgain($this->decisionOf($shipment), new FrozenDecision(role: 'shipping_only')));
        $this->assertSame([1, 0], [count($this->swift->asked), count($this->hill->asked)]);

        $this->swift->losesItsAnswer = false;
        app(ReconciliationService::class)->reconcile($shipment->id);
        $this->assertSame([FulfillmentStatus::Submitted, 1], [$shipment->refresh()->status, count($this->swift->asked)]);
    }

    public function test_the_units_of_a_cancelled_parcel_are_free_again_and_the_next_one_has_its_own_reference(): void
    {
        $order = $this->orderOf([1 => [1, 40.0]]);
        $account = $this->carrierAccount();
        $first = $this->direct($order, $account);
        app(\App\Services\Fulfillment\ShipmentTracker::class)->cancelLocally($first->id, 'made_up');

        $second = $this->direct($order, $account);

        $this->assertNotSame($this->decisionOf($first)->booking_reference, $this->decisionOf($second)->booking_reference);
    }

    public function test_an_address_changed_after_the_decision_stops_the_booking_until_somebody_decides_again(): void
    {
        $order = $this->orderOf([1 => [1, 40.0]]);
        $shipment = $this->direct($order, $this->carrierAccount());
        DB::table('orders')->where('id', $order->id)->update(['shipping_address_data' => json_encode(['contact_person_name' => 'Sara Alharbi', 'phone' => '0551234567', 'address' => 'Another street', 'city' => 'Jeddah', 'country' => 'SA'])]);

        $this->assertSame([FulfillmentStatus::Held, HoldReason::DECISION_IS_OF_ANOTHER_ADDRESS], [$this->release($shipment)->status, $shipment->hold_reason]);
        $this->parcels()->decideAgain($this->decisionOf($shipment), new FrozenDecision(role: 'shipping_only', service: 'two_days'));
        $this->assertSame(FulfillmentStatus::Submitted, $this->release($shipment)->status);
    }

    public function test_goods_nobody_cleared_for_the_road_wait_and_go_once_they_are(): void
    {
        OtoGoodsKind::create(['category_id' => 7, 'kind' => 'perfume']);
        $clearance = app(TransportClearance::class);
        $clearance->clear(self::HILL, '', 'perfume', proof: 'another company says nothing of this one');
        $clearance->clear(self::SWIFT, '', 'perfume', proof: 'made up', service: 'same_day');
        $clearance->clear(self::SWIFT, '', 'perfume', proof: 'made up', road: 'SA:KW');
        $shipment = $this->release($this->direct($this->orderOf([1 => [1, 40.0]]), $this->carrierAccount()));

        $this->assertSame([FulfillmentStatus::Held, HoldReason::GOODS_NOT_CLEARED, 0], [$shipment->status, $shipment->hold_reason, count($this->swift->asked)]);

        $clearance->clear(self::SWIFT, '', 'perfume', proof: 'ran out', validUntil: now()->subDay());
        $this->assertSame(FulfillmentStatus::Held, $this->release($shipment)->status);
        $clearance->clear(self::SWIFT, '', 'perfume', proof: 'made up', service: 'next_day');
        $this->assertSame(FulfillmentStatus::Submitted, $this->release($shipment)->status);
    }

    public function test_stopping_new_bookings_leaves_following_the_old_ones(): void
    {
        $account = $this->carrierAccount();
        $old = $this->release($this->direct($this->orderOf([1 => [1, 40.0]]), $account));
        $this->swift->tells = static fn (): StatusSnapshot => new StatusSnapshot('in_transit', now());
        $stopped = $this->carrierAccount(settings: ['dispatch_enabled' => false], switches: []);

        $this->assertNotDone(fn () => $this->direct($this->orderOf([1 => [1, 40.0]], orderId: 101), $stopped));
        ProviderFulfillment::query()->update(['last_synced_at' => null]);
        app(FulfillmentRecovery::class)->pollCarrier($stopped->provider);
        $this->assertSame(FulfillmentStatus::InTransit, $old->refresh()->status);
    }

    public function test_one_delivered_parcel_of_two_is_not_a_delivered_order_and_each_has_its_goods(): void
    {
        $order = $this->orderOf([1 => [2, 80.0]]);
        $account = $this->carrierAccount();
        $first = $this->release($this->direct($order, $account, [1 => 1]));
        $first->forceFill(['status' => FulfillmentStatus::Delivered, 'delivered_at' => now()])->save();
        $this->assertSame(FulfillmentAggregator::PARTIALLY_DELIVERED, app(FulfillmentAggregator::class)->summarize($order->id)->status);

        $this->direct($order, $account);
        $told = app(CustomerFulfillmentPresenter::class)->forOrder($order->id);
        $this->assertSame([['name' => 'Product 1', 'quantity' => 1]], $told['shipments'][0]['items']);
        $this->assertSame(['shipment_number', 'status', 'status_label', 'tracking_number', 'tracking_url', 'shipped_at', 'delivered_at', 'items'], array_keys($told['shipments'][1]), 'an older app finds the answer it knows');
        $this->assertStringNotContainsStringIgnoringCase(self::SWIFT, json_encode(array_diff_key($told['shipments'][1], ['tracking_number' => 0])));
    }

    public function test_the_basket_is_divided_by_owner_place_and_who_brings_it(): void
    {
        $order = $this->orderOf([1 => [3, 90.0], 2 => [1, 40.0]]);
        $this->makeProduct(3, ProviderCode::M5azn);
        $supplied = $this->addLine($order->id, 3, 1, 50, ProviderCode::M5azn);
        $lineOf = DB::table('order_details')->where('order_id', $order->id)->pluck('id', 'product_id');

        $parts = app(BasketSplit::class)->of($order, places: [$lineOf[1] => ['RUH' => 2, 'JED' => 5]], executor: static fn (string $source, string $place): string => $place === 'JED' ? self::HILL : self::SWIFT);

        $this->assertSame([
            ['source' => 'shop', 'place' => 'RUH', 'units' => [$lineOf[1] => 2], 'executor' => self::SWIFT],
            ['source' => 'shop', 'place' => 'JED', 'units' => [$lineOf[1] => 1], 'executor' => self::HILL],
            ['source' => 'shop', 'place' => '', 'units' => [$lineOf[2] => 1], 'executor' => self::SWIFT],
            ['source' => 'supplier:m5azn', 'place' => '', 'units' => [$supplied => 1], 'executor' => 'm5azn'],
        ], $parts->all());
        $this->assertFalse(app(UnitsOfAnOrder::class)->linesOf($order)->has($supplied), 'the goods of a supplier are offered to no parcel of the shop');
        $this->assertNotDone(fn () => $this->direct($order, $this->carrierAccount(), [3 => 1]));
    }

    public function test_two_accounts_of_two_countries_book_each_under_its_own(): void
    {
        $saudi = $this->carrierAccount(country: 'SA');
        $omani = $this->carrierAccount(country: 'OM');
        $connections = app(ProviderConnectionManager::class);

        $this->release($this->direct($this->orderOf([1 => [1, 40.0]]), $saudi));
        $this->release($this->direct($this->orderOf([1 => [1, 40.0]], orderId: 101), $omani));

        $this->assertSame([$connections->config($saudi->provider, 'SA')->accountId, $connections->config($saudi->provider, 'OM')->accountId], array_column($this->swift->asked, 'account'));
    }
}
