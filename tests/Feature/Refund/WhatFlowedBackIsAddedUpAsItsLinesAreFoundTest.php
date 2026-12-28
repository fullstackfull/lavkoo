<?php

namespace Tests\Feature\Refund;

use App\Services\Refund\WhatFlowedBack;
use App\Services\Reports\MoneyOnThePage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\FollowsASaleThroughTheSellersAccounts;

/** The page of the refunds that were paid adds up what its own search and payment method answer: no refund the lines leave out is in a sum. */
class WhatFlowedBackIsAddedUpAsItsLinesAreFoundTest extends ApiAddressTestCase
{
    use FollowsASaleThroughTheSellersAccounts;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-10 12:00:00');
        $this->buildTheWorldOfASellersSale();
        foreach ([[701, 'cash', 10, '2026-12-01'], [702, 'customer_wallet', 30, '2026-12-05'], [702, 'cash', 20, '2026-11-20'], [703, 'cash', 5, '2024-01-01']] as [$order, $way, $amount, $day]) {
            DB::table('refund_transactions')->insert([
                'order_id' => $order, 'refund_id' => $order, 'payment_for' => 'Refund Request', 'payer_id' => 1, 'payment_receiver_id' => 1, 'paid_by' => 'seller', 'paid_to' => 'customer',
                'payment_method' => $way, 'payment_status' => 'paid', 'transaction_type' => 'Refund', 'amount' => $amount, 'created_at' => $day, 'updated_at' => $day,
            ]);
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_everything_that_went_back_is_in_the_sum_and_the_last_twelve_months_are_drawn(): void
    {
        $block = $this->flowedBack()['blocks'][0];

        $this->assertSame([65.0, 4], [$block['amount'], $block['refunds']]);
        $this->assertSame(['2026-01', '2026-12'], [$block['months'][0]['month']->format('Y-m'), $block['months'][11]['month']->format('Y-m')]);
        $this->assertSame([20.0, 40.0], [$block['months'][10]['amount'], $block['months'][11]['amount']]);
        $this->assertSame([0.0, 0.5, 1.0], [$block['months'][9]['share'], $block['months'][10]['share'], $block['months'][11]['share']]);
    }

    public function test_the_sum_answers_the_payment_method_and_every_method_keeps_its_own_count(): void
    {
        $flowedBack = $this->flowedBack(paymentMethod: 'cash');

        $this->assertSame([35.0, 3], [$flowedBack['blocks'][0]['amount'], $flowedBack['blocks'][0]['refunds']]);
        $this->assertEquals(['cash' => 3, 'customer_wallet' => 1], $flowedBack['ways']);
    }

    public function test_the_sum_answers_the_search(): void
    {
        $this->assertSame([50.0, 2], [$this->flowedBack(searchValue: '702')['blocks'][0]['amount'], $this->flowedBack(searchValue: '702')['blocks'][0]['refunds']]);
        $this->assertSame([0.0, 0], [$this->flowedBack(searchValue: '999')['blocks'][0]['amount'], $this->flowedBack(searchValue: '999')['blocks'][0]['refunds']]);
    }

    public function test_a_money_two_countries_trade_in_is_called_by_both_and_by_neither_alone(): void
    {
        $refund = (object) ['currency_code' => 'SAR', 'currency_rate' => null];
        $this->assertSame([['SA'], 'SA'], [MoneyOnThePage::countriesOf(countedIn: $refund), MoneyOnThePage::countryOf(countedIn: $refund)]);

        $another = ['path' => 'tn', 'currency' => 'SAR', 'active' => false, 'name' => 'Tunisia', 'timezone' => 'Africa/Tunis'];
        config(['gcc.storefronts.countries' => array_merge(config('gcc.storefronts.countries'), ['TN' => $another])]);
        $this->assertSame([['SA', 'TN'], null], [MoneyOnThePage::countriesOf(countedIn: $refund), MoneyOnThePage::countryOf(countedIn: $refund)]);
    }

    private function flowedBack(?string $searchValue = null, ?string $paymentMethod = null): array
    {
        return app(WhatFlowedBack::class)->of(searchValue: $searchValue, paymentMethod: $paymentMethod);
    }
}
