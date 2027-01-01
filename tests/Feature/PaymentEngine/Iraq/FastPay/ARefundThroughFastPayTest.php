<?php

namespace Tests\Feature\PaymentEngine\Iraq\FastPay;

use App\Enums\Payments\RefundState;
use App\Models\PaymentAttemptRefund;
use App\Services\Payments\Engine\Accounts\MerchantAccounts;
use App\Services\Payments\Engine\Attempts\GivesMoneyBack;
use App\Services\Payments\GatewayAccountSecrets;

/** Money given back through FastPay by the door of the engine. Against a simulator alone. */
final class ARefundThroughFastPayTest extends FastPayTestCase
{
    public function test_it_asks_whether_any_went_back_then_gives_back_to_the_wallet_it_came_from(): void
    {
        $paid = $this->paid();
        $this->provider->asked = [];
        $refund = $this->giveBack($paid, '25000');

        $this->assertSame([RefundState::GIVEN_BACK, 25000], [$refund->state, (int) $refund->units]);
        $this->assertSame(['refund/validation', 'validate', 'refund', 'refund/validation'], $this->provider->operations());
        $this->assertSame([
            'store_id' => 'STORE-1', 'store_password' => 'password-of-STORE-1', 'order_id' => $this->numberOf($paid),
            'amount' => 25000, 'refund_secret_key' => 'refund-secret-of-STORE-1', 'msisdn' => '+9647501234567',
        ], $this->provider->asked[2]['body']);
        $this->assertNothingPrivateWasKept('Mona', '9647501234567', 'password-of-', 'refund-secret-of-');
    }

    public function test_the_same_one_pressed_ten_times_is_sent_once(): void
    {
        $paid = $this->paid();
        for ($time = 1; $time <= 10; $time++) {
            $this->giveBack($paid, '25000');
        }

        $this->assertCount(1, array_keys($this->provider->operations(), 'refund'));
    }

    public function test_a_part_goes_back_and_a_second_part_is_left_to_a_person(): void
    {
        $paid = $this->paid();
        $this->assertSame(RefundState::GIVEN_BACK, $this->giveBack($paid, '5000', 'one')->state);
        $second = $this->giveBack($paid, '5000', 'two');

        $this->assertSame([RefundState::REFUSED, 'not_sent_one_refund_for_one_payment'], [$second->state, $second->said]);
        $this->assertSame('20000', app(GivesMoneyBack::class)->left(attempt: $this->rowOf($paid)));
        $this->assertCount(1, array_keys($this->provider->operations(), 'refund'));
    }

    public function test_one_whose_answer_was_lost_is_read_and_never_sent_again(): void
    {
        $paid = $this->paid();
        $this->provider->loseTheAnswerTo('refund');
        $refund = $this->giveBack($paid, '25000');
        $this->assertSame(RefundState::UNKNOWN, $refund->state);
        $this->assertSame('0', app(GivesMoneyBack::class)->left(attempt: $this->rowOf($paid)));

        $this->assertSame(RefundState::GIVEN_BACK, app(GivesMoneyBack::class)->read(refund: $refund)->state);
        $this->assertCount(1, array_keys($this->provider->operations(), 'refund'));
    }

    public function test_one_that_never_arrived_stays_unknown_until_a_person_says(): void
    {
        $paid = $this->paid();
        $this->provider->breakAt('refund');
        $refund = app(GivesMoneyBack::class)->read(refund: $this->giveBack($paid, '25000'));

        $this->assertSame([RefundState::UNKNOWN, 'not_given_back_yet'], [$refund->state, $refund->said]);
        $this->assertSame([], $this->provider->givenBack);
    }

    public function test_one_it_took_and_does_not_tell_as_done_waits(): void
    {
        $paid = $this->paid();
        $this->provider->tellsTheRefund = false;
        $refund = $this->giveBack($paid, '25000');
        $this->assertSame(RefundState::WAITING, $refund->state);

        $this->provider->tellsTheRefund = true;
        $this->assertSame(RefundState::GIVEN_BACK, app(GivesMoneyBack::class)->read(refund: $refund)->state);
    }

    public function test_what_was_given_back_in_its_panel_or_cannot_be_told_is_not_given_back_again(): void
    {
        $paid = $this->paid();
        $this->provider->givenBack[$this->numberOf($paid)] = 25000;
        $this->assertSame('not_sent_given_back_already', $this->giveBack($paid, '25000', 'one')->said);

        $this->provider->breakAt('refund/validation');
        $this->assertSame('not_sent_nobody_says_whether_it_was_given_back', $this->giveBack($paid, '25000', 'two')->said);
        $this->assertNotContains('refund', $this->provider->operations());
    }

    public function test_two_at_once_send_one_at_most(): void
    {
        $paid = $this->paid();
        $this->provider->meanwhile = fn (): PaymentAttemptRefund => $this->giveBack($paid, '5000', 'two');
        $this->giveBack($paid, '5000', 'one');

        $this->assertCount(1, array_keys($this->provider->operations(), 'refund'));
        $this->assertSame(5000, array_sum($this->provider->givenBack));
    }

    public function test_without_its_secret_or_with_a_wrong_one_nothing_goes_back(): void
    {
        $paid = $this->paid();
        $this->provider->store(id: 'STORE-1', password: 'password-of-STORE-1', refund: 'changed');
        $refused = $this->giveBack($paid, '25000', 'one');
        $this->assertSame([RefundState::REFUSED, 'refund_http_200_code_422'], [$refused->state, $refused->said]);

        app(GatewayAccountSecrets::class)->put(account: $this->account->refresh(), secrets: [], clear: ['refund_secret_key']);
        $this->assertSame('not_sent_refund_secret_missing', $this->giveBack($paid, '25000', 'two')->said);
        $this->assertSame([], $this->provider->givenBack);
    }

    public function test_after_the_shop_moved_to_another_account_it_goes_back_through_the_one_that_took_it(): void
    {
        $paid = $this->paid();
        app(MerchantAccounts::class)->switch(account: $this->account->refresh(), on: false);
        $this->aMerchant(company: $this->account->legal_entity_id, country: 'IQ', gateway: 'fastpay', merchant: 'STORE-8', secrets: $this->keysOf('STORE-8'));
        $this->provider->asked = [];

        $this->assertSame(RefundState::GIVEN_BACK, $this->giveBack($paid, '25000')->state);
        $this->assertSame(['STORE-1'], array_values(array_unique(array_column(array_column($this->provider->asked, 'body'), 'store_id'))));
    }
}
