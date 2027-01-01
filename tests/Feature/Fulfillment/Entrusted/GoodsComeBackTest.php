<?php

namespace Tests\Feature\Fulfillment\Entrusted;

use App\Enums\Fulfillment\CarrierOperation;
use App\Enums\Fulfillment\FulfillmentStatus;
use App\Models\EntrustedErrand;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Providers\Bosta\BostaWarehouse;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedErrands;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedParcels;
use Illuminate\Support\Facades\DB;

/** What is asked of a company after a parcel has arrived: goods back, whole or in part, the same goods again, and cash that is still owed. */
class GoodsComeBackTest extends EntrustedTestCase
{
    public function test_a_part_comes_back_and_no_more_than_was_sent(): void
    {
        $shipment = $this->arrived($this->bostaShipping());
        $line = $this->lineOf($shipment);

        $first = $this->send($shipment, EntrustedErrand::TAKE_BACK, [$line => 2]);
        $this->assertRefused('entrusted_units_are_not_free', fn () => $this->send($shipment, EntrustedErrand::TAKE_BACK, [$line => 2]));
        $rest = $this->send($shipment, EntrustedErrand::TAKE_BACK);
        $this->assertRefused('entrusted_nothing_left_to_take_back', fn () => $this->send($shipment, EntrustedErrand::TAKE_BACK));

        $this->assertSame([EntrustedErrand::MADE, EntrustedErrand::MADE], [$first->state, $rest->state]);
        $this->assertSame([2, 1], [(int) $first->units->sum('quantity'), (int) $rest->units->sum('quantity')]);
        $body = $this->bosta->lastTo('createDelivery')['body'];
        $this->assertSame([25, 0, 1], [$body['type'], (int) $body['cod'], $body['returnSpecs']['packageDetails']['itemsCount']]);
        $this->assertSame(FulfillmentStatus::Delivered, $shipment->refresh()->status, 'what came back does not undo what was delivered');
    }

    public function test_goods_still_on_the_way_are_not_taken_back(): void
    {
        $shipment = $this->release($this->parcelOf($this->orderOf([1 => [1, 100.0]]), $this->prepared($this->bostaShipping())));

        $this->assertRefused('entrusted_parcel_is_not_with_the_customer', fn () => $this->send($shipment, EntrustedErrand::TAKE_BACK));
        $this->assertSame(0, EntrustedErrand::count());
    }

    public function test_a_return_whose_answer_was_lost_is_found_and_not_asked_for_again(): void
    {
        $shipment = $this->arrived($this->bostaShipping());
        $this->bosta->loseAnswerOf('createDelivery');
        $errand = $this->send($shipment, EntrustedErrand::TAKE_BACK);
        $this->assertSame(EntrustedErrand::ASKED, $errand->state);
        $this->assertRefused('entrusted_nothing_left_to_take_back', fn () => $this->send($shipment, EntrustedErrand::TAKE_BACK));

        app(EntrustedErrands::class)->refresh($errand);

        $this->assertSame(EntrustedErrand::MADE, $errand->refresh()->state);
        $this->assertNotNull($errand->remote_id);
        $this->assertSame(2, $this->bosta->callsTo('createDelivery'), 'the parcel and its return, each once');
        $this->bosta->move('sim-shipping-key', $errand->remote_id, ['code' => 46, 'value' => 'Returned to business'], 'CRP');
        app(EntrustedErrands::class)->refresh($errand);
        $this->assertSame(FulfillmentStatus::Returned, $errand->refresh()->status);
    }

    public function test_the_same_goods_go_out_as_the_old_ones_come_back(): void
    {
        $shipment = $this->arrived($this->bostaShipping());
        $errand = $this->send($shipment, EntrustedErrand::EXCHANGE, [$this->lineOf($shipment) => 1]);

        $body = $this->bosta->lastTo('createDelivery')['body'];
        $this->assertSame([30, 1, 1], [$body['type'], $body['specs']['packageDetails']['itemsCount'], $body['returnSpecs']['packageDetails']['itemsCount']]);
        $this->assertSame(EntrustedErrand::MADE, $errand->state);
        $this->assertRefused('entrusted_errand_moves_no_money', fn () => $this->send($shipment, EntrustedErrand::EXCHANGE, cash: 10.0));
    }

    public function test_cash_is_collected_only_where_it_is_owed_and_only_once(): void
    {
        $account = $this->prepared($this->bostaShipping());
        $order = $this->cashOrder(1000.0, [1 => [2, 1000.0]]);
        $shipment = $this->release($this->parcelOf($order, $account, [1 => 1]));
        $this->bosta->move('sim-shipping-key', $shipment->tracking_number, ['code' => 45, 'value' => 'Delivered']);
        $this->poll();

        $this->assertRefused('entrusted_cash_is_not_owed', fn () => $this->send($shipment, EntrustedErrand::COLLECT_CASH, cash: 500.01));
        $this->assertRefused('entrusted_cash_is_not_owed', fn () => $this->send($shipment, EntrustedErrand::COLLECT_CASH));
        $this->send($shipment, EntrustedErrand::COLLECT_CASH, cash: 500.0);
        $this->assertRefused('entrusted_cash_is_not_owed', fn () => $this->send($shipment, EntrustedErrand::COLLECT_CASH, cash: 1.0));

        $this->assertSame([15, 500], [$this->bosta->lastTo('createDelivery')['body']['type'], (int) $this->bosta->lastTo('createDelivery')['body']['cod']]);
    }

    public function test_bostas_warehouse_wants_a_reason_and_a_lost_answer_waits_for_a_person(): void
    {
        $shipment = $this->arrived($this->bostaWarehouse());
        $this->assertRefused('entrusted_reason_is_missing', fn () => $this->send($shipment, EntrustedErrand::TAKE_BACK));

        $reason = app(BostaWarehouse::class)->reasons(EntrustedErrand::TAKE_BACK)[0];
        $this->bosta->loseAnswerOf('createReturn');
        $errand = app(EntrustedErrands::class)->send($shipment->id, EntrustedErrand::TAKE_BACK, [$this->lineOf($shipment) => 1], $reason);
        app(EntrustedErrands::class)->refresh($errand);
        $this->assertSame(EntrustedErrand::ASKED, $errand->refresh()->state, 'it has no number of ours there, so it is not guessed which one it is');

        app(EntrustedErrands::class)->settle($errand->id, 'B-found');
        $this->assertSame([EntrustedErrand::MADE, 'B-found'], [$errand->refresh()->state, $errand->remote_id]);
        $this->assertRefused('entrusted_errand_is_settled_already', static fn () => app(EntrustedErrands::class)->settle($errand->id, null));
        $this->assertSame(1, $this->bosta->callsTo('createReturn'));
    }

    public function test_flextock_takes_back_by_its_own_code_and_exchanges_nothing(): void
    {
        $shipment = $this->arrived($this->flextock());
        $this->assertRefused('flextock_code_is_needed', fn () => $this->send($shipment, EntrustedErrand::TAKE_BACK));
        app(EntrustedParcels::class)->learnCode($shipment->id, $this->flextock->codeOf('sim-user', $this->factsOf($shipment)->our_number));

        $this->send($shipment, EntrustedErrand::TAKE_BACK, [$this->lineOf($shipment) => 1]);

        $this->assertSame([['sku_code' => 'SKU1', 'quantity' => 1, 'is_damaged' => false]], $this->flextock->held('sim-user', 'returns')[0]['return_skus']);
        $this->assertRefused('entrusted_company_has_no_such_errand', fn () => $this->send($shipment, EntrustedErrand::EXCHANGE));
    }

    public function test_an_account_opened_for_returns_alone_takes_back_and_books_nothing_else(): void
    {
        $account = $this->bostaShipping();
        $shipment = $this->arrived($account);
        foreach ([CarrierOperation::BookParcel, CarrierOperation::BookExchange] as $shut) {
            $this->closes($account, $shut);
        }

        $this->assertRefused('this_operation_is_closed_on_this_account', fn () => $this->parcelOf($this->orderOf([1 => [1, 100.0]], orderId: 101), $account));
        $this->assertRefused('this_operation_is_closed_on_this_account', fn () => $this->send($shipment, EntrustedErrand::EXCHANGE));
        $this->assertSame(EntrustedErrand::MADE, $this->send($shipment, EntrustedErrand::TAKE_BACK)->state);
    }

    private function arrived(OpenedAccount $account): ProviderFulfillment
    {
        $shipment = $this->release($this->parcelOf($this->orderOf([1 => [3, 300.0]]), $this->prepared($account)));
        $facts = $this->factsOf($shipment);
        match (true) {
            $account->provider === 'flextock' => $this->flextock->move('sim-user', $facts->our_number, 'Delivered'),
            $facts->service->value === 'fulfilment' => $this->bosta->changeOrder('sim-warehouse-key', $facts->remote_id, ['displayStatus' => 'Successful']),
            default => $this->bosta->move('sim-shipping-key', $shipment->tracking_number, ['code' => 45, 'value' => 'Delivered']),
        };
        $this->poll($account->provider);
        $this->assertSame(FulfillmentStatus::Delivered, $shipment->refresh()->status);

        return $shipment;
    }

    /** @param array<int, int> $units */
    private function send(ProviderFulfillment $shipment, string $kind, array $units = [], float $cash = 0.0): EntrustedErrand
    {
        return app(EntrustedErrands::class)->send(fulfillmentId: $shipment->id, kind: $kind, units: $units, cash: $cash);
    }

    private function lineOf(ProviderFulfillment $shipment): int
    {
        return (int) DB::table('order_details')->where('order_id', $shipment->order_id)->value('id');
    }
}
