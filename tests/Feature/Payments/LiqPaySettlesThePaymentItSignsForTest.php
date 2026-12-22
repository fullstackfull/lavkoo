<?php

namespace Tests\Feature\Payments;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\PaymentRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * LiqPay posts what became of a payment as `data` under its `signature`, and answers the same when it is asked (D2-11).
 *
 * The browser may be back with nothing but the address the shop gave it, before the notification or after it, so LiqPay is asked then. The order id is the
 * payment's own id, which is what the question is asked by and what every answer states.
 */
class LiqPaySettlesThePaymentItSignsForTest extends GatewayTopUpTestCase
{
    protected const GATEWAY = 'liqpay';

    protected const CURRENCY = 'UAH';

    private const PRIVATE_KEY = 'the-private-key-of-the-test';

    protected const SETTINGS = ['public_key' => 'the-public-key-of-the-test', 'private_key' => self::PRIVATE_KEY];

    private const STATUS_API = 'https://www.liqpay.ua/api/request';

    /** What LiqPay calls the payment, which it writes as a number. */
    private const TRANSACTION = '2471234567';

    /** @return array<string, array{string}> LiqPay's samples sign with the first and its text names the second */
    public static function theDigestsLiqPaySignsWith(): array
    {
        return ['SHA1' => ['sha1'], 'SHA3-256' => ['sha3-256']];
    }

    #[DataProvider('theDigestsLiqPaySignsWith')]
    public function test_a_payment_liqpay_signs_for_is_settled_once(string $digest): void
    {
        $payment = $this->aWaitingTopUp();

        $this->assertShowsSuccess($this->notifies($payment, $this->aSignedAnswer($payment, digest: $digest)));

        $this->assertSettledOnceBy($payment, self::TRANSACTION);
        Http::assertNothingSent();
    }

    public function test_a_customer_who_is_back_before_the_notification_is_told_what_liqpay_answers(): void
    {
        $payment = $this->aWaitingTopUp();
        Http::fake([self::STATUS_API => Http::response($this->anAnswer($payment), 200)]);

        $this->assertShowsSuccess($this->comesBackTo($payment));

        $this->assertSettledOnceBy($payment, self::TRANSACTION);
        $sent = $this->whatWasSentTo(self::STATUS_API)->data();
        $this->assertSame(
            ['public_key' => 'the-public-key-of-the-test', 'action' => 'status', 'version' => '3', 'order_id' => $payment->id],
            json_decode(base64_decode($sent['data']), true),
        );
        $this->assertSame(base64_encode(hash('sha1', self::PRIVATE_KEY . $sent['data'] . self::PRIVATE_KEY, true)), $sent['signature']);
    }

    public function test_a_customer_who_is_back_after_the_notification_is_told_it_succeeded_and_nothing_is_asked(): void
    {
        $payment = $this->aWaitingTopUp();

        $this->notifies($payment, $this->aSignedAnswer($payment));
        $this->assertShowsSuccess($this->comesBackTo($payment));

        $this->assertSettledOnceBy($payment, self::TRANSACTION);
        Http::assertNothingSent();
    }

    /** The notification arrives while the customer's own return is waiting for LiqPay's answer. */
    public function test_a_notification_and_a_customer_who_arrive_together_give_one_settlement(): void
    {
        $payment = $this->aWaitingTopUp();
        $notified = null;
        Http::fake([self::STATUS_API => function () use ($payment, &$notified) {
            $notified = $this->notifies($payment, $this->aSignedAnswer($payment));

            return Http::response($this->anAnswer($payment), 200);
        }]);

        $this->assertShowsSuccess($this->comesBackTo($payment));

        $this->assertShowsSuccess($notified);
        $this->assertSettledOnceBy($payment, self::TRANSACTION);
    }

    public function test_the_same_notification_delivered_again_credits_nothing_more(): void
    {
        $payment = $this->aWaitingTopUp();

        $this->notifies($payment, $this->aSignedAnswer($payment));
        $this->assertShowsSuccess($this->notifies($payment, $this->aSignedAnswer($payment)));

        $this->assertSettledOnceBy($payment, self::TRANSACTION);
    }

    /** @return array<string, array{array<string, mixed>}> what LiqPay says about a payment of 100.00 hryvnias */
    public static function anotherSum(): array
    {
        return [
            'less' => [['amount' => 99.99]],
            'more' => [['amount' => 100.01]],
            'no amount' => [['amount' => null]],
            'another currency' => [['currency' => 'USD']],
            'no currency' => [['currency' => null]],
            'no payment of its own' => [['payment_id' => null]],
        ];
    }

    #[DataProvider('anotherSum')]
    public function test_an_answer_of_another_sum_neither_settles_the_payment_nor_fails_it(array $answered): void
    {
        $payment = $this->aWaitingTopUp();
        Http::fake([self::STATUS_API => Http::response($this->anAnswer($payment, $answered), 200)]);

        $this->assertShowsFailure($this->notifies($payment, $this->aSignedAnswer($payment, $answered)));
        $this->assertShowsFailure($this->comesBackTo($payment));

        $this->assertStillWaiting($payment);
        $this->assertNothingWasCredited();
    }

    /** @return array<string, array{string}> */
    public static function anOutcome(): array
    {
        return ['the money was taken' => ['success'], 'the money was not taken' => ['failure']];
    }

    #[DataProvider('anOutcome')]
    public function test_an_answer_about_another_payment_neither_settles_nor_fails_either_of_them(string $status): void
    {
        $payment = $this->aWaitingTopUp();
        $another = $this->aWaitingTopUp();

        $this->assertShowsFailure($this->notifies($payment, $this->aSignedAnswer($another, ['status' => $status])));

        $this->assertStillWaiting($payment);
        $this->assertStillWaiting($another);
    }

    /** A payment that was started before its id was its order id comes back with the second it was started in, which another one can share. */
    public function test_one_transaction_settles_one_payment_where_the_order_id_names_none(): void
    {
        $first = $this->aWaitingTopUp();
        $second = $this->aWaitingTopUp();
        $answer = $this->aSignedAnswer($first, ['order_id' => '1766412311']);

        $this->assertShowsSuccess($this->notifies($first, $answer));
        $this->assertShowsFailure($this->notifies($second, $answer));

        $this->assertSettledOnceBy($first, self::TRANSACTION);
        $this->assertStillWaiting($second);
    }

    /** @return array<string, array{string}> */
    public static function theWordsForMoneyItDidNotTake(): array
    {
        return ['refused' => ['failure'], 'not to be carried out' => ['error']];
    }

    #[DataProvider('theWordsForMoneyItDidNotTake')]
    public function test_a_refusal_in_liqpays_own_word_fails_the_payment(string $status): void
    {
        $payment = $this->aWaitingTopUp();

        $answer = $this->aSignedAnswer($payment, ['status' => $status, 'err_code' => '9851', 'err_description' => 'Declined']);
        $this->assertShowsFailure($this->notifies($payment, $answer));

        $this->assertRefusedOnce($payment);
    }

    /** A refusal carries no money to tell one payment from another by. */
    public function test_a_refusal_that_names_no_payment_fails_none(): void
    {
        $payment = $this->aWaitingTopUp();

        $this->assertShowsFailure($this->notifies($payment, $this->aSignedAnswer($payment, ['status' => 'failure', 'order_id' => '1766412311'])));

        $this->assertStillWaiting($payment);
    }

    /** @return array<string, array{string}> statuses LiqPay lists for a payment that is not over, or that it gave back afterwards */
    public static function aStatusThatDecidesNothing(): array
    {
        return array_map(static fn (string $status): array => [$status], [
            'in progress' => 'processing', 'waiting for the card holder' => '3ds_verify', 'under review' => 'wait_accept', 'on hold' => 'hold_wait',
            'waiting for cash' => 'cash_wait', 'given back' => 'reversed', 'no word at all' => '',
        ]);
    }

    #[DataProvider('aStatusThatDecidesNothing')]
    public function test_a_status_that_decides_nothing_neither_settles_nor_fails(string $status): void
    {
        $payment = $this->aWaitingTopUp();
        Log::spy();

        $this->assertShowsFailure($this->notifies($payment, $this->aSignedAnswer($payment, ['status' => $status])));
        $this->assertLeftOpenInTheLog($payment, reference: self::TRANSACTION, status: $status);

        Http::fake([self::STATUS_API => Http::response($this->anAnswer($payment, ['status' => $status]), 200)]);
        $this->assertShowsFailure($this->comesBackTo($payment));
        $this->assertStillWaiting($payment);
    }

    /** What the shop is tried with before it relies on LiqPay: a payment under its test keys, for this payment and at its amount like any other. */
    public function test_a_trial_payment_settles_while_the_operator_has_the_gateway_in_test_mode(): void
    {
        $payment = $this->aWaitingTopUp();
        $another = $this->aWaitingTopUp();

        $this->assertShowsFailure($this->notifies($payment, $this->aSignedAnswer($payment, ['status' => 'sandbox', 'amount' => 99.99])));
        $this->assertShowsFailure($this->notifies($another, $this->aSignedAnswer($payment, ['status' => 'sandbox'])));
        $this->assertShowsSuccess($this->notifies($payment, $this->aSignedAnswer($payment, ['status' => 'sandbox'])));

        $this->assertSettledOnceBy($payment, self::TRANSACTION);
        $this->assertStillWaiting($another);
    }

    /** A trial moves no money, so a shop that takes real payments is not paid by one. */
    public function test_a_trial_payment_settles_nothing_in_a_shop_that_takes_real_payments(): void
    {
        DB::table('addon_settings')->where('key_name', self::GATEWAY)->update(['mode' => 'live', 'live_values' => json_encode(self::SETTINGS)]);
        $payment = $this->aWaitingTopUp();
        Log::spy();

        $this->assertShowsFailure($this->notifies($payment, $this->aSignedAnswer($payment, ['status' => 'sandbox'])));

        $this->assertStillWaiting($payment);
        $this->assertLeftOpenInTheLog($payment, reference: self::TRANSACTION, status: 'sandbox');
        $this->assertShowsSuccess($this->notifies($payment, $this->aSignedAnswer($payment)));
    }

    public function test_a_signature_that_does_not_hold_is_left_in_the_log(): void
    {
        $payment = $this->aWaitingTopUp();
        Log::spy();

        $this->assertShowsFailure($this->notifies($payment, $this->aSignedAnswer($payment, key: 'the-private-key-of-another-shop')));

        $this->assertStillWaiting($payment);
        $this->assertSaidNotToHoldInTheLog($payment, reference: '');
    }

    #[DataProvider('noAnswerAtAll')]
    public function test_a_question_that_is_not_answered_decides_nothing(callable $answer): void
    {
        $payment = $this->aWaitingTopUp();
        Http::fake([self::STATUS_API => $answer()]);
        Log::spy();

        $this->assertShowsFailure($this->comesBackTo($payment));

        $this->assertStillWaiting($payment);
        $this->assertLeftOpenInTheLog($payment, reference: '', status: '');
    }

    /** LiqPay says "error" about an order it does not know as well, and then it says so of no order. */
    public function test_an_order_liqpay_does_not_know_is_no_refusal(): void
    {
        $payment = $this->aWaitingTopUp();
        Http::fake([self::STATUS_API => Http::response([
            'result' => 'error', 'status' => 'error', 'err_code' => 'payment_not_found', 'err_description' => 'Payment not found',
        ], 200)]);

        $this->assertShowsFailure($this->comesBackTo($payment));

        $this->assertStillWaiting($payment);
    }

    public function test_an_answer_that_liqpay_did_not_sign_neither_settles_nor_fails(): void
    {
        $payment = $this->aWaitingTopUp();
        $signed = $this->aSignedAnswer($payment);

        foreach ([
            'no signature' => ['data' => $signed['data']],
            'the signature of another key' => $this->aSignedAnswer($payment, key: 'the-private-key-of-another-shop'),
            'the signature of another answer' => array_replace($signed, ['signature' => $this->aSignedAnswer($payment, ['amount' => 1])['signature']]),
            'no data that can be read' => $this->signed('not an answer'),
        ] as $answer) {
            $this->assertShowsFailure($this->notifies($payment, $answer));
        }

        $this->assertStillWaiting($payment);
        Http::assertNothingSent();
    }

    /** What an address says of a payment is not LiqPay's word, so LiqPay is asked. */
    public function test_a_status_in_the_address_is_nobodys_word(): void
    {
        $payment = $this->aWaitingTopUp();
        Http::fake([self::STATUS_API => Http::response($this->anAnswer($payment, ['status' => 'processing']), 200)]);

        $this->assertShowsFailure($this->get('/payment/liqpay/callback?status=success&payment_id=' . $payment->id));

        $this->assertStillWaiting($payment);
    }

    /** Without the keys nothing can be signed, checked or asked. */
    public function test_a_shop_that_saved_no_keys_settles_nothing_and_starts_nothing(): void
    {
        $this->theOperatorSaved(settings: ['public_key' => '', 'private_key' => '']);
        $payment = $this->aWaitingTopUp();

        $this->from('/checkout')->get('/payment/liqpay/pay?payment_id=' . $payment->id)->assertRedirect('/checkout');
        $this->assertShowsFailure($this->notifies($payment, $this->aSignedAnswer($payment, key: '')));
        $this->assertShowsFailure($this->comesBackTo($payment));

        $this->assertStillWaiting($payment);
        Http::assertNothingSent();
    }

    public function test_a_return_that_names_no_payment_of_this_shop_is_answered_and_asks_nothing(): void
    {
        $payment = $this->aWaitingTopUp();
        DB::table('payment_requests')->delete();

        $this->assertShowsFailure($this->notifies($payment, $this->aSignedAnswer($payment)));
        $this->assertShowsFailure($this->comesBackTo($payment));
        $this->assertShowsFailure($this->get('/payment/liqpay/callback'));

        Http::assertNothingSent();
    }

    /** @return array<string, array{string}> where the shop sends a customer, and the address there was before it */
    public static function whereAPaymentStarts(): array
    {
        return ['the address the shop sends a customer to' => ['pay'], 'the one that was there before it' => ['payment']];
    }

    #[DataProvider('whereAPaymentStarts')]
    public function test_a_payment_is_started_at_its_amount_in_its_currency_and_under_its_id(string $address): void
    {
        $payment = $this->aWaitingTopUp(amount: 1010.456);

        $page = (string) $this->get("/payment/liqpay/{$address}?payment_id={$payment->id}")->assertOk()->getContent();

        preg_match('/name="data" value="([^"]+)".*name="signature" value="([^"]+)"/s', $page, $form);
        $started = json_decode(base64_decode($form[1]), true);
        $this->assertSame(1010.46, $started['amount'], 'the amount is not the payment\'s, in the two places the hryvnia has');
        $this->assertSame(['UAH', 'pay', '3'], [$started['currency'], $started['action'], $started['version']]);
        $this->assertSame($payment->id, $started['order_id'], 'LiqPay reports the order id back, so it has to say which payment the money is for');
        $this->assertStringEndsWith('/payment/liqpay/callback?payment_id=' . $payment->id, $started['server_url']);
        $this->assertStringEndsWith('/payment/liqpay/callback?payment_id=' . $payment->id, $started['result_url']);
        $this->assertSame($this->signature($form[1]), $form[2]);
        $this->assertStringContainsString('action="https://www.liqpay.ua/api/3/checkout"', $page);
        Http::assertNothingSent();
    }

    /** LiqPay's server has no page of the shop's to take a token from. Its signature is what says who is posting. */
    public function test_the_notification_is_let_in_without_a_token_of_the_shops(): void
    {
        $route = Route::getRoutes()->match(Request::create('/payment/liqpay/callback', 'POST'));

        $this->assertContains(VerifyCsrfToken::class, $route->excludedMiddleware());
    }

    /** @param array<string, string> $answer */
    private function notifies(PaymentRequest $payment, array $answer): TestResponse
    {
        return $this->posts('/payment/liqpay/callback?payment_id=' . $payment->id, $answer);
    }

    private function comesBackTo(PaymentRequest $payment): TestResponse
    {
        return $this->get('/payment/liqpay/callback?payment_id=' . $payment->id);
    }

    /**
     * What LiqPay says of a payment, in the fields and the types its documentation prints.
     *
     * @param array<string, mixed> $changes
     * @return array<string, mixed>
     */
    private function anAnswer(PaymentRequest $payment, array $changes = []): array
    {
        return array_replace([
            'result' => 'ok', 'payment_id' => (int) self::TRANSACTION, 'action' => 'pay', 'status' => 'success', 'version' => 3, 'type' => 'buy',
            'paytype' => 'card', 'public_key' => 'the-public-key-of-the-test', 'acq_id' => 414963, 'order_id' => $payment->id,
            'liqpay_order_id' => '9PYFBHHL1766412311000123', 'description' => 'Transaction ID: aBcDeF-512', 'sender_card_mask2' => '473118*97',
            'sender_card_bank' => 'pb', 'sender_card_type' => 'visa', 'sender_card_country' => 804, 'ip' => '203.0.113.7', 'amount' => 100, 'currency' => 'UAH',
            'sender_commission' => 0, 'receiver_commission' => 1.5, 'agent_commission' => 0, 'amount_debit' => 100, 'amount_credit' => 100,
            'commission_debit' => 0, 'commission_credit' => 1.5, 'currency_debit' => 'UAH', 'currency_credit' => 'UAH', 'sender_bonus' => 0, 'amount_bonus' => 0,
            'mpi_eci' => '7', 'is_3ds' => false, 'language' => 'en', 'create_date' => 1766412311000, 'end_date' => 1766412312000, 'transaction_id' => 2471234568,
        ], $changes);
    }

    /**
     * @param array<string, mixed> $changes
     * @return array{data: string, signature: string}
     */
    private function aSignedAnswer(PaymentRequest $payment, array $changes = [], string $key = self::PRIVATE_KEY, string $digest = 'sha1'): array
    {
        return $this->signed((string) json_encode($this->anAnswer($payment, $changes)), key: $key, digest: $digest);
    }

    /** @return array{data: string, signature: string} */
    private function signed(string $answer, string $key = self::PRIVATE_KEY, string $digest = 'sha1'): array
    {
        $data = base64_encode($answer);

        return ['data' => $data, 'signature' => $this->signature($data, key: $key, digest: $digest)];
    }

    private function signature(string $data, string $key = self::PRIVATE_KEY, string $digest = 'sha1'): string
    {
        return base64_encode(hash($digest, $key . $data . $key, true));
    }
}
