<?php

namespace Tests\Feature\Fulfillment\Oto;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Models\OtoAccount;
use App\Models\OtoReturn;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Providers\Oto\OtoParcels;
use App\Services\Fulfillment\Providers\Oto\OtoRefusal;
use App\Services\Fulfillment\Providers\Oto\OtoReturns;
use App\Services\Fulfillment\Providers\Oto\OtoSwitch;
use Illuminate\Support\Facades\DB;

class GoodsComeBackThroughOtoTest extends OtoTestCase
{
    private OtoAccount $account;

    private ProviderFulfillment $shipment;

    private int $lineId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->account = $this->accountThatSends();
        $order = $this->orderOf([1 => [3, 90.0]], overrides: ['payment_method' => 'cash_on_delivery', 'payment_status' => 'unpaid']);
        $this->shipment = $this->release($this->parcelOf($order, $this->account));
        $this->lineId = (int) DB::table('order_details')->value('id');
    }

    public function test_some_units_come_back_then_the_rest_and_never_more_than_went_out(): void
    {
        $this->deliver();
        $stock = DB::table('products')->value('current_stock');

        $first = $this->returns()->ask($this->shipment, 'RUH-1', [$this->lineId => 1]);
        $this->assertSame([OtoReturn::MADE, $this->shipment->reference . '-R1'], [$first->state, $first->return_reference]);
        $rest = $this->returns()->ask($this->shipment, 'RUH-1');
        $this->assertSame(2, $rest->units->sum('quantity'));
        $this->assertSame([FulfillmentStatus::Delivered, $stock], [$this->shipment->refresh()->status, DB::table('products')->value('current_stock')], 'a way back is not goods that came back');

        $this->expectException(OtoRefusal::class);
        $this->returns()->ask($this->shipment, 'RUH-1', [$this->lineId => 1]);
    }

    public function test_nothing_comes_back_before_it_arrived(): void
    {
        $this->expectException(OtoRefusal::class);
        $this->returns()->ask($this->shipment, 'RUH-1');
    }

    public function test_with_the_switch_shut_no_return_is_asked(): void
    {
        $this->deliver();
        $this->accounts()->save(id: $this->account->id, settings: ['switches' => [OtoSwitch::Returning->value => false]]);
        try {
            $this->returns()->ask($this->shipment, 'RUH-1');
            $this->fail('the switch is shut');
        } catch (OtoRefusal) {
            $this->assertSame([0, 0], [OtoReturn::count(), $this->oto->callsTo('createReturnShipment')]);
        }
    }

    public function test_a_lost_answer_keeps_the_units_and_is_found_again(): void
    {
        $this->deliver();
        $this->oto->loseAnswerOf('createReturnShipment');
        $return = $this->returns()->ask($this->shipment, 'RUH-1', [$this->lineId => 2]);
        $this->assertSame(OtoReturn::ASKED, $return->refresh()->state);
        $this->assertSame(1, $this->returns()->stillOut($this->shipment->id)[$this->lineId]->left);

        $this->returns()->refresh($return);
        $this->assertSame([OtoReturn::MADE, $this->shipment->reference . '-R1', 1], [$return->refresh()->state, $return->return_reference, $this->oto->callsTo('createReturnShipment')]);
    }

    public function test_a_refused_return_gives_its_units_back(): void
    {
        $this->deliver();
        $this->oto->refuseOnce('createReturnShipment', 'OTO1179');

        $this->assertSame(OtoReturn::REFUSED, $this->returns()->ask($this->shipment, 'RUH-1')->refresh()->state);
        $this->assertSame(OtoReturn::MADE, $this->returns()->ask($this->shipment, 'RUH-1')->refresh()->state);
    }

    public function test_a_replacement_names_what_it_replaces_and_collects_nothing_again(): void
    {
        $this->deliver();
        $order = \App\Models\Order::findOrFail(100);
        $replacement = $this->parcelOf($order, $this->account, [1 => 1], replaces: $this->shipment->id)->refresh();

        $this->assertSame([0.0, 30.0, $this->shipment->id], [(float) $replacement->cod_amount, (float) $replacement->items_total, $this->factsOf($replacement)->replaces_fulfillment_id]);
        $this->assertSame(FulfillmentStatus::Submitted, $this->release($replacement)->status);
        $this->assertSame('paid', $this->oto->lastTo('createOrder')['payment_method']);

        $this->expectException(OtoRefusal::class);
        $this->parcelOf($order, $this->account, [1 => 3], replaces: $this->shipment->id);
    }

    private function deliver(): void
    {
        $this->oto->settle('sim-refresh-one', $this->shipment->reference);
        $this->oto->move('sim-refresh-one', $this->shipment->reference, 'delivered');
        $this->poll();
    }

    private function returns(): OtoReturns
    {
        return app(OtoReturns::class);
    }
}
