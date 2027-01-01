<?php

namespace Tests\Feature\PaymentEngine\Iraq\Fib;

use App\Enums\Payments\RefundState;
use App\Models\PaymentAttemptRefund;
use App\Services\Payments\Engine\Accounts\MerchantAccounts;
use App\Services\Payments\Engine\Attempts\GivesMoneyBack;
use DomainException;

/** Money given back through FIB by the door of the engine. Against a simulator alone. */
final class ARefundThroughFibTest extends FibTestCase
{
    public function test_that_the_bank_took_the_request_is_not_that_the_money_went_back(): void
    {
        $paid = $this->paid();
        $refund = $this->giveBack($paid, '25000');
        $this->assertSame(RefundState::WAITING, $refund->state);
        $this->assertSame('0', app(GivesMoneyBack::class)->left(attempt: $this->rowOf($paid)));

        $this->provider->change($paid->providerReference, ['status' => 'REFUNDED']);
        $this->assertSame(RefundState::GIVEN_BACK, app(GivesMoneyBack::class)->read(refund: $refund)->state);
    }

    public function test_where_the_status_never_tells_a_person_says_what_became_of_it(): void
    {
        $paid = $this->paid();
        $this->provider->tellsRefunds = false;
        $refund = app(GivesMoneyBack::class)->read(refund: $this->giveBack($paid, '25000'));
        $this->assertSame([RefundState::UNKNOWN, 'asked_for_and_not_told_as_done'], [$refund->state, $refund->said]);

        $this->assertSame(RefundState::GIVEN_BACK, app(GivesMoneyBack::class)->say(refund: $refund, wasGivenBack: true, evidence: 'seen in the panel of the bank', by: 1)->state);
        $this->assertCount(1, array_keys($this->provider->operations(), 'refund'));
    }

    public function test_a_part_is_refused_and_not_made_whole(): void
    {
        $paid = $this->paid();
        try {
            $this->giveBack($paid, '5000');
            $this->fail('A part was given back.');
        } catch (DomainException $refused) {
            $this->assertSame('this_gateway_gives_back_the_whole_payment_only', $refused->getMessage());
        }

        $this->assertNotContains('refund', $this->provider->operations());
    }

    public function test_pressed_ten_times_or_twice_at_once_it_is_sent_once(): void
    {
        $paid = $this->paid();
        $this->provider->meanwhile = fn (): PaymentAttemptRefund => $this->giveBack($paid, '25000', 'the-same');
        for ($time = 1; $time <= 10; $time++) {
            $this->giveBack($paid, '25000', 'the-same');
        }

        $this->assertCount(1, array_keys($this->provider->operations(), 'refund'));
    }

    public function test_one_whose_answer_was_lost_is_read_and_never_sent_again(): void
    {
        $paid = $this->paid();
        $this->provider->loseTheAnswerTo('refund');
        $refund = $this->giveBack($paid, '25000');
        $this->assertSame(RefundState::UNKNOWN, $refund->state);

        $this->assertSame(RefundState::WAITING, app(GivesMoneyBack::class)->read(refund: $refund)->state);
        $this->assertCount(1, array_keys($this->provider->operations(), 'refund'));
    }

    public function test_nothing_is_sent_while_the_bank_does_not_say_how_the_payment_stands(): void
    {
        $paid = $this->paid();
        $this->provider->breakAt('status');
        $refused = $this->giveBack($paid, '25000', 'one');
        $this->assertSame([RefundState::REFUSED, 'not_sent_nobody_says_how_the_payment_stands'], [$refused->state, $refused->said]);

        $this->provider->change($paid->providerReference, ['status' => 'REFUNDED']);
        $this->assertSame(RefundState::GIVEN_BACK, $this->giveBack($paid, '25000', 'two')->state);
        $this->assertNotContains('refund', $this->provider->operations());
    }

    public function test_a_payment_made_without_a_time_to_give_it_back_waits_for_the_contract(): void
    {
        $this->account = $this->aShopWithFib(instead: ['refundable_for' => ''], client: 'shop-2', market: 'KW');
        $attempt = $this->shown(market: 'KW');
        $this->assertArrayNotHasKey('refundableFor', $this->provider->asked[0]['body']);
        $this->provider->pay($attempt->providerReference);
        $this->comesBack($attempt);

        $this->assertSame('not_sent_refund_needs_the_contract', $this->giveBack($attempt, '25000')->said);
        $this->assertNotContains('refund', $this->provider->operations());
    }

    public function test_after_the_shop_moved_to_another_account_it_goes_back_through_the_one_that_took_it(): void
    {
        $paid = $this->paid();
        app(MerchantAccounts::class)->switch(account: $this->account->refresh(), on: false);
        $this->aMerchant(company: $this->account->legal_entity_id, country: 'IQ', gateway: 'fib', merchant: 'shop-8', secrets: $this->keysOf('shop-8'));
        $this->provider->asked = [];

        $this->assertSame(RefundState::WAITING, $this->giveBack($paid, '25000')->state);
        $this->assertSame(['shop-1'], array_values(array_unique(array_column($this->provider->asked, 'client'))));
    }
}
