<?php

namespace Tests\Feature\PaymentEngine\Engine;

use App\Enums\Payments\PaymentCapability;
use App\Enums\Payments\RefundState;
use App\Models\PaymentAttempt;
use App\Models\PaymentAttemptRefund;
use App\Models\PaymentGatewayAccount;
use App\Services\Payments\Engine\Accounts\MerchantAccounts;
use App\Services\Payments\Engine\AmountNotExact;
use App\Services\Payments\Engine\Attempts\AsksTheProvider;
use App\Services\Payments\Engine\Attempts\FollowsAttempts;
use App\Services\Payments\Engine\Attempts\GivesMoneyBack;
use App\Services\Payments\Engine\Attempts\RefundAsked;
use App\Services\Refund\WhatAnOrderGaveBack;
use DomainException;
use Tests\Support\Payments\FakeConnector;

/** Money of an attempt goes back through the account that took it, and never more of it than is left. */
final class MoneyIsGivenBackOutOfWhatIsLeftTest extends PaymentEngineTestCase
{
    public function test_parts_go_back_until_nothing_is_left_and_one_decision_is_sent_once(): void
    {
        $paid = $this->aPaidAttempt();

        $first = $this->refunds()->ask($this->asked($paid, '30.50', 'decision-1'));
        $again = $this->refunds()->ask($this->asked($paid, '30.50', 'decision-1'));

        self::assertSame([$first->id, RefundState::GIVEN_BACK], [$again->id, $again->state]);
        self::assertSame(1, $this->fake->provider->timesCalled('refund'));
        self::assertSame('69.5', $this->refunds()->left($paid));
        $this->refuses('this_is_more_than_what_is_left_to_give_back', $this->asked($paid, '69.51', 'decision-2'));
        $this->refuses('this_refund_was_asked_for_with_another_amount', $this->asked($paid, '10', 'decision-1'));
        $this->refuses('write_an_amount_above_zero', $this->asked($paid, '0', 'decision-3'));
        $this->refunds()->ask($this->asked($paid, '69.5', 'decision-4'));
        self::assertSame('0', $this->refunds()->left($paid));
        self::assertSame(2, $this->fake->provider->timesCalled('refund'));
    }

    public function test_what_waits_and_what_nobody_knows_is_not_free_to_be_given_again(): void
    {
        $paid = $this->aPaidAttempt();
        $this->fake->provider->refundsAre = RefundState::WAITING;
        $waits = $this->refunds()->ask($this->asked($paid, '40', 'one'));
        $this->fake->provider->losesTheNextAnswer = true;
        $lost = $this->refunds()->ask($this->asked($paid, '50', 'two'));

        self::assertSame([RefundState::WAITING, RefundState::UNKNOWN, '10'], [$waits->state, $lost->state, $this->refunds()->left($paid)]);
        self::assertSame(RefundState::UNKNOWN, $this->refunds()->ask($this->asked($paid, '50', 'two'))->state);
        self::assertSame(2, $this->fake->provider->timesCalled('refund'), 'What may have arrived is not sent again.');

        $this->fake->provider->refunds[$waits->id]['state'] = RefundState::GIVEN_BACK;
        $this->travel(2)->hours();
        app(FollowsAttempts::class)->follow();
        self::assertSame(RefundState::GIVEN_BACK, $waits->refresh()->state);

        $this->refunds()->say(refund: $lost, wasGivenBack: false, evidence: 'The list of the provider of 3 January', by: 9);
        self::assertSame('60', $this->refunds()->left($paid));
        $this->expectException(DomainException::class);
        $this->refunds()->say(refund: $lost, wasGivenBack: true, evidence: 'Another look', by: 9);
    }

    public function test_it_goes_back_through_the_account_that_took_it_after_that_account_was_stopped_and_replaced(): void
    {
        $paid = $this->aPaidAttempt(merchant: 'M-FIRST');
        $account = PaymentGatewayAccount::query()->findOrFail($paid->account_id);
        app(MerchantAccounts::class)->renewKeys(account: $account, secrets: [FakeConnector::SECRET => 'a-newer-made-up-key']);
        app(MerchantAccounts::class)->switch(account: $account->refresh(), on: false);
        $this->aMerchant(company: $account->legal_entity_id, merchant: 'M-SECOND');

        $refund = $this->refunds()->ask($this->asked($paid, '100', 'all of it'));

        self::assertSame(RefundState::GIVEN_BACK, $refund->state);
        self::assertSame('M-FIRST', $this->fake->provider->refunds[$refund->id]['merchant']);
    }

    public function test_money_nobody_proved_and_an_amount_the_provider_has_no_unit_for_are_not_given_back(): void
    {
        $this->aShopThatCollects();
        $this->refuses('only_money_that_was_collected_is_given_back', $this->asked($this->begun(), '10', 'one'));

        $this->expectException(AmountNotExact::class);
        $this->refunds()->ask($this->asked($this->aPaidAttempt(), '10.005', 'two'));
    }

    public function test_a_gateway_that_cannot_gives_back_by_hand_with_a_paper_and_that_counts_too(): void
    {
        $paid = $this->aPaidAttempt();
        $this->connectors($this->fake = new FakeConnector(['capabilities' => [PaymentCapability::START]], $this->fake->provider));

        $this->refuses('this_gateway_gives_money_back_on_its_own_site_only', $this->asked($paid, '10', 'one'));
        try {
            $this->refunds()->byHand(asked: $this->asked($paid, '10', 'one'), evidence: ' ');
            self::fail('It was written down with nothing to show for it.');
        } catch (DomainException) {
            self::assertSame(0, PaymentAttemptRefund::query()->count());
        }
        $this->refunds()->byHand(asked: $this->asked($paid, '10', 'one'), evidence: 'Transfer 77');

        self::assertSame('90', $this->refunds()->left($paid));
        self::assertSame(0, $this->fake->provider->timesCalled('refund'));
    }

    public function test_a_gateway_that_gives_back_the_whole_alone_is_not_asked_for_a_part(): void
    {
        $paid = $this->aPaidAttempt();
        $this->connectors($this->fake = new FakeConnector(['capabilities' => [PaymentCapability::START, PaymentCapability::REFUND]], $this->fake->provider));

        $this->refuses('this_gateway_gives_back_the_whole_payment_only', $this->asked($paid, '10', 'one'));
        self::assertSame(RefundState::GIVEN_BACK, $this->refunds()->ask($this->asked($paid, '100.00', 'two'))->state);
    }

    public function test_the_one_account_of_what_an_order_gave_back_knows_of_it(): void
    {
        $paid = $this->aPaidAttempt();
        $this->refunds()->ask(new RefundAsked(attempt: $paid, amount: '25', askedAs: 'desk-4', orderId: 12, refundRequestId: 4));

        $sent = WhatAnOrderGaveBack::sentThroughAGateway([$paid->payment_request_id])->sole();

        self::assertEquals([25, 12, 4], [$sent->amount, $sent->order_id, $sent->refund_request_id]);
    }

    private function aPaidAttempt(?string $merchant = null): PaymentAttempt
    {
        if (PaymentGatewayAccount::query()->doesntExist()) {
            $this->aShopThatCollects(merchant: $merchant);
        }
        $attempt = $this->begun();
        app(AsksTheProvider::class)->start(attemptId: $attempt->id, returnTo: 'https://shop.test/back', notifyAt: '');
        $this->fake->provider->collect($attempt->id);
        app(AsksTheProvider::class)->read(attemptId: $attempt->id);

        return $attempt->refresh();
    }

    private function begun(): PaymentAttempt
    {
        return $this->rowOf($this->anAttempt());
    }

    private function asked(PaymentAttempt $attempt, string $amount, string $as): RefundAsked
    {
        return new RefundAsked(attempt: $attempt, amount: $amount, askedAs: $as, by: 9);
    }

    private function refuses(string $why, RefundAsked $asked): void
    {
        try {
            $this->refunds()->ask($asked);
            self::fail("It was given back: $why");
        } catch (DomainException $refusal) {
            self::assertSame($why, $refusal->getMessage());
        }
    }

    private function refunds(): GivesMoneyBack
    {
        return app(GivesMoneyBack::class);
    }
}
