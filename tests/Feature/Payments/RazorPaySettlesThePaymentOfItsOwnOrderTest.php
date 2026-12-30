<?php

namespace Tests\Feature\Payments;

use App\Models\PaymentRequest;
use App\Services\Payments\ConcludesAGatewayReturn;
use App\Services\Payments\CurrencyMinorUnit;
use App\Services\Payments\GatewaysThatCanBeAsked;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Razorpay\Api\Api;
use Razorpay\Api\Errors\BadRequestError;
use Razorpay\Api\Errors\ServerError;
use RuntimeException;
use Tests\Support\RazorPayOfTheTest;
use Throwable;

/**
 * A return from RazorPay names a payment of RazorPay's, and RazorPay says which payment of the shop's it was made for (D2-11).
 *
 * The shop writes its own payment's id on the order it creates at RazorPay, and RazorPay hands that order back with the payment. So whichever of its three
 * addresses a return comes to, the payment is settled by what RazorPay answers about its own payment and its own order, and one of RazorPay's payments
 * settles one of the shop's.
 */
class RazorPaySettlesThePaymentOfItsOwnOrderTest extends GatewayTopUpTestCase
{
    protected const GATEWAY = 'razor_pay';

    protected const CURRENCY = 'INR';

    private const SECRET = 'the-api-secret-of-the-test';

    protected const SETTINGS = ['api_key' => 'the-api-key-of-the-test', 'api_secret' => self::SECRET];

    private const TRANSACTION = 'pay_29QQoUBi66xm2f';

    private const ORDER = 'order_9A33XWu170gUtm';

    private const ASKED_FOR_THE_PAYMENT = 'GET payments/' . self::TRANSACTION;

    private const ASKED_FOR_THE_ORDER = 'GET orders/' . self::ORDER;

    private const TOLD_TO_CAPTURE = 'POST payments/' . self::TRANSACTION . '/capture';

    private RazorPayOfTheTest $razorPay;

    protected function setUp(): void
    {
        parent::setUp();

        $this->razorPay = new RazorPayOfTheTest();
        $this->app->bind(Api::class, fn (): Api => $this->razorPay);
    }

    /** @return array<string, array{string}> the two addresses a return can settle a payment at, with the name each has for the payment */
    public static function itsAddresses(): array
    {
        return ['the callback' => ['callback?payment_request_id='], 'the older address' => ['payment?payment_id=']];
    }

    #[DataProvider('itsAddresses')]
    public function test_a_payment_razorpay_captured_is_settled_once_by_its_own_transaction(string $address): void
    {
        $payment = $this->aWaitingTopUp();
        $this->razorPayAnswersFor($payment);

        $this->assertShowsSuccess($this->posts("/payment/razor-pay/{$address}{$payment->id}", $this->aSignedReturn()));

        $this->assertSettledOnceBy($payment, self::TRANSACTION);
        $this->assertSame([self::ASKED_FOR_THE_PAYMENT, self::ASKED_FOR_THE_ORDER], $this->razorPay->calls());
    }

    /**
     * The third address calls RazorPay's payment by the name the shop's own payment goes by under /payment, so what stands in front of the gateways lets
     * no payment of RazorPay's through to it, and without one there is nothing to ask about.
     */
    public function test_the_third_address_settles_nothing(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->razorPayAnswersFor($payment);
        $address = '/payment/razor-pay/verify-payment?payment_request_id=' . $payment->id;
        $signature = $this->aSignedReturn()['razorpay_signature'];

        $this->posts($address, ['payment_id' => self::TRANSACTION, 'order_id' => self::ORDER, 'signature' => $signature])->assertNotFound();
        $this->assertShowsFailure($this->posts($address, ['order_id' => self::ORDER, 'signature' => $signature]));
        $this->assertShowsFailure($this->posts($address, ['payment_id' => $payment->id, 'order_id' => self::ORDER, 'signature' => $signature]));

        $this->assertStillWaiting($payment);
        $this->assertSame([], $this->razorPay->calls());
    }

    /** @return array<string, array{array<string, mixed>}> what RazorPay says of its payment, for one of 100.00 rupees of the shop's */
    public static function anotherSum(): array
    {
        return [
            'less' => [['amount' => 9999]],
            'more' => [['amount' => 10001]],
            'no amount' => [['amount' => null]],
            'another currency' => [['currency' => 'USD']],
            'no currency' => [['currency' => null]],
        ];
    }

    #[DataProvider('anotherSum')]
    public function test_an_answer_of_another_sum_neither_settles_the_payment_nor_fails_it(array $answered): void
    {
        $payment = $this->aWaitingTopUp();
        $this->razorPayAnswersFor($payment, $answered);

        $this->assertShowsFailure($this->returnsTo($payment));

        $this->assertStillWaiting($payment);
        $this->assertNothingWasCredited();
    }

    /** @return array<string, array{string}> */
    public static function anOutcome(): array
    {
        return ['the money was taken' => ['captured'], 'the money is held' => ['authorized'], 'the money was not taken' => ['failed']];
    }

    #[DataProvider('anOutcome')]
    public function test_an_order_of_another_payment_neither_settles_nor_fails_either_of_them_and_is_left_as_it_is(string $status): void
    {
        $payment = $this->aWaitingTopUp();
        $another = $this->aWaitingTopUp();
        $this->razorPayAnswersFor($another, ['status' => $status]);

        $this->assertShowsFailure($this->returnsTo($payment));

        $this->assertStillWaiting($payment);
        $this->assertStillWaiting($another);
        $this->assertNotContains(self::TOLD_TO_CAPTURE, $this->razorPay->calls(), 'money that is held for another payment was taken');
    }

    /** RazorPay takes a payment without an order as well, and says of one that it has none. */
    public function test_one_transaction_settles_one_payment_where_no_order_names_it(): void
    {
        $first = $this->aWaitingTopUp();
        $second = $this->aWaitingTopUp();
        $this->razorPayAnswersFor($first, ['order_id' => null]);

        $this->assertShowsSuccess($this->returnsTo($first, ['razorpay_payment_id' => self::TRANSACTION]));
        $this->assertShowsFailure($this->returnsTo($second, ['razorpay_payment_id' => self::TRANSACTION]));

        $this->assertSettledOnceBy($first, self::TRANSACTION);
        $this->assertStillWaiting($second);
    }

    public function test_a_payment_razorpay_only_holds_is_taken_and_then_settled(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->razorPayAnswersFor($payment, ['status' => 'authorized', 'captured' => false]);
        $this->razorPay->answers[self::TOLD_TO_CAPTURE] = $this->aPaymentOfRazorPays();

        $this->assertShowsSuccess($this->returnsTo($payment));

        $this->assertSettledOnceBy($payment, self::TRANSACTION);
        $this->assertContains([self::TOLD_TO_CAPTURE, ['amount' => 10000, 'currency' => 'INR']], $this->razorPay->asked);
    }

    /** RazorPay captures an order of the shop's by itself, at times between the question and the capture, and then refuses to do it again. */
    public function test_a_payment_that_was_taken_in_the_meantime_is_settled_all_the_same(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->razorPayAnswersFor($payment);
        $held = $this->aPaymentOfRazorPays(['status' => 'authorized']);
        $answers = [$held, $held, $this->aPaymentOfRazorPays()];
        $this->razorPay->answers[self::ASKED_FOR_THE_PAYMENT] = static function () use (&$answers): array {
            return array_shift($answers);
        };
        $this->razorPay->answers[self::TOLD_TO_CAPTURE] = new BadRequestError('This payment has already been captured', 'BAD_REQUEST_ERROR', 400);

        $this->assertShowsSuccess($this->returnsTo($payment));

        $this->assertSettledOnceBy($payment, self::TRANSACTION);
    }

    /** The money is this payment's and RazorPay still has it: it has neither been taken nor given back. */
    public function test_a_payment_razorpay_holds_and_does_not_hand_over_neither_settles_nor_fails(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->razorPayAnswersFor($payment, ['status' => 'authorized', 'captured' => false]);
        $this->razorPay->answers[self::TOLD_TO_CAPTURE] = new ServerError('The server encountered an error', 'SERVER_ERROR', 502);

        $this->assertShowsFailure($this->returnsTo($payment));

        $this->assertStillWaiting($payment);
        $this->assertContains(self::TOLD_TO_CAPTURE, $this->razorPay->calls());
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function moneyThatIsNotThisPayments(): array
    {
        return ['another amount' => [['amount' => 9999]], 'another currency' => [['currency' => 'USD']]];
    }

    #[DataProvider('moneyThatIsNotThisPayments')]
    public function test_money_that_is_held_and_not_this_payments_is_left_where_it_is(array $held): void
    {
        $payment = $this->aWaitingTopUp();
        $this->razorPayAnswersFor($payment, $held + ['status' => 'authorized']);

        $this->assertShowsFailure($this->returnsTo($payment));

        $this->assertStillWaiting($payment);
        $this->assertNotContains(self::TOLD_TO_CAPTURE, $this->razorPay->calls());
    }

    public function test_a_refusal_in_razorpays_own_word_fails_the_payment(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->razorPayAnswersFor($payment, [
            'status' => 'failed', 'captured' => false, 'error_code' => 'BAD_REQUEST_ERROR', 'error_reason' => 'payment_failed',
        ]);

        $this->assertShowsFailure($this->returnsTo($payment));

        $this->assertRefusedOnce($payment);
    }

    /** A refusal carries no money to tell one payment from another by. */
    public function test_a_refusal_that_no_order_of_the_shops_names_fails_nothing(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->razorPayAnswersFor($payment, ['status' => 'failed', 'captured' => false, 'order_id' => null]);

        $this->assertShowsFailure($this->returnsTo($payment, ['razorpay_payment_id' => self::TRANSACTION]));

        $this->assertStillWaiting($payment);
    }

    /** @return array<string, array{string}> */
    public static function aStatusThatDecidesNothing(): array
    {
        return ['begun' => ['created'], 'given back' => ['refunded'], 'a word RazorPay has not got' => ['success'], 'no word at all' => ['']];
    }

    #[DataProvider('aStatusThatDecidesNothing')]
    public function test_a_status_that_decides_nothing_neither_settles_nor_fails(string $status): void
    {
        $payment = $this->aWaitingTopUp();
        $this->razorPayAnswersFor($payment, ['status' => $status]);

        $this->assertShowsFailure($this->returnsTo($payment));

        $this->assertStillWaiting($payment);
    }

    /** @return array<string, array{mixed}> what RazorPay's client does where RazorPay does not answer */
    public static function noAnswerOfRazorPays(): array
    {
        return [
            'the connection was lost' => [new RuntimeException('cURL error 28: Operation timed out after 60000 milliseconds with 0 bytes received')],
            'an error of RazorPay\'s own' => [new ServerError('The server encountered an error', 'SERVER_ERROR', 502)],
            'a payment it does not know' => [new BadRequestError('The id provided does not exist', 'BAD_REQUEST_ERROR', 400)],
            'an answer that is no list of fields' => [null],
        ];
    }

    #[DataProvider('noAnswerOfRazorPays')]
    public function test_a_question_that_is_not_answered_decides_nothing(mixed $answer): void
    {
        $payment = $this->aWaitingTopUp();
        $this->razorPayAnswersFor($payment);
        $this->razorPay->answers[self::ASKED_FOR_THE_PAYMENT] = $answer;
        Log::spy();

        $this->assertShowsFailure($this->returnsTo($payment));

        $this->assertStillWaiting($payment);
        $this->assertLeftOpenInTheLog($payment, reference: self::TRANSACTION, status: '');
    }

    /** While RazorPay does not say whose order it is, the money may be another payment's. */
    #[DataProvider('noAnswerOfRazorPays')]
    public function test_an_order_that_is_not_answered_for_decides_nothing(mixed $answer): void
    {
        $payment = $this->aWaitingTopUp();
        $this->razorPayAnswersFor($payment);
        $this->razorPay->answers[self::ASKED_FOR_THE_ORDER] = $answer;
        Log::spy();

        $this->assertShowsFailure($this->returnsTo($payment));

        $this->assertStillWaiting($payment);
        $this->assertLeftOpenInTheLog($payment, reference: self::TRANSACTION, status: 'captured');
    }

    /** RazorPay has said by then that it took the money, so one answer that is lost does not cost the customer what was paid for. */
    #[DataProvider('noAnswerOfRazorPays')]
    public function test_an_order_whose_answer_was_lost_is_asked_for_once_more(mixed $lost): void
    {
        $payment = $this->aWaitingTopUp();
        $this->razorPayAnswersFor($payment);
        $answers = [$lost, $this->anOrderOfRazorPays($payment)];
        $this->razorPay->answers[self::ASKED_FOR_THE_ORDER] = static function () use (&$answers): mixed {
            $answer = array_shift($answers);

            return $answer instanceof Throwable ? throw $answer : $answer;
        };

        $this->assertShowsSuccess($this->returnsTo($payment));

        $this->assertSettledOnceBy($payment, self::TRANSACTION);
        $this->assertSame([self::ASKED_FOR_THE_PAYMENT, self::ASKED_FOR_THE_ORDER, self::ASKED_FOR_THE_ORDER], $this->razorPay->calls());
    }

    /** Where no money was taken, nothing hangs on the order's answer that a second question would be worth waiting for. */
    public function test_an_order_of_money_that_was_not_taken_is_asked_for_once(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->razorPayAnswersFor($payment, ['status' => 'failed', 'captured' => false]);
        $this->razorPay->answers[self::ASKED_FOR_THE_ORDER] = null;

        $this->assertShowsFailure($this->returnsTo($payment));

        $this->assertStillWaiting($payment);
        $this->assertSame([self::ASKED_FOR_THE_PAYMENT, self::ASKED_FOR_THE_ORDER], $this->razorPay->calls());
    }

    public function test_a_signature_that_does_not_hold_is_left_in_the_log(): void
    {
        $payment = $this->aWaitingTopUp();
        Log::spy();

        $this->assertShowsFailure($this->returnsTo($payment, $this->aSignedReturn(secret: 'the-api-secret-of-another-shop')));

        $this->assertStillWaiting($payment);
        $this->assertSaidNotToHoldInTheLog($payment, reference: self::TRANSACTION);
    }

    public function test_a_return_whose_signature_is_not_razorpays_asks_nothing_and_settles_nothing(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->razorPayAnswersFor($payment);
        $signed = $this->aSignedReturn();

        foreach ([
            'the signature of another secret' => $this->aSignedReturn(secret: 'the-api-secret-of-another-shop'),
            'the signature of another payment' => array_replace($signed, ['razorpay_payment_id' => 'pay_30RRpVCj77yn3g']),
            'something that is no signature' => array_replace($signed, ['razorpay_signature' => 'not-a-signature']),
        ] as $return) {
            $this->assertShowsFailure($this->returnsTo($payment, $return));
        }

        $this->assertStillWaiting($payment);
        $this->assertSame([], $this->razorPay->calls());
    }

    /** What names a payment of RazorPay's becomes a part of the address RazorPay is asked at. */
    public function test_a_return_that_names_no_payment_of_razorpays_asks_nothing_and_settles_nothing(): void
    {
        $payment = $this->aWaitingTopUp();

        $this->assertShowsFailure($this->returnsTo($payment, []));
        foreach (['', 'pay_29QQ/../../orders', [self::TRANSACTION]] as $named) {
            $this->assertShowsFailure($this->returnsTo($payment, ['razorpay_payment_id' => $named]));
        }

        $this->assertStillWaiting($payment);
        $this->assertSame([], $this->razorPay->calls());
    }

    public function test_the_page_opened_again_says_the_payment_succeeded_and_credits_nothing_more(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->razorPayAnswersFor($payment);

        $this->assertShowsSuccess($this->returnsTo($payment));
        $this->assertShowsSuccess($this->returnsTo($payment));

        $this->assertSettledOnceBy($payment, self::TRANSACTION);
        $this->assertCount(2, $this->razorPay->asked, 'a payment that is settled by this transaction already is not asked about again');
    }

    /** The second return arrives while the first is waiting for RazorPay's answer. */
    public function test_two_returns_that_overlap_give_one_settlement_and_both_say_so(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->razorPayAnswersFor($payment);
        $second = null;
        $this->razorPay->answers[self::ASKED_FOR_THE_PAYMENT] = function () use ($payment, &$second): array {
            if ($second === null) {
                $second = false;
                $second = $this->returnsTo($payment);
            }

            return $this->aPaymentOfRazorPays();
        };

        $this->assertShowsSuccess($this->returnsTo($payment));

        $this->assertShowsSuccess($second);
        $this->assertSettledOnceBy($payment, self::TRANSACTION);
    }

    /** RazorPay's addresses call a payment of the shop's by a second name, and the same is asked of it under that one. */
    public function test_a_payment_that_was_started_with_another_gateway_is_not_there_for_razorpay(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->razorPayAnswersFor($payment);
        DB::table('payment_requests')->where('id', $payment->id)->update(['payment_method' => 'paytabs']);

        $this->returnsTo($payment)->assertNotFound();
        $this->postJson('/payment/razor-pay/create-order', ['payment_request_id' => $payment->id])->assertNotFound();

        $this->assertStillWaiting($payment);
        $this->assertSame([], $this->razorPay->calls());
    }

    public function test_a_return_that_names_no_payment_of_this_shop_is_answered_and_asks_nothing(): void
    {
        $payment = $this->aWaitingTopUp();
        DB::table('payment_requests')->delete();

        $this->assertShowsFailure($this->returnsTo($payment));
        $this->assertShowsFailure($this->posts('/payment/razor-pay/payment?payment_id=' . $payment->id, $this->aSignedReturn()));
        $this->assertShowsFailure($this->posts('/payment/razor-pay/callback', $this->aSignedReturn()));
        $this->assertShowsFailure($this->posts('/payment/razor-pay/verify-payment', []));
        $this->assertShowsFailure($this->get('/payment/razor-pay/cancel?payment_id=' . $payment->id));

        $this->assertSame([], $this->razorPay->calls());
    }

    /** Whatever the page sends along, the order is for the payment: its amount in paise, its currency and its id. */
    public function test_an_order_is_created_at_the_amount_of_the_payment_in_its_currency_and_under_its_id(): void
    {
        $payment = $this->aWaitingTopUp(amount: 1010.456);
        $this->razorPay->answers['POST orders/'] = $this->anOrderOfRazorPays($payment, [
            'amount' => 101046, 'amount_due' => 101046, 'amount_paid' => 0, 'status' => 'created',
        ]);

        $this->postJson('/payment/razor-pay/create-order', ['payment_request_id' => $payment->id, 'payment_amount' => '1', 'currency_code' => 'USD'])
            ->assertOk()
            ->assertExactJson(['status' => true, 'payment_request_id' => $payment->id, 'order_id' => self::ORDER, 'amount' => 101046, 'currency' => 'INR']);

        $sent = json_decode($this->razorPay->asked[0][1], true);
        $this->assertSame([101046, 'INR', 1], [$sent['amount'], $sent['currency'], $sent['payment_capture']]);
        $this->assertSame(['payment_request_id' => $payment->id], $sent['notes'], 'the order does not say which payment the money is for');
    }

    /** @return array<string, array{bool, int, int}> is a currency counted in its own places, the coins 10.234 dinars are asked for as, another count */
    public static function howADinarIsCounted(): array
    {
        return ['in hundredths, as shipped' => [false, 1023, 10234], 'in fils' => [true, 10234, 1023]];
    }

    /** What is asked for and what the answer is compared with come from one place, so a currency of three decimals is counted one way on both sides. */
    #[DataProvider('howADinarIsCounted')]
    public function test_what_is_asked_for_is_what_an_answer_is_compared_with(bool $inItsOwnPlaces, int $asked, int $another): void
    {
        config([CurrencyMinorUnit::SWITCH => $inItsOwnPlaces]);
        $this->theShopSellsIn(currency: 'KWD');
        $payment = $this->aWaitingTopUp(amount: 10.234, currency: 'KWD');
        $this->razorPay->answers['POST orders/'] = $this->anOrderOfRazorPays($payment, ['amount' => $asked, 'currency' => 'KWD']);

        $this->postJson('/payment/razor-pay/create-order', ['payment_request_id' => $payment->id])->assertOk();
        $this->assertSame($asked, json_decode($this->razorPay->asked[0][1], true)['amount']);

        $this->razorPayAnswersFor($payment, ['amount' => $another, 'currency' => 'KWD']);
        $this->assertShowsFailure($this->returnsTo($payment));
        $this->assertStillWaiting($payment);
        $this->razorPayAnswersFor($payment, ['amount' => $asked, 'currency' => 'KWD']);
        $this->assertShowsSuccess($this->returnsTo($payment));
        $this->assertSettledOnceBy($payment, self::TRANSACTION);
    }

    /** What the customer was charged is what the answer is compared with, for an amount with more places than the currency has as well. */
    public function test_an_amount_with_more_places_than_the_currency_has_settles_at_what_was_asked_for(): void
    {
        $payment = $this->aWaitingTopUp(amount: 1010.456);
        $this->razorPayAnswersFor($payment, ['amount' => 101046]);

        $this->assertShowsSuccess($this->returnsTo($payment));

        $this->assertSettledOnceBy($payment, self::TRANSACTION);
    }

    public function test_an_order_whose_customer_never_came_back_is_asked_about_and_only_money_that_was_taken_settles_it(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->razorPay->answers['POST orders/'] = $this->anOrderOfRazorPays($payment);
        $this->postJson('/payment/razor-pay/create-order', ['payment_request_id' => $payment->id])->assertOk();
        $this->razorPay->answers += [
            self::ASKED_FOR_THE_ORDER => $this->anOrderOfRazorPays($payment),
            self::ASKED_FOR_THE_ORDER . '/payments' => ['entity' => 'collection', 'items' => [$this->aPaymentOfRazorPays(['status' => 'authorized'])]],
        ];
        $ask = fn (): bool => app(ConcludesAGatewayReturn::class)->settleWhereItWasPaid(
            gateway: self::GATEWAY,
            payment: $payment,
            state: GatewaysThatCanBeAsked::named(self::GATEWAY)->whatBecameOf($payment->refresh()),
        );
        $this->assertFalse($ask());
        $this->assertStillWaiting($payment);
        $this->assertNotContains(self::TOLD_TO_CAPTURE, $this->razorPay->calls(), 'nothing is taken without the customer');

        $this->razorPay->answers[self::ASKED_FOR_THE_ORDER . '/payments'] = ['items' => [$this->aPaymentOfRazorPays(['id' => 'pay_1', 'status' => 'failed']), $this->aPaymentOfRazorPays()]];
        $this->assertTrue($ask());
        $this->assertSettledOnceBy($payment, self::TRANSACTION);
    }

    /** @param array<string, mixed>|null $return */
    private function returnsTo(PaymentRequest $payment, ?array $return = null): TestResponse
    {
        return $this->posts('/payment/razor-pay/callback?payment_request_id=' . $payment->id, $return ?? $this->aSignedReturn());
    }

    /** @param array<string, mixed> $changes to RazorPay's payment */
    private function razorPayAnswersFor(PaymentRequest $payment, array $changes = []): void
    {
        $this->razorPay->answers = [
            self::ASKED_FOR_THE_PAYMENT => $this->aPaymentOfRazorPays($changes),
            self::ASKED_FOR_THE_ORDER => $this->anOrderOfRazorPays($payment),
        ];
    }

    /**
     * What RazorPay answers about a payment of its own, in the fields its documentation prints.
     *
     * @param array<string, mixed> $changes
     * @return array<string, mixed>
     */
    private function aPaymentOfRazorPays(array $changes = []): array
    {
        return array_replace([
            'id' => self::TRANSACTION, 'entity' => 'payment', 'amount' => 10000, 'currency' => 'INR', 'status' => 'captured', 'order_id' => self::ORDER,
            'invoice_id' => null, 'international' => false, 'method' => 'card', 'amount_refunded' => 0, 'refund_status' => null, 'captured' => true,
            'description' => '100', 'card_id' => 'card_EFtmUsbwpXwBG9', 'bank' => null, 'wallet' => null, 'vpa' => null, 'email' => 'noura@example.test',
            'contact' => '+96650000001', 'notes' => [], 'fee' => 236, 'tax' => 36, 'error_code' => null, 'error_description' => null, 'error_source' => null,
            'error_step' => null, 'error_reason' => null, 'acquirer_data' => ['auth_code' => '064381'], 'created_at' => 1766412311,
        ], $changes);
    }

    /**
     * What RazorPay answers about the order the shop created for a payment.
     *
     * @param array<string, mixed> $changes
     * @return array<string, mixed>
     */
    private function anOrderOfRazorPays(PaymentRequest $payment, array $changes = []): array
    {
        return array_replace([
            'id' => self::ORDER, 'entity' => 'order', 'amount' => 10000, 'amount_paid' => 10000, 'amount_due' => 0, 'currency' => 'INR',
            'receipt' => 'order_6949511720abc', 'offer_id' => null, 'status' => 'paid', 'attempts' => 1, 'notes' => ['payment_request_id' => $payment->id],
            'created_at' => 1766412300,
        ], $changes);
    }

    /** @return array<string, string> what RazorPay's checkout posts to the address it was given */
    private function aSignedReturn(string $secret = self::SECRET): array
    {
        return [
            'razorpay_payment_id' => self::TRANSACTION, 'razorpay_order_id' => self::ORDER,
            'razorpay_signature' => hash_hmac('sha256', self::ORDER . '|' . self::TRANSACTION, $secret),
        ];
    }
}
