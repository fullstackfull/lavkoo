<?php

namespace Tests\Feature\PaymentEngine\Iraq\ZainCash;

use App\Enums\Payments\PaymentMethodKind;
use App\Enums\Payments\RefundState;
use App\Services\Payments\Engine\Accounts\MerchantAccounts;
use App\Services\Payments\Engine\AmountNotExact;
use App\Services\Payments\Engine\Attempts\GivesMoneyBack;
use DomainException;

/** Money given back through ZainCash by the door of the engine. Against a simulator alone. */
final class ARefundThroughZainCashTest extends ZainCashTestCase
{
    public function test_the_whole_goes_back_by_the_call_for_the_whole(): void
    {
        $paid = $this->paid();
        $refund = $this->giveBack($paid, '25000', 'one');
        $asked = end($this->zain->asked);

        $this->assertSame([RefundState::GIVEN_BACK, 25000, $this->zain->refunds[0]['reversalReferenceId']], [$refund->state, (int) $refund->units, $refund->provider_reference]);
        $this->assertSame(['reverse', 'reverse:write', ['transactionId' => $paid->providerReference]], [$asked['call'], $asked['right'], $asked['body']]);
    }

    public function test_a_part_and_then_the_rest_and_not_more(): void
    {
        $paid = $this->paid();
        $this->assertSame(RefundState::GIVEN_BACK, $this->giveBack($paid, '10000', 'one')->state);
        $this->assertSame(['transactionId' => $paid->providerReference, 'amount' => 10000], end($this->zain->asked)['body']);
        $this->assertSame(RefundState::GIVEN_BACK, $this->giveBack($paid, '15000', 'two')->state);
        $this->assertSame([2, '0'], [count(array_keys($this->zain->calls(), 'partial-reverse')), $this->leftOf($paid)]);

        $this->expectException(DomainException::class);
        $this->giveBack($paid, '1', 'three');
    }

    public function test_the_same_refund_pressed_ten_times_is_sent_once(): void
    {
        $paid = $this->paid();
        for ($time = 1; $time <= 10; $time++) {
            $this->giveBack($paid, '5000', 'the-same');
        }

        $this->assertSame([1, '20000'], [count(array_keys($this->zain->calls(), 'partial-reverse')), $this->leftOf($paid)]);
    }

    public function test_one_that_waits_holds_its_money_and_is_read_from_the_list(): void
    {
        $paid = $this->paid();
        $this->zain->refundsBecome = 'PENDING';
        $refund = $this->giveBack($paid, '20000', 'one');
        $this->assertSame([RefundState::WAITING, '5000'], [$refund->state, $this->leftOf($paid)]);
        $this->assertSame(RefundState::WAITING, app(GivesMoneyBack::class)->read(refund: $refund)->state);

        $this->zain->refunds[0]['status'] = 'COMPLETED';
        $this->assertSame(RefundState::GIVEN_BACK, app(GivesMoneyBack::class)->read(refund: $refund)->state);
    }

    public function test_one_that_is_not_on_the_list_still_waits(): void
    {
        $paid = $this->paid();
        $this->zain->refundsBecome = 'PENDING';
        $refund = $this->giveBack($paid, '20000', 'one');
        $this->zain->refunds = [];

        $this->assertSame([RefundState::WAITING, '5000'], [app(GivesMoneyBack::class)->read(refund: $refund)->state, $this->leftOf($paid)]);
    }

    public function test_one_whose_answer_was_lost_is_not_sent_again_and_a_person_closes_it(): void
    {
        $paid = $this->paid();
        $this->zain->loseTheAnswerTo('partial-reverse');
        $refund = $this->giveBack($paid, '20000', 'one');
        $this->giveBack($paid, '20000', 'one');
        $this->assertSame([RefundState::UNKNOWN, '5000', 1], [$refund->state, $this->leftOf($paid), count(array_keys($this->zain->calls(), 'partial-reverse'))]);

        $closed = app(GivesMoneyBack::class)->say(refund: $refund, wasGivenBack: true, evidence: 'Seen in the cabinet of ZainCash', by: 1);
        $this->assertSame([RefundState::GIVEN_BACK, '5000'], [$closed->state, $this->leftOf($paid)]);
    }

    public function test_what_zaincash_refuses_or_was_never_asked_is_free_again(): void
    {
        $paid = $this->paid();
        $this->zain->refusesWith = 400;
        $this->assertSame(RefundState::REFUSED, $this->giveBack($paid, '25000', 'one')->state);
        $this->zain->refundsBecome = 'FAILED';
        $this->assertSame(RefundState::REFUSED, $this->giveBack($paid, '25000', 'two')->state);
        $this->zain->loseTheAnswerTo('token');
        $this->assertSame(RefundState::REFUSED, $this->giveBack($paid, '25000', 'three')->state);
        $this->assertSame('25000', $this->leftOf($paid));

        $this->zain->refusesWith = 500;
        $this->assertSame(RefundState::UNKNOWN, $this->giveBack($paid, '25000', 'four')->state);
        $this->assertSame('0', $this->leftOf($paid));
    }

    public function test_a_refund_with_a_fraction_is_refused_before_it_is_asked(): void
    {
        $paid = $this->paid();
        $calls = $this->zain->calls();
        try {
            $this->giveBack($paid, '100.5', 'one');
            $this->fail('A sum was sent that ZainCash does not take.');
        } catch (AmountNotExact) {
            $this->assertSame([$calls, '25000'], [$this->zain->calls(), $this->leftOf($paid)]);
        }
    }

    public function test_after_the_market_moved_to_another_account_money_goes_back_through_the_one_that_took_it(): void
    {
        $paid = $this->paid();
        app(MerchantAccounts::class)->switch(account: $this->account->refresh(), on: false);
        $new = $this->aMerchant(company: $this->account->legal_entity_id, country: 'IQ', gateway: 'zaincash', merchant: 'C-9', secrets: $this->zain->client('C-9'));
        $this->anAssignment(account: $new, market: 'IQ', company: $this->account->legal_entity_id, currency: 'IQD', instead: ['methods' => [PaymentMethodKind::MOBILE_WALLET->value]]);
        $this->assertSame($new->id, $this->started()->route->accountId);

        $this->assertSame(RefundState::GIVEN_BACK, $this->giveBack($paid, '25000', 'one')->state);
        $this->assertSame('C-1', end($this->zain->asked)['client']);
    }
}
