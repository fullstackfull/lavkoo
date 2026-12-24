<?php

namespace Tests\Feature\Payments;

use App\Models\PaymentRequest;
use Illuminate\Http\Client\Request as SentRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * bKash takes the money when the shop tells it to execute a payment, and its answer to that states what it took and for which invoice (D2-11).
 *
 * It executes a payment once. An answer that was lost, or that went to another copy of the page, is asked for again from the call that says what became of
 * the payment. The invoice number is the payment's own id and something new for every attempt.
 */
class BkashSettlesThePaymentOfItsInvoiceTest extends GatewayTopUpTestCase
{
    protected const GATEWAY = 'bkash';

    protected const CURRENCY = 'BDT';

    protected const SETTINGS = [
        'app_key' => 'the-app-key-of-the-test', 'app_secret' => 'the-app-secret-of-the-test', 'username' => 'the-user-of-the-test',
        'password' => 'the-password-of-the-test',
    ];

    private const API = 'https://tokenized.sandbox.bka.sh/v1.2.0-beta/tokenized/checkout';

    private const GRANT = self::API . '/token/grant';

    private const CREATE = self::API . '/create';

    private const EXECUTE = self::API . '/execute';

    private const STATUS = self::API . '/payment/status';

    private const TOKEN = 'the-token-bkash-grants-to-the-test';

    /** What bKash calls the payment while the customer is on its page, and the transaction it became. */
    private const PAYMENT = 'TR0011ON1766412311234';

    private const TRANSACTION = 'BLM80QFYM1';

    public function test_a_payment_bkash_executes_is_settled_once_by_its_own_transaction(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->bkashAnswers([self::EXECUTE => Http::response($this->anExecution($payment), 200)]);

        $this->assertShowsSuccess($this->returnsTo($payment));

        $this->assertSettledOnceBy($payment, self::TRANSACTION);
        $executed = $this->whatWasSentTo(self::EXECUTE);
        $this->assertSame(['paymentID' => self::PAYMENT], $executed->data());
        $this->assertSame([[self::TOKEN], ['the-app-key-of-the-test']], [$executed->header('Authorization'), $executed->header('X-APP-Key')]);
    }

    /** @return array<string, array{callable}> what comes back from an execution whose answer never reached this page */
    public static function anExecutionWhoseAnswerWasLost(): array
    {
        $says = static fn (array $answer): array => [static fn (): mixed => Http::response($answer, 200)];

        return self::noAnswerAtAll() + [
            'it was executed before' => $says(['statusCode' => '2062', 'statusMessage' => 'The payment has already been completed']),
            'an error of bKash\'s own' => $says(['statusCode' => '503', 'statusMessage' => 'System is undergoing maintenance']),
            'the execution is under way' => $says(['statusCode' => '0000', 'transactionStatus' => 'Initiated']),
        ];
    }

    #[DataProvider('anExecutionWhoseAnswerWasLost')]
    public function test_an_execution_whose_answer_was_lost_is_asked_about_and_settled(callable $lost): void
    {
        $payment = $this->aWaitingTopUp();
        $this->bkashAnswers([self::EXECUTE => $lost(), self::STATUS => Http::response($this->aStatus($payment), 200)]);

        $this->assertShowsSuccess($this->returnsTo($payment));

        $this->assertSettledOnceBy($payment, self::TRANSACTION);
        $this->assertSame(['paymentID' => self::PAYMENT], $this->whatWasSentTo(self::STATUS)->data());
    }

    #[DataProvider('noAnswerAtAll')]
    public function test_a_payment_bkash_says_nothing_about_is_left_waiting(callable $answer): void
    {
        $payment = $this->aWaitingTopUp();
        $this->bkashAnswers([self::EXECUTE => $answer(), self::STATUS => $answer()]);
        Log::spy();

        $this->assertShowsFailure($this->returnsTo($payment));

        $this->assertLeftOpenInTheLog($payment, reference: self::PAYMENT, status: '');
        $this->assertStillWaiting($payment);
        $this->assertNothingWasCredited();
    }

    /** @return array<string, array{array<string, mixed>}> what bKash says of a payment of 100 taka */
    public static function anotherSum(): array
    {
        return [
            'less' => [['amount' => '99.99']],
            'more' => [['amount' => '100.01']],
            'no amount' => [['amount' => '']],
            'another currency' => [['currency' => 'USD']],
            'no currency' => [['currency' => '']],
            'no transaction' => [['trxID' => '']],
        ];
    }

    #[DataProvider('anotherSum')]
    public function test_an_answer_of_another_sum_neither_settles_the_payment_nor_fails_it(array $answered): void
    {
        $payment = $this->aWaitingTopUp();
        $this->bkashAnswers([self::EXECUTE => Http::response($this->anExecution($payment, $answered), 200)]);

        $this->assertShowsFailure($this->returnsTo($payment));

        $this->assertStillWaiting($payment);
        $this->assertNothingWasCredited();
    }

    public function test_an_invoice_of_another_payment_settles_neither_of_them(): void
    {
        $payment = $this->aWaitingTopUp();
        $another = $this->aWaitingTopUp();
        $this->bkashAnswers([self::EXECUTE => Http::response($this->anExecution($another), 200)]);

        $this->assertShowsFailure($this->returnsTo($payment));

        $this->assertStillWaiting($payment);
        $this->assertStillWaiting($another);
    }

    /** A payment that was started before its id was its invoice comes back with a random word. */
    public function test_one_transaction_settles_one_payment_where_the_invoice_names_none(): void
    {
        $first = $this->aWaitingTopUp();
        $second = $this->aWaitingTopUp();
        $this->bkashAnswers([
            self::EXECUTE => Http::response($this->anExecution($first, ['merchantInvoiceNumber' => 'invoice_aBcDeFgHiJkLmNo']), 200),
        ]);

        $this->assertShowsSuccess($this->returnsTo($first));
        $this->assertShowsFailure($this->returnsTo($second));

        $this->assertSettledOnceBy($first, self::TRANSACTION);
        $this->assertStillWaiting($second);
    }

    /** @return array<string, array{string, string}> */
    public static function theWordsForMoneyItDidNotTake(): array
    {
        return [
            'too little in the wallet' => ['2023', 'Insufficient Balance'],
            'a wallet that is barred' => ['2037', 'Payer Account Barred'],
        ];
    }

    #[DataProvider('theWordsForMoneyItDidNotTake')]
    public function test_a_refusal_in_bkashs_own_word_fails_the_payment(string $code, string $message): void
    {
        $payment = $this->aWaitingTopUp();
        $this->bkashAnswers([
            self::EXECUTE => Http::response(['statusCode' => $code, 'statusMessage' => $message], 200),
            self::STATUS => Http::response($this->aStatus($payment, ['transactionStatus' => 'Initiated', 'trxID' => '']), 200),
        ]);

        $this->assertShowsFailure($this->returnsTo($payment));

        $this->assertRefusedOnce($payment);
    }

    /** bKash says why it took nothing and not of whom, and the second answer says of whom. */
    public function test_a_refusal_that_is_another_payments_or_nobodys_fails_nothing(): void
    {
        $payment = $this->aWaitingTopUp();
        $another = $this->aWaitingTopUp();
        $refused = Http::response(['statusCode' => '2023', 'statusMessage' => 'Insufficient Balance'], 200);
        $asked = [Http::response($this->aStatus($another, ['transactionStatus' => 'Initiated']), 200), Http::response('', 200)];
        $this->bkashAnswers([self::EXECUTE => $refused, self::STATUS => static function () use (&$asked): mixed {
            return array_shift($asked);
        }]);

        $this->assertShowsFailure($this->returnsTo($payment));
        $this->assertShowsFailure($this->returnsTo($payment));

        $this->assertStillWaiting($payment);
        $this->assertStillWaiting($another);
    }

    /** @return array<string, array{string}> */
    public static function aCodeThatIsNoRefusal(): array
    {
        return ['the PIN was entered wrongly too often' => ['2036'], 'the payment ran out of time' => ['2056'], 'something bKash cannot say' => ['9999']];
    }

    #[DataProvider('aCodeThatIsNoRefusal')]
    public function test_an_execution_that_failed_without_saying_that_nothing_was_taken_decides_nothing(string $code): void
    {
        $payment = $this->aWaitingTopUp();
        $this->bkashAnswers([
            self::EXECUTE => Http::response(['statusCode' => $code, 'statusMessage' => 'The payment could not be executed'], 200),
            self::STATUS => Http::response($this->aStatus($payment, ['transactionStatus' => 'Initiated', 'trxID' => '']), 200),
        ]);
        Log::spy();

        $this->assertShowsFailure($this->returnsTo($payment));

        $this->assertStillWaiting($payment);
        $this->assertLeftOpenInTheLog($payment, reference: self::PAYMENT, status: 'Initiated');
    }

    /** @return array<string, array{array<string, string>}> addresses that leave nothing to execute, none of which is bKash's own word for anything */
    public static function aReturnWithNothingToExecute(): array
    {
        return [
            'the customer gave up' => [['paymentID' => self::PAYMENT, 'status' => 'cancel']],
            'the page of bKash failed' => [['paymentID' => self::PAYMENT, 'status' => 'failure']],
            'no payment of bKash\'s' => [['status' => 'success']],
        ];
    }

    #[DataProvider('aReturnWithNothingToExecute')]
    public function test_a_return_with_nothing_to_execute_takes_nothing_and_decides_nothing(array $query): void
    {
        $payment = $this->aWaitingTopUp();
        Log::spy();

        $this->assertShowsFailure($this->returnsTo($payment, $query));

        $this->assertStillWaiting($payment);
        $this->assertNothingIsLeftOpenInTheLog();
        Http::assertNothingSent();
    }

    public function test_the_page_opened_again_says_the_payment_succeeded_and_executes_nothing_more(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->bkashAnswers([self::EXECUTE => Http::response($this->anExecution($payment), 200)]);

        $this->assertShowsSuccess($this->returnsTo($payment));
        $this->assertShowsSuccess($this->returnsTo($payment));
        $this->assertShowsSuccess($this->returnsTo($payment, ['paymentID' => self::PAYMENT, 'status' => 'cancel']));

        $this->assertSettledOnceBy($payment, self::TRANSACTION);
        $this->whatWasSentTo(self::EXECUTE);
    }

    /** The second copy of the page is told that the payment was executed before, because the first one has just had it done. */
    public function test_two_returns_that_overlap_give_one_settlement_and_both_say_so(): void
    {
        $payment = $this->aWaitingTopUp();
        $second = null;
        $executions = 0;
        $this->bkashAnswers([
            self::EXECUTE => function () use ($payment, &$second, &$executions) {
                if (++$executions > 1) {
                    return Http::response(['statusCode' => '2062', 'statusMessage' => 'The payment has already been completed'], 200);
                }
                $second = $this->returnsTo($payment);

                return Http::response($this->anExecution($payment), 200);
            },
            self::STATUS => Http::response($this->aStatus($payment), 200),
        ]);

        $this->assertShowsSuccess($this->returnsTo($payment));

        $this->assertShowsSuccess($second);
        $this->assertSettledOnceBy($payment, self::TRANSACTION);
    }

    public function test_a_return_that_names_no_payment_of_this_shop_is_answered_and_executes_nothing(): void
    {
        $payment = $this->aWaitingTopUp();
        DB::table('payment_requests')->delete();

        $this->assertShowsFailure($this->returnsTo($payment));
        $this->assertShowsFailure($this->get('/payment/bkash/callback?paymentID=' . self::PAYMENT . '&status=success'));

        Http::assertNothingSent();
    }

    public function test_a_payment_is_started_at_its_amount_in_its_currency_and_under_its_id(): void
    {
        $payment = $this->aWaitingTopUp(amount: 1010.456);
        $this->bkashAnswers([self::CREATE => Http::response($this->aCreation($payment), 200)]);

        $this->get('/payment/bkash/make-payment?payment_id=' . $payment->id)->assertRedirect('https://sandbox.payment.bkash.com/?paymentId=' . self::PAYMENT);

        $sent = $this->whatWasSentTo(self::CREATE)->data();
        $this->assertSame([1010.46, 'BDT', 'sale', '0011'], [$sent['amount'], $sent['currency'], $sent['intent'], $sent['mode']]);
        $this->assertStringStartsWith($payment->id . '-', $sent['merchantInvoiceNumber'], 'the invoice bKash reports back does not say which payment it is for');
        $this->assertStringEndsWith('/payment/bkash/callback?payment_id=' . $payment->id, $sent['callbackURL'], 'the token travels in no address');
        $granted = $this->whatWasSentTo(self::GRANT);
        $this->assertSame(['app_key' => 'the-app-key-of-the-test', 'app_secret' => 'the-app-secret-of-the-test'], $granted->data());
        $this->assertSame([['the-user-of-the-test'], ['the-password-of-the-test']], [$granted->header('username'), $granted->header('password')]);
    }

    /** What was asked for, invoice and amount alike, is what comes back and settles, and one grant of bKash's serves the start and the return. */
    public function test_a_payment_settles_under_the_invoice_and_the_amount_it_was_started_with(): void
    {
        $payment = $this->aWaitingTopUp(amount: 1010.456);
        $started = null;
        $this->bkashAnswers([
            self::CREATE => function (SentRequest $created) use ($payment, &$started) {
                $started = $created->data();

                return Http::response($this->aCreation($payment), 200);
            },
            self::EXECUTE => function () use ($payment, &$started) {
                $asStarted = ['amount' => (string) $started['amount'], 'merchantInvoiceNumber' => $started['merchantInvoiceNumber']];

                return Http::response($this->anExecution($payment, $asStarted), 200);
            },
        ]);

        $this->get('/payment/bkash/make-payment?payment_id=' . $payment->id);
        $this->assertShowsSuccess($this->returnsTo($payment));

        $this->assertSettledOnceBy($payment, self::TRANSACTION);
        $this->whatWasSentTo(self::GRANT);
    }

    #[DataProvider('noAnswerAtAll')]
    public function test_a_start_that_is_not_answered_is_no_server_error_and_leaves_the_payment_waiting(callable $answer): void
    {
        $payment = $this->aWaitingTopUp();
        $this->bkashAnswers([self::CREATE => $answer()]);

        $this->assertShowsFailure($this->get('/payment/bkash/make-payment?payment_id=' . $payment->id));

        $this->assertStillWaiting($payment);
    }

    /** bKash answers nobody it has not let in, so nothing is asked of it. */
    public function test_a_shop_bkash_does_not_let_in_starts_and_executes_nothing(): void
    {
        $payment = $this->aWaitingTopUp();
        Http::fake([self::GRANT => Http::response(['statusCode' => '9999', 'statusMessage' => 'Invalid username and password combination'], 200)]);

        $this->assertShowsFailure($this->get('/payment/bkash/make-payment?payment_id=' . $payment->id));
        $this->assertShowsFailure($this->returnsTo($payment));

        $this->assertStillWaiting($payment);
        Http::assertNotSent(static fn (SentRequest $request): bool => $request->url() !== self::GRANT);
    }

    /** bKash takes taka alone, so a payment in another currency could be paid for and never settled. */
    public function test_a_payment_in_another_currency_is_not_started(): void
    {
        $payment = $this->aWaitingTopUp(currency: 'USD');

        $this->assertShowsFailure($this->get('/payment/bkash/make-payment?payment_id=' . $payment->id));

        $this->assertStillWaiting($payment);
        Http::assertNothingSent();
    }

    /** @param array<string, string> $query what bKash adds to the address it was given */
    private function returnsTo(PaymentRequest $payment, array $query = ['paymentID' => self::PAYMENT, 'status' => 'success']): TestResponse
    {
        return $this->get('/payment/bkash/callback?' . http_build_query(['payment_id' => $payment->id] + $query));
    }

    /** @param array<string, mixed> $answers by address; bKash lets the shop in besides */
    private function bkashAnswers(array $answers): void
    {
        Http::fake([self::GRANT => Http::response([
            'statusCode' => '0000', 'statusMessage' => 'Successful', 'id_token' => self::TOKEN, 'token_type' => 'Bearer', 'expires_in' => 3600,
            'refresh_token' => 'the-refresh-token-of-the-test',
        ], 200)] + $answers);
    }

    /** @return array<string, string> what bKash answers when a payment is created */
    private function aCreation(PaymentRequest $payment): array
    {
        return [
            'statusCode' => '0000', 'statusMessage' => 'Successful', 'paymentID' => self::PAYMENT,
            'bkashURL' => 'https://sandbox.payment.bkash.com/?paymentId=' . self::PAYMENT, 'callbackURL' => 'https://shop.test/payment/bkash/callback',
            'successCallbackURL' => 'https://shop.test/payment/bkash/callback?status=success',
            'failureCallbackURL' => 'https://shop.test/payment/bkash/callback?status=failure',
            'cancelledCallbackURL' => 'https://shop.test/payment/bkash/callback?status=cancel', 'amount' => '100', 'intent' => 'sale', 'currency' => 'BDT',
            'paymentCreateTime' => '2026-12-22T14:05:11:000 GMT+0600', 'transactionStatus' => 'Initiated',
            'merchantInvoiceNumber' => $this->anInvoiceFor($payment),
        ];
    }

    /**
     * What bKash answers when a payment is executed, in the fields its documentation prints.
     *
     * @param array<string, string> $changes
     * @return array<string, string>
     */
    private function anExecution(PaymentRequest $payment, array $changes = []): array
    {
        return array_replace([
            'statusCode' => '0000', 'statusMessage' => 'Successful', 'paymentID' => self::PAYMENT, 'payerReference' => '01700000000',
            'customerMsisdn' => '01700000000', 'trxID' => self::TRANSACTION, 'amount' => '100', 'transactionStatus' => 'Completed',
            'paymentExecuteTime' => '2026-12-22T14:06:01:120 GMT+0600', 'currency' => 'BDT', 'intent' => 'sale',
            'merchantInvoiceNumber' => $this->anInvoiceFor($payment),
        ], $changes);
    }

    /**
     * What bKash answers when it is asked what became of a payment, where the invoice goes by a shorter name.
     *
     * @param array<string, string> $changes
     * @return array<string, string>
     */
    private function aStatus(PaymentRequest $payment, array $changes = []): array
    {
        return array_replace([
            'paymentID' => self::PAYMENT, 'mode' => '0011', 'paymentCreateTime' => '2026-12-22T14:05:11:000 GMT+0600',
            'paymentExecuteTime' => '2026-12-22T14:06:01:120 GMT+0600', 'amount' => '100', 'currency' => 'BDT', 'intent' => 'sale',
            'merchantInvoice' => $this->anInvoiceFor($payment), 'trxID' => self::TRANSACTION, 'transactionStatus' => 'Completed',
            'verificationStatus' => 'Complete', 'statusCode' => '0000', 'statusMessage' => 'Successful', 'payerReference' => '01700000000',
        ], $changes);
    }

    private function anInvoiceFor(PaymentRequest $payment): string
    {
        return $payment->id . '-' . Str::random(8);
    }
}
