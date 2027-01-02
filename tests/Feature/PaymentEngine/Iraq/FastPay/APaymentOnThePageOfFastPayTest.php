<?php

namespace Tests\Feature\PaymentEngine\Iraq\FastPay;

use App\Enums\Payments\AttemptRaised;
use App\Enums\Payments\PaymentState;
use App\Models\PaymentAttempt;
use App\Models\PaymentGatewayAccount;
use App\Services\Payments\Engine\Accounts\MerchantAccounts;
use App\Services\Payments\Engine\AmountNotExact;
use App\Services\Payments\Engine\Contracts\OpensAccounts;
use App\Services\Payments\Iraq\FastPay\FastPayConnector;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Payments\FakeConnector;
use Tests\Support\Payments\SimulatedFastPay;
use Throwable;

/** A payment through FastPay by the real engine: begun by the server, paid on its page, told of, validated and settled. Against a simulator alone. */
final class APaymentOnThePageOfFastPayTest extends FastPayTestCase
{
    public function test_it_is_begun_by_the_server_in_whole_dinars_and_the_customer_is_sent_to_the_page(): void
    {
        $attempt = $this->begins($this->aPayment());
        $order = $this->numberOf($attempt);
        $this->opensThePage($attempt)->assertRedirect('https://staging-pgw.fast-pay.iq/pay?token=made-up-' . $order);

        $asked = $this->provider->asked[0];
        $this->assertSame(['staging-api.fast-pay.iq', 'initiation'], [$asked['host'], $asked['what']]);
        $this->assertSame([25000, 'IQD', $order], [$asked['body']['bill_amount'], $asked['body']['currency'], $asked['body']['order_id']]);
        $this->assertEquals([['name' => $attempt->id, 'qty' => 1, 'unit_price' => 25000, 'sub_total' => 25000]], json_decode($asked['body']['cart'], true));
        $this->assertStringContainsString($this->account->webhook_path_token, $asked['body']['callback_url']);
        $this->assertStringNotContainsString('Mona', json_encode($asked['body']));
        $this->assertStands(PaymentState::WAITING, $attempt);
    }

    public function test_opened_ten_times_it_leads_to_the_same_page_and_begins_no_other(): void
    {
        $attempt = $this->onThePage();
        for ($time = 1; $time <= 10; $time++) {
            $this->opensThePage($attempt)->assertRedirect('https://staging-pgw.fast-pay.iq/pay?token=made-up-' . $this->numberOf($attempt));
        }

        $this->assertCount(1, array_keys($this->provider->operations(), 'initiation'));
    }

    public function test_it_is_settled_once_by_what_the_validation_says_though_it_is_told_ten_times_in_either_form(): void
    {
        $attempt = $this->onThePage();
        $transaction = $this->provider->pay($this->numberOf($attempt));
        for ($time = 1; $time <= 10; $time++) {
            $this->isTold($this->provider->notification($this->numberOf($attempt)), asAForm: $time % 2 === 0)->assertOk();
        }
        $this->comesBack($attempt)->assertRedirectContains('payment-success');

        $this->assertSettledOnce($attempt, $transaction);
        $this->assertNothingPrivateWasKept('Mona', '9647501234567', 'password-of-', 'refund-secret-of-');
    }

    public function test_a_customer_who_never_comes_back_has_paid_when_fastpay_tells_late(): void
    {
        $attempt = $this->onThePage();
        $transaction = $this->provider->pay($this->numberOf($attempt));
        $this->travel(3)->hours();
        $this->isTold($this->provider->notification($this->numberOf($attempt)))->assertOk();

        $this->assertSettledOnce($attempt, $transaction);
    }

    public function test_that_nothing_was_told_or_paid_yet_is_no_refusal(): void
    {
        $attempt = $this->onThePage();
        $this->comesBack($attempt);
        $this->comesBack($attempt);
        $this->assertStands(PaymentState::WAITING, $attempt);

        $transaction = $this->provider->pay($this->numberOf($attempt));
        $this->comesBack($attempt);
        $this->assertSettledOnce($attempt, $transaction);
    }

    public function test_a_forged_notification_settles_nothing(): void
    {
        $attempt = $this->onThePage();
        $this->isTold($this->provider->notification($this->numberOf($attempt), as: ['gw_transaction_id' => 'FP-FORGED', 'received_amount' => '25000.00']))->assertOk();
        $this->isTold(['status' => 'Success'])->assertUnauthorized();
        $this->isTold(['merchant_order_id' => [$this->numberOf($attempt)]])->assertUnauthorized();
        $this->postJson(route('payments.notify', ['gateway' => 'fastpay', 'account' => 'not-the-word-of-an-account']), $this->provider->notification($this->numberOf($attempt)));

        $this->assertStands(PaymentState::WAITING, $attempt);
    }

    public function test_a_notification_at_the_address_of_another_account_moves_nothing(): void
    {
        $another = $this->aShopWithFastPay(store: 'STORE-2', market: 'KW');
        $attempt = $this->onThePage();
        $this->provider->pay($this->numberOf($attempt));
        $asked = count($this->provider->asked);

        $this->isTold($this->provider->notification($this->numberOf($attempt)), at: $another)->assertOk();

        $this->assertStands(PaymentState::WAITING, $attempt);
        $this->assertCount($asked, $this->provider->asked);
    }

    /** @param array<string, mixed> $as */
    #[DataProvider('whatDiffers')]
    public function test_what_differs_from_the_order_is_not_settled(array $as, PaymentState $state, ?AttemptRaised $raised): void
    {
        $attempt = $this->onThePage();
        $this->provider->pay($this->numberOf($attempt), $as);
        $this->isTold($this->provider->notification($this->numberOf($attempt), as: ['merchant_order_id' => $this->numberOf($attempt)]))->assertOk();

        $this->assertStands($state, $attempt, $raised);
    }

    public static function whatDiffers(): array
    {
        return [
            'less' => [['received_amount' => '250.00'], PaymentState::IN_REVIEW, AttemptRaised::ANOTHER_AMOUNT],
            'a thousand times as much' => [['received_amount' => '25000000.00'], PaymentState::IN_REVIEW, AttemptRaised::ANOTHER_AMOUNT],
            'a fraction more' => [['received_amount' => '25000.50'], PaymentState::IN_REVIEW, AttemptRaised::AMOUNT_NOT_TOLD],
            'no amount' => [['received_amount' => null], PaymentState::IN_REVIEW, AttemptRaised::AMOUNT_NOT_TOLD],
            'another currency' => [['currency' => 'USD'], PaymentState::IN_REVIEW, AttemptRaised::ANOTHER_CURRENCY],
            'another order' => [['merchant_order_id' => str_repeat('a', 32)], PaymentState::WAITING, null],
            'declined' => [['status' => 'Declined'], PaymentState::FAILED, null],
            'expired' => [['status' => 'EXPIRED'], PaymentState::EXPIRED, null],
            'a word nobody published' => [['status' => 'Pending'], PaymentState::WAITING, null],
        ];
    }

    public function test_a_payment_that_was_declined_and_then_paid_on_the_same_page_settles_once(): void
    {
        $attempt = $this->onThePage();
        $this->provider->pay($this->numberOf($attempt), ['status' => 'Declined']);
        $this->comesBack($attempt);
        $this->assertStands(PaymentState::FAILED, $attempt, null);

        $transaction = $this->provider->pay($this->numberOf($attempt));
        $this->isTold($this->provider->notification($this->numberOf($attempt)))->assertOk();

        $this->assertSettledOnce($attempt, $transaction);
    }

    public function test_the_same_amount_written_another_way_is_the_same_amount(): void
    {
        foreach (['25000', '25000.0', 25000, '25000.000'] as $written) {
            $attempt = $this->onThePage();
            $transaction = $this->provider->pay($this->numberOf($attempt), ['received_amount' => $written]);
            $this->comesBack($attempt);
            $this->assertSettledOnce($attempt, $transaction);
        }
    }

    public function test_a_fraction_of_a_dinar_is_refused_before_anything_is_asked_and_never_rounded(): void
    {
        try {
            $this->onThePage(amount: 25000.5);
            $this->fail('A payment was begun of an amount FastPay cannot take.');
        } catch (Throwable $refused) {
            $this->assertNotSame('', $refused->getMessage());
        }
        $this->assertSame([], $this->provider->asked);
        $this->assertSame(0, PaymentAttempt::query()->count());

        $this->assertSame(25000, app(FastPayConnector::class)->amount(amount: '25000.00', currency: 'IQD')->units);
        $this->expectException(AmountNotExact::class);
        app(FastPayConnector::class)->amount(amount: '25000', currency: 'USD');
    }

    public function test_what_fastpay_refuses_has_failed_and_another_may_be_begun(): void
    {
        $order = $this->anOrderOf('IQ', $this->account->legal_entity_id, 25000);
        $this->provider->store(id: 'STORE-1', password: 'changed', refund: 'changed');
        $refused = $this->onThePage(order: $order);
        $this->assertStands(PaymentState::FAILED, $refused);

        $this->keysOf('STORE-1');
        $this->assertStands(PaymentState::WAITING, $this->onThePage(order: $order));
    }

    public function test_a_start_whose_answer_was_lost_is_asked_about_and_opens_no_other_meanwhile(): void
    {
        $this->connectors(app(FastPayConnector::class), new FakeConnector());
        $company = (int) $this->account->legal_entity_id;
        $this->anAssignment(account: $this->aMerchant(company: $company, country: 'IQ'), market: 'IQ', company: $company, currency: 'IQD');
        $this->isOffered(market: 'IQ');
        $order = $this->anOrderOf('IQ', $company, 25000);
        $this->provider->loseTheAnswerTo('initiation');
        $lost = $this->onThePage(order: $order);
        $this->assertStands(PaymentState::UNKNOWN, $lost);

        $this->provider->breakAt('validate');
        $this->assertIsStillDecided($this->aPaymentFor(currency: 'IQD', amount: 25000, order: $order));

        // Its page was told to nobody and FastPay has no money under it, so it is over and another may be begun.
        $this->comesBack($lost);
        $this->assertStands(PaymentState::FAILED, $lost);
        $this->assertSame('page_reached_nobody', $this->saidLast($lost));
        $this->begins($this->aPaymentFor(currency: 'IQD', amount: 25000, order: $order));
        $this->assertCount(1, array_keys($this->provider->operations(), 'initiation'));
    }

    public function test_money_named_after_a_lost_start_still_settles(): void
    {
        $this->provider->loseTheAnswerTo('initiation');
        $lost = $this->onThePage();
        $transaction = $this->provider->pay($this->numberOf($lost));
        $this->comesBack($lost);

        $this->assertSettledOnce($lost, $transaction);
    }

    public function test_a_broken_server_or_a_wrong_address_says_nothing_of_the_money(): void
    {
        $attempt = $this->onThePage();
        $this->provider->breakAt('validate');
        $this->comesBack($attempt);

        $this->assertStands(PaymentState::WAITING, $attempt);
        $this->assertSame('validate_http_502', $this->saidLast($attempt));
    }

    public function test_two_presses_at_once_begin_one(): void
    {
        $order = $this->anOrderOf('IQ', $this->account->legal_entity_id, 25000);
        $first = $this->begins($this->aPayment(order: $order));
        $second = $this->begins($this->aPayment(order: $order));
        $this->provider->meanwhile = function () use ($first, $second): void {
            $this->opensThePage($second);
            $this->opensThePage($first);
        };
        $this->opensThePage($first);

        $this->assertSame(['initiation'], $this->provider->operations());
    }

    public function test_a_page_that_is_not_theirs_gets_no_customer(): void
    {
        foreach (['https://fast-pay.iq.example.test/pay', 'http://pgw.fast-pay.iq/pay', 'https://user@pgw.fast-pay.iq/pay', 'https://notfast-pay.iq/pay', ''] as $page) {
            $this->provider->page = $page;
            $attempt = $this->onThePage();
            $this->assertStands(PaymentState::UNKNOWN, $attempt);
            $this->assertStringNotContainsString('example.test', json_encode($attempt->kept));
        }
    }

    /** @param array<string, string> $instead */
    #[DataProvider('accountsThatCannotBeAsked')]
    public function test_nothing_is_sent_with_an_account_that_contradicts_itself(array $instead, string $why): void
    {
        $account = $this->aShopWithFastPay(instead: $instead, store: 'STORE-2', market: 'KW');
        $attempt = $this->onThePage(market: 'KW');

        $this->assertStands(PaymentState::FAILED, $attempt);
        $this->assertSame('not_sent_' . $why, $this->saidLast($attempt));
        $this->assertSame([], $this->provider->asked);
        $check = app(FastPayConnector::class)->check(account: app(OpensAccounts::class)->ofAttempt(attempt: $attempt));
        $this->assertSame([false, false, 'fastpay_check_' . $why], [$check->asked, $check->passed, $check->words]);
        $this->assertNotNull($account->id);
    }

    public static function accountsThatCannotBeAsked(): array
    {
        return [
            'another store' => [['store_id' => 'STORE-9'], 'another_merchant'],
            'a look-alike address' => [['api_url' => 'https://staging-api.fast-pay.iq.example.test'], 'address_is_not_theirs'],
            'plain http' => [['api_url' => 'http://staging-api.fast-pay.iq'], 'address_is_not_theirs'],
            'the live address for trying' => [['api_url' => SimulatedFastPay::LIVE_ADDRESS], 'address_of_another_environment'],
        ];
    }

    public function test_the_check_makes_nothing_and_says_what_it_proved(): void
    {
        $opens = app(OpensAccounts::class);
        $account = $opens->ofAttempt(attempt: $this->begins($this->aPayment()));
        $check = app(FastPayConnector::class)->check(account: $account);
        $this->assertSame([true, true, 'STORE-1'], [$check->asked, $check->passed, $check->externalMerchant]);
        $this->assertSame(['validate'], $this->provider->operations());

        $this->provider->store(id: 'STORE-1', password: 'changed', refund: 'changed');
        $this->assertSame('fastpay_check_keys_refused', app(FastPayConnector::class)->check(account: $account)->words);
        $this->provider->breakAt('validate');
        $this->assertSame('fastpay_check_no_answer', app(FastPayConnector::class)->check(account: $account)->words);
    }

    public function test_off_it_is_offered_to_nobody_and_nothing_is_asked(): void
    {
        $here = $this->aContext('IQ', (int) $this->account->legal_entity_id, 'IQD', amount: '25000', gateway: 'fastpay');
        $this->assertSame(['fastpay'], $this->offered($this->decide($here)));

        app(MerchantAccounts::class)->switch(account: $this->account->refresh(), on: false);
        $this->assertSame([], $this->offered($this->decide($here)));
        $this->assertSame([], $this->offered($this->decide($this->aContext('AE', $this->aCompanyIn('AE'), 'AED', gateway: 'fastpay'))));
        $this->assertSame(0, PaymentGatewayAccount::query()->where('gateway', 'fastpay')->where('storefront_country', 'SA')->count());
        $this->assertSame([], $this->provider->asked);
    }
}
