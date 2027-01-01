<?php

namespace Tests\Feature\Fulfillment\OwnGoods;

use App\Enums\Fulfillment\CarrierOperation;
use App\Enums\Fulfillment\CarrierRole;
use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\OperationMode;
use App\Enums\Fulfillment\StateOfAnAsk;
use App\Enums\Fulfillment\StepOfAParcel;
use App\Models\CarrierParcelStep;
use App\Models\CarrierReturnedUnit;
use App\Models\ProviderFulfillment;
use App\Models\ReturnShipment;
use App\Models\WhoShipsReturn;
use App\Services\Fulfillment\Decision\Accounts\WhatAnAccountMayDo;
use App\Services\Fulfillment\Depots\NotDone;
use App\Services\Fulfillment\OwnGoods\GoodsComingBack;
use App\Services\Fulfillment\OwnGoods\StepsOfAParcel;
use App\Services\Fulfillment\ShipmentTracker;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsReturnDumpTables;
use Tests\Support\Fulfillment\AsksWhoShips;
use Tests\Support\Fulfillment\OpensCarrierAccounts;
use Tests\Support\Fulfillment\SimulatedConnector;

/** Each thing asked of a company after the booking is asked once, and goods that came back wait until somebody has looked at them. */
class WhatComesAfterTheBookingTest extends OwnGoodsTestCase
{
    use AsksWhoShips;
    use BuildsReturnDumpTables;
    use OpensCarrierAccounts;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createReturnDumpTables();
        Schema::table('order_details', static fn (Blueprint $table) => $table->boolean('is_stock_decreased')->default(true));
    }

    public function test_without_its_switch_nothing_is_asked(): void
    {
        $parcel = $this->booked(switches: ['makes_parcels']);

        $this->assertNotDone(fn () => $this->steps()->ask($parcel, StepOfAParcel::Pickup, 'form-1'));
        $this->assertSame([0, []], [CarrierParcelStep::count(), $this->swift->stepsAsked]);
    }

    public function test_a_pickup_is_asked_once_and_then_only_changed(): void
    {
        $parcel = $this->booked();

        $this->assertNotDone(fn () => $this->steps()->ask($parcel, StepOfAParcel::PickupChange, 'form-0'));
        $first = $this->steps()->ask($parcel, StepOfAParcel::Pickup, 'form-1', wantedOn: now()->addDay());
        $this->assertSame($first->id, $this->steps()->ask($parcel, StepOfAParcel::Pickup, 'form-1')->id, 'one form sent twice is one ask');
        $this->assertNotDone(fn () => $this->steps()->ask($parcel, StepOfAParcel::Pickup, 'form-2'));
        $this->steps()->ask($parcel, StepOfAParcel::PickupChange, 'form-3', wantedOn: now()->addDays(2));

        $this->assertSame(['pickup', 'pickup_change'], $this->swift->stepsAsked);
        $this->assertSame(FulfillmentStatus::Submitted, $parcel->refresh()->status, 'no ask moves the parcel');
    }

    public function test_an_ask_whose_answer_was_lost_is_not_repeated_until_a_person_says_what_became_of_it(): void
    {
        $parcel = $this->booked();
        $this->swift->losesItsAnswer = true;
        $lost = $this->steps()->ask($parcel, StepOfAParcel::Pickup, 'form-1');
        $this->assertSame(StateOfAnAsk::Unknown, $lost->state);
        $this->assertNotDone(fn () => $this->steps()->ask($parcel, StepOfAParcel::Pickup, 'form-2'));
        $this->assertCount(1, $this->swift->stepsAsked);

        $this->steps()->settle($lost, wasDone: false, numberThere: null, whatWasChecked: 'its page has none', by: 1);
        $this->assertNotDone(fn () => $this->steps()->settle($lost, wasDone: true, numberThere: 'X', whatWasChecked: 'again', by: 1));
        $this->swift->losesItsAnswer = false;
        $this->assertSame(StateOfAnAsk::Done, $this->steps()->ask($parcel, StepOfAParcel::Pickup, 'form-2')->state);
    }

    public function test_a_step_the_company_does_not_take_is_written_down_by_hand(): void
    {
        $parcel = $this->booked();
        $this->swift->steps = [];

        $this->assertNotDone(fn () => $this->steps()->ask($parcel, StepOfAParcel::Pickup, 'form-1'));
        $step = $this->steps()->writeDown($parcel, StepOfAParcel::Pickup, 'form-1', numberThere: 'P-9');

        $this->assertSame([StateOfAnAsk::Done, 'P-9', true], [$step->state, $step->external_key, $step->by_hand]);
    }

    public function test_some_of_a_parcel_comes_back_and_only_the_sealed_units_go_on_sale(): void
    {
        $parcel = $this->delivered(units: 5);
        $stock = $this->stock();
        $line = $this->lineOf($parcel);

        $step = $this->steps()->ask($parcel, StepOfAParcel::BringBack, 'form-1', units: [$line => 4]);
        $this->assertSame([1, $stock], [ReturnShipment::where('status', ReturnShipment::STATUS_AUTHORIZED)->count(), $this->stock()], 'goods on their way back are not for sale');
        $this->assertNotDone(fn () => $this->steps()->ask($parcel, StepOfAParcel::BringBack, 'form-2', units: [$line => 2]));

        $back = app(GoodsComingBack::class);
        $this->assertNotDone(fn () => $back->look($step, $line, ['sealed' => 2], null, by: 1));
        $back->look($step, $line, ['sealed' => 2, 'opened' => 1, 'missing' => 1], 'seen at the desk', by: 1);

        $this->assertSame($stock + 2, $this->stock());
        $this->assertSame(['missing' => 1, 'opened' => 1, 'sealed' => 2], CarrierReturnedUnit::orderBy('condition')->get()->mapWithKeys(static fn (CarrierReturnedUnit $unit): array => [$unit->condition->value => $unit->quantity])->all());
        $this->assertNotDone(fn () => $back->look($step, $line, ['sealed' => 4], null, by: 1));
        $this->assertSame([1], $this->steps()->stillOut($parcel)->pluck('left')->all());
        $this->assertSame(FulfillmentStatus::Delivered, $parcel->refresh()->status);
    }

    public function test_what_the_company_tells_twice_is_written_once(): void
    {
        $parcel = $this->delivered(units: 2);
        foreach ([1, 2] as $ignored) {
            $this->steps()->told($parcel, StepOfAParcel::FailedTry, 'try-1', now(), 'nobody was there');
            $this->steps()->told($parcel, StepOfAParcel::BringBack, 'back-1', now());
        }

        $this->assertSame([2, 1], [CarrierParcelStep::count(), ReturnShipment::count()]);
    }

    public function test_a_late_word_takes_no_step_back_but_a_proved_return_is_heard(): void
    {
        $parcel = $this->delivered(units: 1);
        $tell = static fn (FulfillmentStatus $status, int $minutes): string => app(ShipmentTracker::class)->applyProviderStatus($parcel->id, $status, now()->addMinutes($minutes), 'webhook', 'WORD_OF_' . $status->value);

        $tell(FulfillmentStatus::InTransit, 5);
        $this->assertSame(FulfillmentStatus::Delivered, $parcel->refresh()->status);
        $tell(FulfillmentStatus::Returned, -60);
        $this->assertSame(FulfillmentStatus::Delivered, $parcel->refresh()->status);
        $tell(FulfillmentStatus::Returned, 10);
        $this->assertSame([FulfillmentStatus::Returned, 'WORD_OF_returned'], [$parcel->refresh()->status, $parcel->provider_status]);
    }

    public function test_the_owners_rules_are_asked_who_goes_for_goods_that_come_back(): void
    {
        (require database_path('migrations/2026_12_29_100000_create_audit_logs_and_name_the_market_each_line_concerns.php'))->up();
        $this->carrierAccountTables();
        foreach (['700007_create_warehouses_table', '700008_create_warehouse_stock_table'] as $table) {
            Schema::hasTable(substr($table, 14, -6)) || (require database_path("installation-tables/2026_08_09_{$table}.php"))->up();
        }
        Schema::hasColumn('warehouses', 'country_code') || (require database_path('migrations/2027_09_03_100100_add_the_place_of_a_warehouse.php'))->up();
        DB::table('warehouses')->insert(['id' => 1, 'name' => 'Riyadh', 'country_code' => 'SA', 'is_default' => true]);
        $parcel = $this->delivered(units: 3);
        $line = $this->lineOf($parcel);
        $this->steps()->ask($parcel, StepOfAParcel::BringBack, 'form-0', units: [$line => 1]);
        $this->assertSame(0, WhoShipsReturn::count(), 'while the rules are off nothing is asked or kept');

        config(['address_coverage.carriers.bosta.needs' => 'country']);
        SimulatedConnector::as('bosta', country: 'SA');
        $other = $this->carrierAccount('bosta', 'Another', branch: 'SA');
        $this->opensRoad($other, 'SA', 'SA');
        app(WhatAnAccountMayDo::class)->giveRole($other, CarrierRole::Returning, isGiven: true);
        app(WhatAnAccountMayDo::class)->setMode($other, CarrierOperation::BookReturn, OperationMode::ByItself);
        $this->rulesAreOn();
        $asked = count($this->swift->stepsAsked);

        $this->rules([$this->bans('Not back', [self::SWIFT], more: ['jobs' => ['bring_back']])]);
        $this->assertNotDone(fn () => $this->steps()->ask($parcel, StepOfAParcel::BringBack, 'form-1', units: [$line => 1], by: 1));
        $this->rules([$this->gives('Returns', [$other], more: ['jobs' => ['bring_back']])]);
        try {
            $this->steps()->ask($parcel, StepOfAParcel::BringBack, 'form-1', units: [$line => 1], by: 1);
            $this->fail('a company that never had the parcel was asked to bring it back');
        } catch (NotDone $waits) {
            $this->assertStringContainsString('Another', $waits->getMessage());
        }
        $this->assertSame([$asked, null], [count($this->swift->stepsAsked), WhoShipsReturn::sole()->asked_at]);

        $this->rules([]);
        $this->assertSame(StateOfAnAsk::Done, $this->steps()->ask($parcel, StepOfAParcel::BringBack, 'form-1', units: [$line => 1], by: 1)->state);
        $this->assertNotNull(WhoShipsReturn::sole()->asked_at);
        $this->steps()->ask($parcel, StepOfAParcel::BringBack, 'form-1', units: [$line => 1], by: 1);
        $this->steps()->ask($parcel, StepOfAParcel::BringBack, 'form-2', by: 1);
        $this->assertSame(2, WhoShipsReturn::count(), 'the next ask is another decision');
    }

    private function steps(): StepsOfAParcel
    {
        return app(StepsOfAParcel::class);
    }

    private function booked(int $units = 2, array $switches = ['makes_parcels', 'asks_steps']): ProviderFulfillment
    {
        return $this->release($this->direct($this->orderOf([1 => [$units, 80.0]]), $this->runningAccount(switches: $switches)));
    }

    private function delivered(int $units): ProviderFulfillment
    {
        $parcel = $this->booked($units);
        $parcel->forceFill(['status' => FulfillmentStatus::Delivered, 'delivered_at' => now(), 'last_event_at' => now()])->save();

        return $parcel;
    }

    private function lineOf(ProviderFulfillment $parcel): int
    {
        return (int) DB::table('order_details')->where('order_id', $parcel->order_id)->value('id');
    }

    private function stock(): int
    {
        return (int) DB::table('products')->where('id', 1)->value('current_stock');
    }
}
