<?php

namespace Tests\Feature\Fulfillment\Oto;

use App\Enums\Fulfillment\OwnerOfTheCount;
use App\Enums\Fulfillment\PatternOfAPlace;
use App\Enums\Fulfillment\StateOfAnAsk;
use App\Models\CarrierPlace;
use App\Models\CarrierStockDay;
use App\Models\CarrierStockReading;
use App\Models\CarrierStockWrite;
use App\Models\InventoryLocationBalance;
use App\Models\InventoryReservation;
use App\Services\Fulfillment\Depots\CountsToldToACarrier;
use App\Services\Fulfillment\Depots\DeskDidNotAnswer;
use App\Services\Fulfillment\Depots\GoodsSentToAPlace;
use App\Services\Fulfillment\Depots\PromisesAtAPlace;
use App\Services\Fulfillment\Depots\StockInPlaces;
use App\Services\Fulfillment\Depots\StockPlaces;
use App\Services\Storefront\StorefrontCatalog;
use Illuminate\Support\Facades\DB;
use Tests\Support\Fulfillment\SimulatedOto;

/** What stands at the company, what of it is promised, what came back, and who says so. */
class TheStockOfAPlaceIsCountedOnceTest extends CarrierDeskTestCase
{
    public function test_everything_is_off_until_it_is_switched_on(): void
    {
        $place = $this->place('RUH');
        $this->product(1);
        foreach ([
            fn () => $this->stock()->read($place),
            fn () => $this->stock()->compareWithTheWhole(self::OTO, ''),
            fn () => $this->counts()->tell($place, 1, '', 5, by: 1),
            fn () => $this->sent()->announce($place, 'in', 'form', [['product_id' => 1, 'variant_key' => '', 'units' => 1]], null, null, null, by: 1),
        ] as $ask) {
            $this->assertRefused($ask);
        }
        $this->assertSame([], $this->oto->calls);
        $this->assertSame(0, CarrierStockWrite::query()->count() + CarrierStockReading::query()->count() + InventoryLocationBalance::query()->count());
    }

    public function test_an_account_for_shipping_only_holds_no_stock_and_is_told_none(): void
    {
        $this->switchOn(['reads_stock', 'writes_stock', 'sends_goods_in', 'matches_goods']);
        $this->matchedProduct(1);
        foreach ([PatternOfAPlace::OwnWarehouse, PatternOfAPlace::SentFromABranch, PatternOfAPlace::PickUpInABranch] as $number => $pattern) {
            $place = $this->place('P' . $number, $pattern);
            $this->assertNull($place->inventory_location_id);
            $this->assertRefused(fn () => $this->stock()->read($place));
            $this->assertRefused(fn () => $this->counts()->tell($place, 1, '', 5, by: 1));
        }
        $this->assertSame(['productList'], array_unique(array_column($this->oto->calls, 'path')));
    }

    public function test_a_warehouse_of_the_companys_system_needs_the_companys_own_word(): void
    {
        $this->assertRefused(fn () => app(StockPlaces::class)->save(self::OTO, '', ['place_code' => 'W', 'name' => 'W', 'pattern' => 'warehouse_system'], by: 1));
    }

    public function test_a_contracted_warehouse_is_told_nothing_until_its_contract_is_proved(): void
    {
        $this->switchOn(['reads_stock', 'writes_stock', 'sends_goods_in', 'matches_goods']);
        $this->itHasAWarehouse();
        $this->matchedProduct(1);
        $this->assertRefused(fn () => $this->place('3PL', PatternOfAPlace::ContractedWarehouse));
        $contract = ['contract_with' => 'Store Co', 'contract_number' => 'C-1', 'contract_from' => now()->subYear()->format('Y-m-d'), 'contract_until' => now()->addDay()->format('Y-m-d')];
        $place = $this->place('3PL', PatternOfAPlace::ContractedWarehouse, with: $contract);
        $this->assertRefused(fn () => $this->counts()->tell($place, 1, '', 5, by: 1));

        app(StockPlaces::class)->proveContract($place, 'Signed copy, folder 12', by: 1);
        $this->assertSame(StateOfAnAsk::Done, $this->counts()->tell($place, 1, '', 5, by: 1)->state);

        // Another contract is another proof, and a contract that ran out holds no goods.
        $this->assertNull($this->place('3PL', PatternOfAPlace::ContractedWarehouse, with: ['contract_number' => 'C-2'] + $contract)->contract_proved_at);
        $this->travel(3)->days();
        $this->assertRefused(fn () => $this->counts()->tell($place->refresh(), 1, '', 6, by: 1));
    }

    public function test_an_account_without_the_right_is_known_as_one_and_writes_nothing_down(): void
    {
        $this->switchOn(['reads_stock', 'writes_stock', 'matches_goods']);
        $place = $this->place('RUH');
        $this->matchedProduct(1);
        $this->oto->withoutWarehouse[''] = true;
        try {
            $this->stock()->read($place);
            $this->fail('it answered');
        } catch (DeskDidNotAnswer $silence) {
            $this->assertTrue($silence->hasNoRight);
        }
        $this->assertFalse($this->switchOn([])->has_a_warehouse_system);
        $this->assertSame(0, InventoryLocationBalance::query()->count());
        $calls = count($this->oto->calls);
        $this->assertRefused(fn () => $this->counts()->tell($place, 1, '', 5, by: 1));
        $this->assertCount($calls, $this->oto->calls);
    }

    public function test_two_warehouses_of_one_product_are_each_their_own_and_the_total_is_only_compared(): void
    {
        $this->switchOn(['reads_stock'], with: ['owner' => OwnerOfTheCount::Carrier]);
        [$north, $south] = [$this->place('N'), $this->place('S')];
        $this->matchedProduct(1);
        $this->oto->stock[''] = ['N' => ['SKU1' => 7], 'S' => ['SKU1' => 4], '' => ['SKU1' => 2]];
        $this->stock()->read($north);
        $this->stock()->read($south);

        $this->assertSame(7, $this->stock()->of($north, 1)->onHand);
        $this->assertSame(4, $this->stock()->of($south, 1)->onHand);
        $compared = $this->stock()->compareWithTheWhole(self::OTO, '');
        $this->assertSame(['sku' => 'SKU1', 'in_places' => 11, 'everywhere' => 13, 'difference' => 2], $compared[0]);
        $this->assertSame([7, 4], InventoryLocationBalance::query()->orderBy('location_id')->pluck('available')->all());
        $this->assertSame(50, (int) DB::table('products')->where('id', 1)->value('current_stock'));
    }

    public function test_the_last_count_of_each_day_is_kept_for_the_storage_and_no_count_is_no_day(): void
    {
        (require database_path('migrations/2027_09_14_100400_share_out_what_a_shelf_costs.php'))->up();
        $this->switchOn(['reads_stock']);
        $place = $this->place('N');
        $this->matchedProduct(1);
        $this->travelTo(now()->startOfDay()->addHours(8));
        foreach ([[0, 7], [60, 5], [24 * 60, 4], [24 * 60, null]] as [$minutes, $units]) {
            $this->travel($minutes)->minutes();
            $this->oto->stock['']['N']['SKU1'] = $units;
            $this->stock()->read($place);
        }

        $this->assertSame([5, 4], CarrierStockDay::query()->orderBy('day')->pluck('units')->all());
    }

    public function test_the_shops_own_count_is_not_changed_by_what_the_company_says(): void
    {
        $this->switchOn(['reads_stock', 'writes_stock']);
        $place = $this->place('N');
        $this->matchedProduct(1);
        $this->counts()->tell($place, 1, '', 9, by: 1);
        $this->oto->stock['']['N']['SKU1'] = 6;
        $this->travel(1)->minutes();
        $this->stock()->read($place);

        $this->assertSame(9, $this->stock()->of($place, 1)->onHand);
        $this->assertSame(6, CarrierStockReading::query()->where('scope', CarrierStockReading::PLACE)->where('place_code', 'N')->value('on_hand'));
    }

    public function test_the_owner_of_a_count_is_said_for_the_account_the_place_and_the_product(): void
    {
        $this->switchOn([], with: ['owner' => OwnerOfTheCount::Carrier]);
        $place = $this->place('N');
        $this->product(1);
        $places = app(StockPlaces::class);
        $this->assertSame(OwnerOfTheCount::Carrier, $places->ownerOf($place, 1));
        $place = $this->place('N', with: ['owner' => 'shop']);
        $this->assertSame(OwnerOfTheCount::Shop, $places->ownerOf($place, 1));
        $places->sayOwner($place, 1, '', OwnerOfTheCount::Carrier, by: 1);
        $this->assertSame(OwnerOfTheCount::Carrier, $places->ownerOf($place, 1, 'Red'));
        $this->assertSame(OwnerOfTheCount::Shop, $places->ownerOf($place, 2));
        $this->switchOn(['writes_stock']);
        $this->assertRefused(fn () => $this->counts()->tell($place, 1, '', 5, by: 1));
    }

    public function test_a_promise_is_taken_off_once_until_a_later_count_has_seen_the_parcel_leave(): void
    {
        $this->switchOn(['reads_stock'], with: ['owner' => OwnerOfTheCount::Carrier]);
        $place = $this->place('N');
        $this->matchedProduct(1);
        $this->oto->stock['']['N']['SKU1'] = 10;
        $this->stock()->read($place);
        $parcel = $this->parcel('OT-1', [1 => 3]);

        foreach (range(1, 10) as $again) {
            $this->assertTrue(app(PromisesAtAPlace::class)->promiseParcel($place, $parcel));
        }
        $this->assertSame([10, 3, 7], $this->standing($place));
        $this->assertSame(1, InventoryReservation::query()->count());

        // It left. Until the company is asked again its figure still has the three in it, so they stay taken off; afterwards they are not in it any more.
        $this->travel(5)->minutes();
        $parcel->forceFill(['shipped_at' => now()])->save();
        $this->assertSame([10, 3, 7], $this->standing($place));
        $this->travel(5)->minutes();
        $this->oto->stock['']['N']['SKU1'] = 7;
        $this->stock()->read($place);
        $this->assertSame([7, 0, 7], $this->standing($place));
    }

    public function test_a_parcel_is_promised_whole_or_not_at_all_and_from_one_place(): void
    {
        $this->switchOn(['reads_stock'], with: ['owner' => OwnerOfTheCount::Carrier]);
        [$north, $south] = [$this->place('N'), $this->place('S')];
        $this->matchedProduct(1);
        $this->matchedProduct(2);
        $this->oto->stock[''] = ['N' => ['SKU1' => 5, 'SKU2' => 1], 'S' => ['SKU1' => 5, 'SKU2' => 5]];
        $this->stock()->read($north);
        $this->stock()->read($south);
        $parcel = $this->parcel('OT-1', [1 => 2, 2 => 2]);
        $promises = app(PromisesAtAPlace::class);

        $this->assertFalse($promises->promiseParcel($north, $parcel));
        $this->assertSame(0, InventoryReservation::query()->where('state', InventoryReservation::RESERVED)->count());
        $this->assertTrue($promises->promiseParcel($south, $parcel));
        $this->assertFalse($promises->promiseParcel($north, $parcel));
        $promises->takeBack($south, $parcel);
        $this->assertSame([5, 0, 5], $this->standing($south));
    }

    public function test_a_cancelled_parcel_frees_its_units_and_a_count_nobody_knows_promises_nothing(): void
    {
        $this->switchOn(['reads_stock'], with: ['owner' => OwnerOfTheCount::Carrier]);
        $place = $this->place('N');
        $this->matchedProduct(1);
        $parcel = $this->parcel('OT-1', [1 => 3]);
        $this->assertFalse(app(PromisesAtAPlace::class)->promiseParcel($place, $parcel));
        $this->assertNull($this->stock()->of($place, 1)->free);

        $this->oto->stock['']['N']['SKU1'] = 3;
        $this->stock()->read($place);
        $this->assertTrue(app(PromisesAtAPlace::class)->promiseParcel($place, $parcel));
        $parcel->forceFill(['status' => 'cancelled'])->save();
        $this->assertSame([3, 0, 3], $this->standing($place));

        // A count below zero is no count.
        $this->oto->stock['']['N']['SKU1'] = -2;
        $this->travel(1)->minutes();
        $this->stock()->read($place);
        $this->assertNull($this->stock()->of($place, 1)->free);
    }

    /** Looking at a page writes nothing: the parcel that left is counted so, and its promise is closed by the next act. */
    public function test_looking_at_the_stock_changes_nothing(): void
    {
        $this->switchOn(['writes_stock']);
        $place = $this->place('N');
        $this->matchedProduct(1);
        $this->counts()->tell($place, 1, '', 10, by: 1);
        $parcel = $this->parcel('OT-1', [1 => 3]);
        app(PromisesAtAPlace::class)->promiseParcel($place, $parcel);
        $parcel->forceFill(['status' => 'cancelled'])->save();
        $this->assertSame([10, 0, 10], $this->standing($place));
        $this->assertSame([InventoryReservation::RESERVED], InventoryReservation::query()->pluck('state')->all());
        app(PromisesAtAPlace::class)->promiseParcel($place, $this->parcel('OT-2', [1 => 10], orderId: 102));
        $this->assertSame([InventoryReservation::RELEASED, InventoryReservation::RESERVED], InventoryReservation::query()->orderBy('id')->pluck('state')->all());
    }

    public function test_the_same_change_told_ten_times_is_one_change(): void
    {
        $this->switchOn(['writes_stock']);
        $place = $this->place('N');
        $this->matchedProduct(1);
        foreach (range(1, 10) as $again) {
            $this->assertSame(StateOfAnAsk::Done, $this->counts()->tell($place, 1, '', 12, by: 1)->state);
        }
        $this->assertSame(1, $this->oto->calledTimes('updateStockQuantity'));
        $this->assertSame(12, $this->oto->stock['']['N']['SKU1']);
        $this->assertSame(1, CarrierStockWrite::query()->count());
    }

    public function test_a_change_without_an_answer_is_not_repeated_and_is_settled_by_what_stands_there(): void
    {
        $this->switchOn(['writes_stock', 'reads_stock']);
        $place = $this->place('N');
        $this->matchedProduct(1);
        $this->oto->stock['']['N']['SKU1'] = 4;
        $this->stock()->read($place);
        $this->travel(1)->minutes();

        $this->oto->once('updateStockQuantity', 'cut');
        $this->assertSame(StateOfAnAsk::Unknown, $this->counts()->tell($place, 1, '', 12, by: 1)->state);
        $this->assertRefused(fn () => $this->counts()->tell($place, 1, '', 12, by: 1));
        $this->assertRefused(fn () => $this->counts()->tell($place, 1, '', 13, by: 1));
        $this->assertSame(1, $this->oto->calledTimes('updateStockQuantity'));

        $this->travel(1)->minutes();
        $this->stock()->read($place);
        $this->assertSame(StateOfAnAsk::Done, CarrierStockWrite::query()->sole()->state);
        $this->counts()->tell($place, 1, '', 13, by: 1);
        $this->assertSame(13, $this->oto->stock['']['N']['SKU1']);
    }

    public function test_a_change_that_was_never_made_there_may_be_told_again_after_a_reading(): void
    {
        $this->switchOn(['writes_stock', 'reads_stock']);
        $place = $this->place('N');
        $this->matchedProduct(1);
        $this->oto->stock['']['N']['SKU1'] = 4;
        $this->stock()->read($place);
        $this->travel(1)->minutes();
        $this->oto->once('updateStockQuantity', static fn () => SimulatedOto::refuses('OTO1009', 'Something went wrong', 500));
        $this->assertSame(StateOfAnAsk::Unknown, $this->counts()->tell($place, 1, '', 12, by: 1)->state);
        $this->travel(1)->minutes();
        $this->stock()->read($place);
        $this->assertSame(StateOfAnAsk::Refused, CarrierStockWrite::query()->sole()->state);
        $this->assertSame(StateOfAnAsk::Done, $this->counts()->tell($place, 1, '', 12, by: 1)->state);
    }

    public function test_an_answer_asked_for_earlier_does_not_undo_a_later_one(): void
    {
        $this->switchOn(['reads_stock'], with: ['owner' => OwnerOfTheCount::Carrier]);
        $place = $this->place('N');
        $this->matchedProduct(1);
        $this->oto->stock['']['N']['SKU1'] = 8;
        $this->stock()->read($place);
        $this->travel(-10)->minutes();
        $this->oto->stock['']['N']['SKU1'] = 3;
        $this->stock()->read($place);
        $this->travelBack();
        $this->assertSame(8, $this->stock()->of($place, 1)->onHand);
    }

    public function test_an_account_of_another_country_is_not_touched(): void
    {
        $this->switchOn(['reads_stock'], with: ['owner' => OwnerOfTheCount::Carrier]);
        $this->switchOn(['reads_stock'], accountKey: 'KW', with: ['owner' => OwnerOfTheCount::Carrier]);
        [$ours, $theirs] = [$this->place('N'), $this->place('N', accountKey: 'KW')];
        $this->matchedProduct(1);
        $this->product(2, [StorefrontCatalog::COLUMN => 'KW']);
        $this->matchedProduct(2, accountKey: 'KW');
        $this->oto->stock = ['' => ['N' => ['SKU1' => 5]], 'KW' => ['N' => ['SKU1' => 1, 'SKU2' => 90]]];
        $this->stock()->read($ours);
        $this->assertNull($this->stock()->of($theirs, 2)->onHand);
        $this->stock()->read($theirs);
        $this->assertSame([5, 90], [$this->stock()->of($ours, 1)->onHand, $this->stock()->of($theirs, 2)->onHand]);
        $this->assertSame([null, null], [$this->stock()->of($ours, 2)->onHand, $this->stock()->of($theirs, 1)->onHand]);
        $this->assertFalse(app(PromisesAtAPlace::class)->promiseParcel($theirs, $this->parcel('OT-1', [1 => 1])));
    }

    public function test_goods_asked_to_be_brought_in_are_expected_and_not_received(): void
    {
        $this->switchOn(['sends_goods_in', 'writes_stock']);
        $place = $this->place('N');
        $this->matchedProduct(1);
        $this->counts()->tell($place, 1, '', 5, by: 1);
        $lines = [['product_id' => 1, 'variant_key' => '', 'units' => 20, 'batch_number' => 'B1', 'expiry_date' => '2028-01-31']];
        foreach (range(1, 10) as $again) {
            $sending = $this->sent()->announce($place, 'in', 'one-form', $lines, 'WB1', now()->addDays(2), null, by: 1);
        }
        $this->assertSame(1, $this->oto->calledTimes('createInventoryOrder'));
        $this->assertSame(now()->addDays(2)->format('d/m/Y'), $this->oto->lists['']['inventory'][0]['deliveryDate']);
        $is = $this->stock()->of($place, 1);
        $this->assertSame([5, 20, 5], [$is->onHand, $is->comingIn, $is->free]);

        $this->sent()->arrived($sending, [$sending->lines()->sole()->id => ['arrived' => 18, 'unfit' => 2]], by: 1);
        $is = $this->stock()->of($place, 1);
        $this->assertSame([5, 0, 2, 3], [$is->onHand, $is->comingIn, $is->unfit, $is->free]);
        $this->assertRefused(fn () => $this->sent()->arrived($sending, [], by: 1));
        $this->assertSame('B1', $this->sent()->batchesIn($place)->sole()->batch_number);
    }

    public function test_the_batch_that_expires_first_is_on_top(): void
    {
        $this->switchOn(['sends_goods_in']);
        $place = $this->place('N');
        $this->matchedProduct(1);
        foreach (['LATE' => '2029-01-01', 'NONE' => null, 'SOON' => '2027-03-01'] as $batch => $day) {
            $sending = $this->sent()->announce($place, 'in', $batch, [['product_id' => 1, 'variant_key' => '', 'units' => 5, 'batch_number' => $batch, 'expiry_date' => $day]], null, null, null, by: 1);
            $this->sent()->arrived($sending, [$sending->lines()->sole()->id => ['arrived' => 5, 'unfit' => 0]], by: 1);
        }
        $this->assertSame(['SOON', 'LATE', 'NONE'], $this->sent()->batchesIn($place)->pluck('batch_number')->all());
    }

    public function test_what_came_back_is_sold_again_only_after_somebody_looked_at_it(): void
    {
        $this->switchOn(['reads_stock'], with: ['owner' => OwnerOfTheCount::Carrier]);
        $place = $this->place('N');
        $this->matchedProduct(1);
        $this->oto->stock['']['N']['SKU1'] = 10;
        $this->stock()->read($place);
        $parcel = $this->parcel('OT-1', [1 => 3]);
        app(PromisesAtAPlace::class)->promiseParcel($place, $parcel);
        $parcel->forceFill(['shipped_at' => now()])->save();
        $this->travel(1)->days();
        // One of three came back: the company has put it among its stock already.
        $this->oto->stock['']['N']['SKU1'] = 8;
        $this->stock()->read($place);
        $return = DB::table('return_shipments')->insertGetId(['order_id' => 100, 'order_details_id' => $parcel->items()->sole()->order_detail_id, 'product_id' => 1, 'qty' => 1, 'status' => 'in_transit', 'created_at' => now()]);
        $this->assertSame([8, 1, 7], [$this->stock()->of($place, 1)->onHand, $this->stock()->of($place, 1)->waitingForALook, $this->stock()->of($place, 1)->free]);

        DB::table('return_shipments')->where('id', $return)->update(['status' => 'received', 'received_at' => now()]);
        $this->assertSame([1, 7], [$this->stock()->of($place, 1)->unfit, $this->stock()->of($place, 1)->free]);
        DB::table('return_shipments')->where('id', $return)->update(['status' => 'restocked']);
        $this->assertSame(8, $this->stock()->of($place, 1)->free);
    }

    /** @return array{?int, int, ?int} on hand, promised, free */
    private function standing(CarrierPlace $place): array
    {
        $is = $this->stock()->of($place, 1);

        return [$is->onHand, $is->reserved, $is->free];
    }

    private function stock(): StockInPlaces
    {
        return app(StockInPlaces::class);
    }

    private function counts(): CountsToldToACarrier
    {
        return app(CountsToldToACarrier::class);
    }

    private function sent(): GoodsSentToAPlace
    {
        return app(GoodsSentToAPlace::class);
    }
}
