<?php

namespace Tests\Feature\Fulfillment\OwnGoods;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\HoldReason;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Support\WhatACourierIsPaidIn;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Fulfillment\OpensCarrierAccounts;

/** The parcels of an order together collect what is left to pay and not a coin more, whichever companies bring them. */
class TheCashOfAnOrderIsCollectedOnceTest extends OwnGoodsTestCase
{
    use OpensCarrierAccounts;

    public function test_what_was_paid_is_not_asked_again_in_two_parcels(): void
    {
        $order = $this->orderOf([1 => [2, 1000.0]], overrides: $this->partPaid());
        $account = $this->runningAccount();

        $cash = array_map(fn (int $ignored): float => (float) $this->release($this->direct($order, $account, [1 => 1]))->cod_amount, [1, 2]);

        $this->assertSame([350.0, 350.0], $cash);
        $this->assertSame([350.0, 350.0], array_column($this->swift->asked, 'cash'));
    }

    public function test_cash_is_not_divided_under_an_account_nobody_verified_for_it(): void
    {
        $order = $this->orderOf([1 => [2, 1000.0]], overrides: $this->partPaid());
        $account = $this->runningAccount(settings: ['cod_verified' => false]);

        $this->assertNotDone(fn () => $this->direct($order, $account, [1 => 1]));
        $this->assertSame(700.0, (float) $this->direct($order, $account)->cod_amount);
    }

    public function test_two_companies_share_cash_only_where_the_shop_allows_it(): void
    {
        $order = $this->orderOf([1 => [2, 1000.0]], overrides: $this->partPaid());
        $this->direct($order, $this->runningAccount(), [1 => 1]);
        $hill = $this->runningAccount(self::HILL);

        $this->assertNotDone(fn () => $this->direct($order, $hill));
        config(['fulfillment.cod.allow_mixed' => true]);
        $this->assertSame(350.0, (float) $this->direct($order, $hill)->cod_amount);
        $this->assertSame(700.0, (float) ProviderFulfillment::sum('cod_amount'));
    }

    public function test_direct_and_through_oto_share_it_by_the_same_rule(): void
    {
        $order = $this->orderOf([1 => [2, 1000.0]], overrides: $this->partPaid());
        $oto = $this->accountThatSends();
        $this->carrierAccountTables();
        $this->provesCash('oto', $oto->id);
        config(['fulfillment.cod.allow_mixed' => true]);
        $this->direct($order, $this->runningAccount(), [1 => 1]);
        $this->parcelOf($order, $oto);

        $this->assertSame([350.0, 350.0], ProviderFulfillment::orderBy('id')->get()->map(static fn (ProviderFulfillment $parcel): float => (float) $parcel->cod_amount)->all());
    }

    public function test_nothing_is_asked_at_the_door_for_what_a_card_or_instalments_paid(): void
    {
        foreach (['ssl_commerz', 'tabby', 'valu'] as $at => $method) {
            $order = $this->orderOf([1 => [2, 1000.0]], orderId: 200 + $at, overrides: ['payment_method' => $method, 'payment_status' => 'paid', 'order_amount' => 1000]);
            $this->assertSame(0.0, (float) $this->release($this->direct($order, $this->runningAccount()))->cod_amount);
        }
    }

    public function test_a_payment_that_came_before_the_booking_is_taken_off(): void
    {
        $order = $this->orderOf([1 => [1, 1000.0]], overrides: $this->partPaid());
        $shipment = $this->direct($order, $this->runningAccount());
        DB::table('orders')->where('id', $order->id)->update(['paid_amount' => 900]);

        $this->assertSame([FulfillmentStatus::Submitted, 100.0], [$this->release($shipment)->status, (float) $shipment->cod_amount]);
    }

    public function test_goods_sent_again_ask_for_no_money(): void
    {
        $order = $this->orderOf([1 => [1, 1000.0]], overrides: $this->partPaid());
        $account = $this->runningAccount();
        $first = $this->release($this->direct($order, $account));
        $this->assertNotDone(fn () => $this->direct($order, $account, replaces: $first->id));
        $first->forceFill(['status' => FulfillmentStatus::Returned])->save();

        $this->assertSame(0.0, (float) $this->release($this->direct($order, $account, replaces: $first->id))->cod_amount);
        $this->assertNotDone(fn () => $this->direct($order, $account, replaces: $first->id));
    }

    public function test_rials_of_oman_add_up_to_the_last_baisa_and_go_out_on_no_account_of_other_money(): void
    {
        config(['fulfillment.currency' => 'OMR', 'fulfillment.settlement_currency' => WhatACourierIsPaidIn::THE_ORDERS_MARKET]);
        Schema::table('orders', static function (Blueprint $table): void {
            $table->string('currency_code', 8)->nullable();
            $table->decimal('currency_rate', 18, 8)->nullable();
        });
        DB::table('currencies')->insert(['name' => 'Omani Rial', 'symbol' => 'OMR', 'code' => 'OMR', 'exchange_rate' => 1, 'status' => 1]);
        $omani = $this->runningAccount(settings: ['settlement_currencies' => ['OMR']], country: 'OM');
        $order = $this->orderOf([1 => [3, 10.0]], overrides: ['payment_method' => 'cash_on_delivery', 'payment_status' => 'unpaid', 'order_amount' => 10.1, 'currency_code' => 'OMR', 'currency_rate' => 1]);

        $cash = array_map(fn (int $ignored): string => number_format((float) $this->release($this->direct($order, $omani, [1 => 1], leavesFrom: 'MCT-1'))->cod_amount, 3), [1, 2, 3]);

        $this->assertSame(['3.366', '3.366', '3.368'], $cash);
        $this->assertSame(['OMR', 'OMR', 'OMR'], array_column($this->swift->asked, 'currency'));
        $riyals = $this->runningAccount(self::HILL, settings: ['settlement_currencies' => ['SAR']]);
        $other = $this->orderOf([1 => [1, 10.0]], orderId: 101, overrides: ['payment_method' => 'cash_on_delivery', 'payment_status' => 'unpaid', 'order_amount' => 10, 'currency_code' => 'OMR', 'currency_rate' => 1]);
        $this->assertNotDone(fn () => $this->direct($other, $riyals));
        $this->assertSame('hold_currency_unconvertible', HoldReason::CURRENCY_UNCONVERTIBLE);
    }
}
