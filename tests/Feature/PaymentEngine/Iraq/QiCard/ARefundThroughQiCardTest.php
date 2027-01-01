<?php

namespace Tests\Feature\PaymentEngine\Iraq\QiCard;

use App\Enums\Payments\RefundState;
use App\Services\Payments\Engine\Accounts\MerchantAccounts;
use App\Services\Payments\Engine\AmountNotExact;
use App\Services\Payments\Engine\Attempts\GivesMoneyBack;
use DomainException;
use PHPUnit\Framework\Attributes\DataProvider;

/** Money given back through Qi Card by the door of the engine. Against a simulator alone. */
final class ARefundThroughQiCardTest extends QiCardTestCase
{
    public function test_a_part_and_then_the_rest_and_not_more(): void
    {
        $paid = $this->paid();
        $part = $this->giveBack($paid, '10000', 'one');
        $asked = end($this->qi->asked);

        $this->assertSame([RefundState::GIVEN_BACK, 10000], [$part->state, (int) $part->units]);
        $this->assertSame(['requestId' => $part->id, 'amount' => 10000], $asked['body']);
        $this->assertSame('/api/v1/payment/' . $paid->providerReference . '/refund', $asked['path']);
        $this->assertSame(RefundState::GIVEN_BACK, $this->giveBack($paid, '15000', 'two')->state);
        $this->assertSame('0', $this->leftOf($paid));
        $this->assertNotContains('cancel', $this->qi->calls());

        $this->expectException(DomainException::class);
        $this->giveBack($paid, '1', 'three');
    }

    public function test_the_same_refund_pressed_ten_times_is_sent_once(): void
    {
        $paid = $this->paid();
        for ($time = 1; $time <= 10; $time++) {
            $this->giveBack($paid, '5000', 'the-same');
        }

        $this->assertSame(1, count(array_keys($this->qi->calls(), 'refund')));
        $this->assertSame('20000', $this->leftOf($paid));
    }

    #[DataProvider('whatNobodyKnowsTheEndOf')]
    public function test_what_waits_holds_its_money_and_a_person_closes_it(string $becomes, bool $isLost): void
    {
        $paid = $this->paid();
        $this->qi->refundsBecome = $becomes;
        $isLost ? $this->qi->loseTheAnswerTo('refund') : null;
        $refund = $this->giveBack($paid, '20000', 'one');
        $this->assertSame([RefundState::UNKNOWN, '5000'], [$refund->state, $this->leftOf($paid)]);

        $this->giveBack($paid, '20000', 'one');
        try {
            $this->giveBack($paid, '5001', 'two');
            $this->fail('More went back than is free.');
        } catch (DomainException $refused) {
            $this->assertSame('this_is_more_than_what_is_left_to_give_back', $refused->getMessage());
        }
        $this->assertSame(1, count(array_keys($this->qi->calls(), 'refund')));

        $closed = app(GivesMoneyBack::class)->say(refund: $refund, wasGivenBack: false, evidence: 'Seen in the cabinet of Qi Card', by: 1);
        $this->assertSame([RefundState::REFUSED, '25000'], [$closed->state, $this->leftOf($paid)]);
    }

    public static function whatNobodyKnowsTheEndOf(): array
    {
        return ['Qi Card works on it' => ['PROCESSING', false], 'the answer was lost' => ['SUCCESS', true]];
    }

    public function test_what_qi_card_refuses_is_free_again(): void
    {
        $paid = $this->paid();
        $this->qi->refusesWith = 18;
        $this->assertSame(RefundState::REFUSED, $this->giveBack($paid, '25000', 'one')->state);
        $this->qi->refundsBecome = 'FAILED';
        $this->assertSame(RefundState::REFUSED, $this->giveBack($paid, '25000', 'two')->state);
        $this->qi->refusesWith = 20;
        $this->assertSame(RefundState::UNKNOWN, $this->giveBack($paid, '25000', 'three')->state);
        $this->assertSame('0', $this->leftOf($paid));
    }

    public function test_a_refund_with_a_fraction_is_refused_before_it_is_asked(): void
    {
        $paid = $this->paid();
        try {
            $this->giveBack($paid, '100.5', 'one');
            $this->fail('A sum was sent that Qi Card does not take.');
        } catch (AmountNotExact) {
            $this->assertSame([false, '25000'], [in_array('refund', $this->qi->calls(), true), $this->leftOf($paid)]);
        }
    }

    public function test_after_the_market_moved_to_another_terminal_money_goes_back_through_the_one_that_took_it(): void
    {
        $paid = $this->paid();
        app(MerchantAccounts::class)->switch(account: $this->account->refresh(), on: false);
        $new = $this->aMerchant(company: $this->account->legal_entity_id, country: 'IQ', gateway: 'qi_card', merchant: 'T-9', secrets: $this->qi->terminal('T-9'));
        $this->anAssignment(account: $new, market: 'IQ', company: $this->account->legal_entity_id, currency: 'IQD');
        $this->assertSame($new->id, $this->started()->route->accountId);

        $this->assertSame(RefundState::GIVEN_BACK, $this->giveBack($paid, '25000', 'one')->state);
        $this->assertSame('T-1', end($this->qi->asked)['terminal']);
    }
}
