<?php

namespace Tests\Feature\PaymentEngine\Kashier;

use App\Enums\Payments\PaymentMethodKind;
use App\Enums\Payments\RefundState;
use App\Models\PaymentAttemptRefund;
use App\Services\Payments\Engine\Accounts\MerchantAccounts;
use App\Services\Payments\Engine\Attempts\GivesMoneyBack;
use App\Services\Payments\Engine\Attempts\RefundAsked;
use App\Services\Payments\Engine\Contracts\OpensAccounts;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ChosenWay;
use App\Services\Payments\Kashier\KashierConnector;
use App\Services\Payments\Kashier\KashierMoney;
use DomainException;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;

/** Money given back through Kashier by the door of the engine. Against a simulator alone. */
final class ARefundThroughKashierTest extends KashierTestCase
{
    public function test_a_card_gives_back_a_part_and_then_the_rest_and_not_more(): void
    {
        $paid = $this->paidBy(PaymentMethodKind::CARD);
        $part = $this->giveBack($paid, '25.50', 'one');
        $this->assertSame([RefundState::GIVEN_BACK, 2550], [$part->state, (int) $part->units]);
        $asked = end($this->provider->asked);
        Http::assertSentCount(count($this->provider->asked));
        $this->assertSame(['PUT', 'test-fep.kashier.io', '/v3/orders/' . $paid->providerReference], [$asked['method'], $asked['host'], $asked['path']]);
        $this->assertSame(['apiOperation' => 'REFUND', 'transaction' => ['amount' => 25.5]], $asked['body']);

        // One page of the documentation calls the order so after this, another does not know the word.
        $this->provider->change($paid->providerReference, ['status' => 'PARTIALLY_REFUNDED']);
        $this->assertSame(RefundState::GIVEN_BACK, $this->giveBack($paid, '100', 'two')->state);
        $this->expectException(DomainException::class);
        $this->giveBack($paid, '1', 'three');
    }

    public function test_what_a_person_wrote_of_a_refund_is_kept_here_and_not_sent_to_the_gateway(): void
    {
        $paid = $this->paidBy(PaymentMethodKind::CARD);
        $refund = app(GivesMoneyBack::class)->ask(new RefundAsked(attempt: $this->rowOf($paid), amount: '10', askedAs: 'one', reason: 'Sara Example called from 0100 000 0000'));

        $this->assertSame('Sara Example called from 0100 000 0000', $refund->refresh()->reason);
        $this->assertSame(['apiOperation' => 'REFUND', 'transaction' => ['amount' => 10]], end($this->provider->asked)['body']);
    }

    public function test_the_same_refund_pressed_ten_times_is_sent_once(): void
    {
        $paid = $this->paidBy(PaymentMethodKind::CARD);
        for ($time = 1; $time <= 10; $time++) {
            $this->giveBack($paid, '10', 'the-same');
        }

        $this->assertSame(1, count(array_keys($this->provider->operations(), 'REFUND')));
    }

    public function test_instapay_gives_back_the_whole_and_a_part_is_refused_and_not_made_whole(): void
    {
        $paid = $this->paidBy(PaymentMethodKind::INSTAPAY);
        try {
            $this->giveBack($paid, '25', 'one');
            $this->fail('A part was given back where nobody says that it can be.');
        } catch (DomainException $refused) {
            $this->assertSame('this_gateway_gives_back_the_whole_payment_only', $refused->getMessage());
        }
        $this->assertNotContains('REFUND', $this->provider->operations());

        $this->assertSame(RefundState::GIVEN_BACK, $this->giveBack($paid, '125.50', 'two')->state);
    }

    #[DataProvider('waysNobodySaysCanGiveBack')]
    public function test_money_of_a_way_without_a_document_for_it_is_not_asked_back_from_kashier(ChosenWay $way): void
    {
        $paid = $this->paidBy($way);
        try {
            $this->giveBack($paid, '125.50', 'one');
            $this->fail('A refund was sent that no page of Kashier describes.');
        } catch (DomainException) {
            $this->assertSame('125.5', app(GivesMoneyBack::class)->left(attempt: $this->rowOf($paid)));
        }

        $account = app(OpensAccounts::class)->ofAttempt(attempt: $paid);
        $answer = app(KashierConnector::class)->refund(account: $account, attempt: $paid, amount: KashierMoney::of(amount: '125.50', currency: 'EGP'), idempotencyKey: 'one');
        $this->assertSame([RefundState::REFUSED, 'not_sent_a_refund_of_this_way_needs_the_contract'], [$answer->state, $answer->said]);
        $this->assertNotContains('REFUND', $this->provider->operations());
    }

    public static function waysNobodySaysCanGiveBack(): array
    {
        return [
            'a wallet' => [new ChosenWay(kind: PaymentMethodKind::MOBILE_WALLET)],
            'Basata' => [new ChosenWay(kind: PaymentMethodKind::PAY_CODE, programme: 'basata')],
            'a bank in instalments' => [new ChosenWay(kind: PaymentMethodKind::BANK_INSTALMENTS, programme: 'qnb')],
            'a lender' => [new ChosenWay(kind: PaymentMethodKind::PAY_LATER, programme: 'valu')],
        ];
    }

    public function test_a_refund_whose_answer_was_lost_is_not_sent_again_and_holds_its_money(): void
    {
        $paid = $this->paidBy(PaymentMethodKind::CARD);
        $this->provider->loseTheAnswerTo('REFUND');
        $this->assertSame(RefundState::UNKNOWN, $this->giveBack($paid, '100', 'one')->state);
        $this->giveBack($paid, '100', 'one');

        $this->assertSame(1, count(array_keys($this->provider->operations(), 'REFUND')));
        $this->assertSame('25.5', app(GivesMoneyBack::class)->left(attempt: $this->rowOf($paid)));
    }

    public function test_what_kashier_refuses_is_free_to_be_given_again_and_what_it_works_on_is_not(): void
    {
        $paid = $this->paidBy(PaymentMethodKind::CARD);
        $this->provider->refusesWith = '20307';
        $this->assertSame(RefundState::REFUSED, $this->giveBack($paid, '125.50', 'one')->state);
        $this->provider->refusesWith = '20308';
        $this->assertSame(RefundState::WAITING, $this->giveBack($paid, '125.50', 'two')->state);
        $this->assertSame('0', app(GivesMoneyBack::class)->left(attempt: $this->rowOf($paid)));
    }

    public function test_after_the_shop_moved_to_another_account_money_goes_back_through_the_one_that_took_it(): void
    {
        $paid = $this->paidBy(PaymentMethodKind::CARD);
        app(MerchantAccounts::class)->switch(account: $this->account->refresh(), on: false);
        $keys = $this->keysOfKashier(merchant: 'MID-8-8');
        $this->provider->merchant(id: 'MID-8-8', secret: $keys['secret_key'], payment: $keys['payment_api_key']);
        $this->aMerchant(company: $this->account->legal_entity_id, country: 'EG', gateway: 'kashier', merchant: 'MID-8-8', secrets: $keys);

        $this->assertSame(RefundState::GIVEN_BACK, $this->giveBack($paid, '125.50', 'one')->state);
        $this->assertSame('ksk_test_MID-1-1', end($this->provider->asked)['headers']['authorization']);
    }

    private function paidBy(ChosenWay|PaymentMethodKind $way): Attempt
    {
        $attempt = $this->started($this->aKashierAttempt($way));
        $order = $this->provider->pay($attempt->id);
        $this->isTold($this->provider->notification($order))->assertOk();
        $this->assertSettledOnce($attempt, $order);

        return $this->rowOf($attempt)->toAttempt();
    }

    private function giveBack(Attempt $paid, string $amount, string $askedAs): PaymentAttemptRefund
    {
        return app(GivesMoneyBack::class)->ask(new RefundAsked(attempt: $this->rowOf($paid), amount: $amount, askedAs: $askedAs));
    }
}
