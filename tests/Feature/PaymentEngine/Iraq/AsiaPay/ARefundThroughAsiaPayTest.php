<?php

namespace Tests\Feature\PaymentEngine\Iraq\AsiaPay;

use App\Enums\Payments\RefundState;
use App\Services\Payments\Engine\Accounts\MerchantAccounts;
use App\Services\Payments\Engine\Attempts\GivesMoneyBack;
use App\Services\Payments\Iraq\AsiaPay\AsiaPayConnector;
use DomainException;

/** Against a simulator alone. */
final class ARefundThroughAsiaPayTest extends AsiaPayTestCase
{
    public function test_the_whole_goes_back_once_under_a_number_of_its_own(): void
    {
        $paid = $this->paid();
        for ($time = 1; $time <= 10; $time++) {
            $refund = $this->giveBack($paid, '25000', 'the-same');
        }

        $this->assertSame([RefundState::GIVEN_BACK, 2500000], [$refund->state, (int) $refund->units]);
        $this->assertSame([str_replace('-', '', $refund->id) => $this->numberOf($paid)], $this->provider->refunds);
        $this->assertSame(1, $this->provider->timesAsked('refund'));

        $second = $this->paid();
        $this->giveBack($second, '25000', 'the-same');
        $this->assertCount(2, $this->provider->refunds);
    }

    public function test_a_part_is_refused_because_the_call_names_no_amount(): void
    {
        $paid = $this->paid();
        try {
            $this->giveBack($paid, '5000', 'one');
            $this->fail('A part was asked for where only the whole goes back.');
        } catch (DomainException $refused) {
            $this->assertSame('this_gateway_gives_back_the_whole_payment_only', $refused->getMessage());
        }
        $this->assertSame(0, $this->provider->timesAsked('refund'));
    }

    public function test_a_refund_whose_answer_was_lost_or_is_not_understood_holds_its_money_and_is_not_sent_again(): void
    {
        $lost = $this->paid();
        $this->provider->loseTheAnswerTo('refund');
        $this->assertSame(RefundState::UNKNOWN, $this->giveBack($lost, '25000', 'one')->state);
        $this->giveBack($lost, '25000', 'one');
        $this->assertSame(1, $this->provider->timesAsked('refund'));
        $this->assertSame('0', app(GivesMoneyBack::class)->left(attempt: $this->rowOf($lost)));

        $unclear = $this->paid();
        $this->provider->orders[$this->numberOf($unclear)]['refund_says'] = 'REFUNDING_MAYBE';
        $this->assertSame(RefundState::UNKNOWN, $this->giveBack($unclear, '25000', 'one')->state);
    }

    public function test_what_asiapay_refuses_is_free_to_be_given_again(): void
    {
        $paid = $this->paid();
        $this->provider->orders[$this->numberOf($paid)]['status'] = 'LOCKED_MADE_UP';
        $this->assertSame(RefundState::REFUSED, $this->giveBack($paid, '25000', 'one')->state);
        $this->provider->orders[$this->numberOf($paid)]['status'] = 'PAY_SUCCESS';
        $this->assertSame(RefundState::GIVEN_BACK, $this->giveBack($paid, '25000', 'two')->state);
    }

    public function test_after_the_shop_moved_to_another_account_money_goes_back_through_the_one_that_took_it(): void
    {
        $paid = $this->paid();
        app(MerchantAccounts::class)->switch(account: $this->account->refresh(), on: false);
        $this->aMerchant(company: $this->account->legal_entity_id, country: 'IQ', gateway: AsiaPayConnector::KEY, merchant: 'MC-8', secrets: $this->keysOf(merchant: 'MC-8'));

        $this->assertSame(RefundState::GIVEN_BACK, $this->giveBack($paid, '25000', 'one')->state);
        $this->assertSame('MC-1', $this->provider->bodiesOf('refund')[0]['biz_content']['merch_code']);
    }
}
