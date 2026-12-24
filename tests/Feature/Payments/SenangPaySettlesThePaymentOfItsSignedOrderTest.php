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
 * senangPay signs the outcome of a payment together with the order id the shop gave it, and states no amount (D2-11).
 *
 * The shop signs the amount and the order id together when it sends the customer over, so an order id that is the payment's own id carries that
 * payment's amount with it. The payment is therefore the one of the signed order id, whatever payment the customer's session has open, and a return
 * under an order id that is no payment's settles none.
 */
class SenangPaySettlesThePaymentOfItsSignedOrderTest extends GatewayTopUpTestCase
{
    protected const GATEWAY = 'senang_pay';

    protected const CURRENCY = 'MYR';

    private const SECRET = 'the-secret-key-of-the-test';

    protected const SETTINGS = ['merchant_id' => '100200300400500', 'secret_key' => self::SECRET, 'callback_url' => ''];

    private const TRANSACTION = '1766412311000123456';

    public function test_a_payment_senangpay_signs_for_is_settled_once_by_its_own_transaction(): void
    {
        $payment = $this->aWaitingTopUp();

        $this->assertShowsSuccess($this->comesBackWith($this->aSignedReturn($payment)));

        $this->assertSettledOnceBy($payment, self::TRANSACTION);
        Http::assertNothingSent();
    }

    /**
     * The worked example of senangPay's own guide, with the hash it prints.
     *
     * Its order is no payment of this shop's. The shop leaves that in its log, and it does so only for a return whose signature holds.
     */
    public function test_the_example_senangpays_own_guide_prints_holds(): void
    {
        Log::spy();
        $this->theOperatorSaved(settings: array_replace(self::SETTINGS, ['secret_key' => '53-784']));

        $this->assertShowsFailure($this->comesBackWith([
            'status_id' => '1', 'order_id' => '56', 'transaction_id' => '14363538840', 'msg' => 'Payment_was_successful',
            'hash' => '4ca7837c6c4ddb5f6ba573ea701235b2d04bc6400d32787539e07aaf319eb70f',
        ]));

        Log::shouldHaveReceived('critical')
            ->with('senang_pay.return_names_no_payment', ['order' => '56', 'transaction' => '14363538840', 'status' => '1'])->once();
    }

    /** A signature is over what was sent, and this application trims what it is sent. */
    public function test_the_signature_is_checked_over_the_return_as_it_was_sent(): void
    {
        $payment = $this->aWaitingTopUp();

        $this->assertShowsSuccess($this->comesBackWith($this->aSignedReturn($payment, ['msg' => 'Payment was successful '])));

        $this->assertSettledOnceBy($payment, self::TRANSACTION);
    }

    /** A customer can have started another payment since, and the session holds the last one. */
    public function test_the_payment_is_the_one_of_the_signed_order_and_not_the_one_the_session_has_open(): void
    {
        $payment = $this->aWaitingTopUp();
        $openInTheSession = $this->aWaitingTopUp(amount: 250);

        $this->assertShowsSuccess($this->withSession(['payment_id' => $openInTheSession->id])->comesBackWith($this->aSignedReturn($payment)));

        $this->assertSettledOnceBy($payment, self::TRANSACTION);
        $this->assertStillWaiting($openInTheSession);
    }

    /** senangPay's own server posts the same fields, waits for this word and tries again until it reads it. */
    public function test_the_notification_of_senangpays_server_settles_the_payment_and_is_told_so_in_one_word(): void
    {
        $payment = $this->aWaitingTopUp();

        $this->assertSame('OK', $this->notifies($this->aSignedReturn($payment))->assertOk()->getContent());
        $this->assertSame('OK', $this->notifies($this->aSignedReturn($payment))->assertOk()->getContent());
        $this->assertShowsSuccess($this->comesBackWith($this->aSignedReturn($payment)));

        $this->assertSettledOnceBy($payment, self::TRANSACTION);
    }

    public function test_one_transaction_settles_one_payment(): void
    {
        $first = $this->aWaitingTopUp();
        $second = $this->aWaitingTopUp();

        $this->assertShowsSuccess($this->comesBackWith($this->aSignedReturn($first)));
        $this->assertShowsFailure($this->comesBackWith($this->aSignedReturn($second)));

        $this->assertSettledOnceBy($first, self::TRANSACTION);
        $this->assertStillWaiting($second);
    }

    public function test_a_refusal_in_senangpays_own_word_fails_the_payment(): void
    {
        $payment = $this->aWaitingTopUp();

        $this->assertShowsFailure($this->comesBackWith($this->aSignedReturn($payment, ['status_id' => '0', 'msg' => 'Payment_was_declined'])));

        $this->assertRefusedOnce($payment);
    }

    /** @return array<string, array{string}> */
    public static function anOutcomeThatIsNotKnownYet(): array
    {
        return ['waiting for approval' => ['2'], 'on its way' => ['3'], 'a word senangPay has not got' => ['success'], 'no word at all' => ['']];
    }

    #[DataProvider('anOutcomeThatIsNotKnownYet')]
    public function test_an_outcome_that_is_not_known_yet_neither_settles_nor_fails(string $status): void
    {
        $payment = $this->aWaitingTopUp();
        Log::spy();

        $this->assertShowsFailure($this->comesBackWith($this->aSignedReturn($payment, ['status_id' => $status])));

        $this->assertLeftOpenInTheLog($payment, reference: self::TRANSACTION, status: $status);
        $this->assertStillWaiting($payment);
        $this->assertNothingWasCredited();
    }

    /** @return array<string, array{array<string, string>}> */
    public static function aTransactionThatIsNotCertain(): array
    {
        return [
            'none' => [['transaction_id' => '']],
            'one that is not all digits' => [['transaction_id' => '1766412311000123456Payment', 'msg' => '_was_successful']],
            'one that a message in digits follows' => [['transaction_id' => '1766', 'msg' => '412311000123456Payment_was_successful']],
        ];
    }

    /** senangPay signs the transaction and the message in one run of characters, and one transaction settles one payment only while it is certain which. */
    #[DataProvider('aTransactionThatIsNotCertain')]
    public function test_a_paid_return_whose_transaction_is_not_certain_settles_nothing_and_is_left_in_the_log(array $signed): void
    {
        $payment = $this->aWaitingTopUp();
        Log::spy();

        $this->assertShowsFailure($this->comesBackWith($this->aSignedReturn($payment, $signed)));

        $this->assertStillWaiting($payment);
        $this->assertLeftOpenInTheLog($payment, reference: $signed['transaction_id'], status: '1');
        $this->assertShowsSuccess($this->comesBackWith($this->aSignedReturn($payment)));
        $this->assertSettledOnceBy($payment, self::TRANSACTION);
    }

    /** Which payment was refused is known by its order id, whatever the transaction and the message look like. */
    public function test_a_refusal_whose_message_starts_with_a_digit_is_one(): void
    {
        $payment = $this->aWaitingTopUp();

        $this->assertShowsFailure($this->comesBackWith($this->aSignedReturn($payment, ['status_id' => '0', 'msg' => '3D_Secure_failed'])));

        $this->assertRefusedOnce($payment);
    }

    public function test_a_return_that_senangpay_did_not_sign_neither_settles_nor_fails(): void
    {
        $payment = $this->aWaitingTopUp();
        $another = $this->aWaitingTopUp();
        $signed = $this->aSignedReturn($payment);

        foreach ([
            'nothing' => [],
            'an outcome alone' => ['status_id' => '1'],
            'no signature' => array_diff_key($signed, ['hash' => true]),
            'the signature of another secret' => $this->aSignedReturn($payment, secret: 'the-secret-key-of-another-shop'),
            'the signature of another order' => array_replace($signed, ['order_id' => $another->id]),
            'the signature of another outcome' => array_replace($this->aSignedReturn($payment, ['status_id' => '0']), ['status_id' => '1']),
            'a field that is a list' => array_replace($signed, ['order_id' => [$payment->id]]),
        ] as $return) {
            $this->assertShowsFailure($this->withSession(['payment_id' => $payment->id])->comesBackWith($return));
        }

        $this->assertStillWaiting($payment);
        $this->assertStillWaiting($another);
    }

    /** The fields of a return are typed into senangPay's dashboard by hand, and the customer's page does not tell an operator that one is missing. */
    public function test_a_signature_that_does_not_hold_is_left_in_the_log_with_what_the_return_lacks(): void
    {
        Log::spy();
        $payment = $this->aWaitingTopUp();

        $this->assertShowsFailure($this->comesBackWith(array_diff_key($this->aSignedReturn($payment), ['msg' => true])));
        $this->assertShowsFailure($this->comesBackWith([]));

        $this->assertStillWaiting($payment);
        Log::shouldHaveReceived('warning')->once();
        Log::shouldHaveReceived('warning')->with('senang_pay.return_does_not_hold', ['transaction' => self::TRANSACTION, 'missing' => ['msg']]);
    }

    /** Without the secret there is nothing to check a signature with. */
    public function test_a_shop_that_saved_no_secret_settles_nothing(): void
    {
        $this->theOperatorSaved(settings: array_replace(self::SETTINGS, ['secret_key' => '']));
        $payment = $this->aWaitingTopUp();

        $this->assertShowsFailure($this->comesBackWith($this->aSignedReturn($payment, secret: '')));

        $this->assertStillWaiting($payment);
    }

    /** What was paid is known by the order id alone, so an order id that several payments can share says of none of them that it was paid. */
    public function test_a_return_under_an_order_id_that_is_no_payments_settles_none_and_is_left_to_an_operator(): void
    {
        Log::spy();
        $payment = $this->aWaitingTopUp();

        $return = $this->aSignedReturn($payment, ['order_id' => '1766412311']);
        $this->assertShowsFailure($this->withSession(['payment_id' => $payment->id])->comesBackWith($return));

        $this->assertStillWaiting($payment);
        Log::shouldHaveReceived('critical')
            ->with('senang_pay.return_names_no_payment', ['order' => '1766412311', 'transaction' => self::TRANSACTION, 'status' => '1'])->once();
    }

    /** senangPay takes ringgit and says so nowhere, so what it took can be the amount of a payment in ringgit alone. */
    public function test_a_payment_in_another_currency_is_neither_started_nor_settled(): void
    {
        $payment = $this->aWaitingTopUp(currency: 'USD');

        $this->assertShowsFailure($this->get('/payment/senang-pay/pay?payment_id=' . $payment->id));
        $this->assertShowsFailure($this->comesBackWith($this->aSignedReturn($payment)));

        $this->assertStillWaiting($payment);
    }

    /** The order id names a payment, and it is one that was started with another gateway. */
    public function test_a_payment_of_another_gateway_is_neither_settled_nor_failed(): void
    {
        $payment = $this->aWaitingTopUp();
        DB::table('payment_requests')->where('id', $payment->id)->update(['payment_method' => 'paytabs']);

        $this->assertShowsFailure($this->comesBackWith($this->aSignedReturn($payment)));
        $this->assertShowsFailure($this->comesBackWith($this->aSignedReturn($payment, ['status_id' => '0'])));

        $this->assertStillWaiting($payment);
    }

    public function test_the_page_opened_again_says_the_payment_succeeded_and_credits_nothing_more(): void
    {
        $payment = $this->aWaitingTopUp();

        $this->assertShowsSuccess($this->comesBackWith($this->aSignedReturn($payment)));
        $this->assertShowsSuccess($this->comesBackWith($this->aSignedReturn($payment)));
        $this->assertShowsSuccess($this->withSession(['payment_id' => $payment->id])->comesBackWith([]));

        $this->assertSettledOnceBy($payment, self::TRANSACTION);
    }

    public function test_a_return_that_names_no_payment_of_this_shop_is_answered(): void
    {
        $payment = $this->aWaitingTopUp();
        $return = $this->aSignedReturn($payment);
        DB::table('payment_requests')->delete();

        $this->assertShowsFailure($this->comesBackWith($return));
        $this->assertShowsFailure($this->comesBackWith([]));
        $this->assertNothingWasCredited();
    }

    public function test_a_payment_is_started_at_its_amount_and_under_its_id_and_both_are_signed_together(): void
    {
        $payment = $this->aWaitingTopUp(amount: 1010.456);
        DB::table('payment_requests')->where('id', $payment->id)->update(['attribute_id' => '1766412311']);

        $page = (string) $this->get('/payment/senang-pay/pay?payment_id=' . $payment->id)->assertOk()->getContent();

        preg_match_all('/<input type="hidden" name="([^"]+)" value="([^"]*)">/', $page, $inputs);
        $form = array_map(html_entity_decode(...), array_combine($inputs[1], $inputs[2]));
        $this->assertSame('1010.46', $form['amount'], 'the amount is not the payment\'s, in the two places senangPay asks for');
        $this->assertSame($payment->id, $form['order_id'], 'senangPay signs the order id back and no amount, so it has to say which payment was paid');
        $this->assertSame(hash_hmac('sha256', self::SECRET . $form['detail'] . '1010.46' . $payment->id, self::SECRET), $form['hash']);
        $this->assertStringContainsString('action="https://sandbox.senangpay.my/payment/100200300400500"', $page);
        Http::assertNothingSent();
    }

    /** senangPay's server has no page of the shop's to take a token from. Its signature is what says who is posting. */
    public function test_the_notification_is_let_in_without_a_token_of_the_shops(): void
    {
        $route = Route::getRoutes()->match(Request::create('/payment/senang-pay/callback', 'POST'));

        $this->assertContains(VerifyCsrfToken::class, $route->excludedMiddleware());
    }

    /** @param array<string, mixed> $return */
    private function comesBackWith(array $return): TestResponse
    {
        return $this->get('/payment/senang-pay/callback?' . http_build_query($return));
    }

    /** @param array<string, string> $return */
    private function notifies(array $return): TestResponse
    {
        return $this->posts('/payment/senang-pay/callback', $return);
    }

    /**
     * The fields senangPay sends back, signed as its guide's own example is: the secret and the four fields in this order, keyed with the secret.
     *
     * @param array<string, string> $changes
     * @return array<string, string>
     */
    private function aSignedReturn(PaymentRequest $payment, array $changes = [], string $secret = self::SECRET): array
    {
        $return = array_replace([
            'status_id' => '1', 'order_id' => $payment->id, 'transaction_id' => self::TRANSACTION, 'msg' => 'Payment_was_successful',
        ], $changes);

        return $return + ['hash' => hash_hmac('sha256', $secret . implode('', $return), $secret)];
    }
}
