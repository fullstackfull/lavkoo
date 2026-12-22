<?php

namespace Tests\Feature\Payments;

use App\Models\PaymentRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Paytm posts what became of a payment under a checksum, and that is its whole answer (D2-11).
 *
 * The checksum covers the order id, the outcome, the amount and the currency together, so each of them is Paytm's word and the address the form is posted
 * to is nobody's. The order id is the payment's own id and something new for every attempt, because Paytm takes an order id once.
 */
class PaytmSettlesThePaymentUnderItsChecksumTest extends GatewayTopUpTestCase
{
    protected const GATEWAY = 'paytm';

    protected const CURRENCY = 'INR';

    /** Sixteen characters, as Paytm's keys are: it is the key of an AES-128 cipher. */
    private const MERCHANT_KEY = 'KeyOfThisTest016';

    protected const SETTINGS = [
        'merchant_key' => self::MERCHANT_KEY, 'merchant_id' => 'LavkooOfTheTest', 'merchant_website_link' => 'WEBSTAGING', 'refund_url' => '',
    ];

    private const TRANSACTION = '20261222111212800110168075501234567';

    public function test_a_payment_paytm_took_is_settled_once_by_its_own_transaction(): void
    {
        $payment = $this->aWaitingTopUp();

        $this->assertShowsSuccess($this->returnsTo($payment, $this->aSignedForm($payment)));

        $this->assertSettledOnceBy($payment, self::TRANSACTION);
    }

    /** A checksum is over what was sent, and this application trims what it is sent and turns an empty field into none. */
    public function test_the_checksum_is_checked_over_the_form_as_it_was_sent(): void
    {
        $payment = $this->aWaitingTopUp();

        $this->assertShowsSuccess($this->returnsTo($payment, $this->aSignedForm($payment, ['RESPMSG' => ' Txn Success ', 'BANKNAME' => ''])));

        $this->assertSettledOnceBy($payment, self::TRANSACTION);
    }

    /** PHP keeps no original of a form sent in parts, so the fields are read from what it made of it. */
    public function test_a_form_that_is_sent_in_parts_is_read_as_well(): void
    {
        $payment = $this->aWaitingTopUp();

        $this->assertShowsSuccess($this->call(
            'POST', '/payment/paytm/response?payment_id=' . $payment->id, $this->aSignedForm($payment), [], [],
            ['CONTENT_TYPE' => 'multipart/form-data; boundary=part'],
        ));

        $this->assertSettledOnceBy($payment, self::TRANSACTION);
    }

    /** @return array<string, array{array<string, string>}> what Paytm signs about a payment of 100.00 rupees */
    public static function anotherSum(): array
    {
        return [
            'less' => [['TXNAMOUNT' => '99.99']],
            'more' => [['TXNAMOUNT' => '100.01']],
            'no amount' => [['TXNAMOUNT' => '']],
            'another currency' => [['CURRENCY' => 'USD']],
            'no currency' => [['CURRENCY' => '']],
            'no transaction' => [['TXNID' => '']],
        ];
    }

    #[DataProvider('anotherSum')]
    public function test_a_form_of_another_sum_neither_settles_the_payment_nor_fails_it(array $signed): void
    {
        $payment = $this->aWaitingTopUp();

        $this->assertShowsFailure($this->returnsTo($payment, $this->aSignedForm($payment, $signed)));

        $this->assertStillWaiting($payment);
        $this->assertNothingWasCredited();
    }

    /** @return array<string, array{string}> */
    public static function anOutcome(): array
    {
        return ['the money was taken' => ['TXN_SUCCESS'], 'the money was not taken' => ['TXN_FAILURE']];
    }

    #[DataProvider('anOutcome')]
    public function test_a_form_about_another_payment_neither_settles_nor_fails_either_of_them(string $status): void
    {
        $payment = $this->aWaitingTopUp();
        $another = $this->aWaitingTopUp();

        $this->assertShowsFailure($this->returnsTo($payment, $this->aSignedForm($another, ['STATUS' => $status])));

        $this->assertStillWaiting($payment);
        $this->assertStillWaiting($another);
    }

    /** A payment that was started before its id was its order id comes back with the second it was started in. */
    public function test_one_transaction_settles_one_payment_where_the_order_id_names_none(): void
    {
        $first = $this->aWaitingTopUp();
        $second = $this->aWaitingTopUp();
        $form = $this->aSignedForm($first, ['ORDERID' => '1766412311']);

        $this->assertShowsSuccess($this->returnsTo($first, $form));
        $this->assertShowsFailure($this->returnsTo($second, $form));

        $this->assertSettledOnceBy($first, self::TRANSACTION);
        $this->assertStillWaiting($second);
    }

    public function test_a_refusal_in_paytms_own_word_fails_the_payment(): void
    {
        $payment = $this->aWaitingTopUp();

        $this->assertShowsFailure($this->returnsTo($payment, $this->aSignedForm($payment, [
            'STATUS' => 'TXN_FAILURE', 'RESPCODE' => '227', 'RESPMSG' => 'Your payment has been declined by your bank.',
        ])));

        $this->assertRefusedOnce($payment);
    }

    /** A refusal carries no money to tell one payment from another by. */
    public function test_a_refusal_that_names_no_payment_fails_none(): void
    {
        $payment = $this->aWaitingTopUp();

        $this->assertShowsFailure($this->returnsTo($payment, $this->aSignedForm($payment, ['STATUS' => 'TXN_FAILURE', 'ORDERID' => '1766412311'])));

        $this->assertStillWaiting($payment);
    }

    /** @return array<string, array{array<string, string>}> */
    public static function anOutcomeThatIsNotKnownYet(): array
    {
        return [
            'on its way' => [['STATUS' => 'PENDING', 'RESPCODE' => '402', 'RESPMSG' => 'Looks like the payment is not complete.']],
            'a word Paytm has not got' => [['STATUS' => 'SUCCESS']],
            'no word at all' => [['STATUS' => '']],
        ];
    }

    #[DataProvider('anOutcomeThatIsNotKnownYet')]
    public function test_an_outcome_that_is_not_known_yet_neither_settles_nor_fails(array $signed): void
    {
        $payment = $this->aWaitingTopUp();

        $this->assertShowsFailure($this->returnsTo($payment, $this->aSignedForm($payment, $signed)));

        $this->assertStillWaiting($payment);
    }

    public function test_a_form_that_paytm_did_not_sign_neither_settles_nor_fails(): void
    {
        $payment = $this->aWaitingTopUp();
        $signed = $this->aSignedForm($payment, ['STATUS' => 'TXN_FAILURE']);

        foreach ([
            'nothing' => [],
            'no checksum' => array_diff_key($this->aSignedForm($payment), ['CHECKSUMHASH' => true]),
            'something that is no checksum' => array_replace($this->aSignedForm($payment), ['CHECKSUMHASH' => 'not-a-checksum']),
            'the checksum of another key' => $this->aSignedForm($payment, key: 'KeyOfAnotherShop'),
            'a field that was changed after it was signed' => array_replace($signed, ['STATUS' => 'TXN_SUCCESS']),
            'a field that is a list' => array_replace($signed, ['STATUS' => ['TXN_SUCCESS']]),
        ] as $form) {
            $this->assertShowsFailure($this->returnsTo($payment, $form));
        }

        $this->assertStillWaiting($payment);
    }

    /** Without the merchant's key there is nothing to check a checksum with. */
    public function test_a_shop_that_saved_no_merchant_key_settles_nothing(): void
    {
        $this->theOperatorSaved(settings: array_replace(self::SETTINGS, ['merchant_key' => '']));
        $payment = $this->aWaitingTopUp();

        $this->assertShowsFailure($this->returnsTo($payment, $this->aSignedForm($payment, key: '')));

        $this->assertStillWaiting($payment);
    }

    /** Paytm posts the same form from its own server and through the customer's browser, and a page can be opened again. */
    public function test_the_same_form_delivered_again_says_the_payment_succeeded_and_credits_nothing_more(): void
    {
        $payment = $this->aWaitingTopUp();
        $form = $this->aSignedForm($payment);

        $this->assertShowsSuccess($this->returnsTo($payment, $form));
        $this->assertShowsSuccess($this->returnsTo($payment, $form));

        $this->assertSettledOnceBy($payment, self::TRANSACTION);
    }

    public function test_a_return_that_names_no_payment_of_this_shop_is_answered(): void
    {
        $payment = $this->aWaitingTopUp();
        $form = $this->aSignedForm($payment);
        DB::table('payment_requests')->delete();

        $this->assertShowsFailure($this->returnsTo($payment, $form));
        $this->assertShowsFailure($this->posts('/payment/paytm/response', $form));
        $this->assertNothingWasCredited();
    }

    public function test_a_payment_is_started_at_its_amount_and_under_its_id(): void
    {
        $payment = $this->aWaitingTopUp(amount: 1010.456);

        $form = $this->theFormOf($payment);

        $this->assertSame('1010.46', $form['TXN_AMOUNT'], 'the amount is not the payment\'s, in the two places the rupee has');
        $this->assertSame('LavkooOfTheTest', $form['MID']);
        $this->assertStringStartsWith($payment->id . '-', $form['ORDER_ID'], 'the order id Paytm reports back does not say which payment the money is for');
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9@_.-]{1,50}$/', $form['ORDER_ID'], 'Paytm takes fifty characters of these and no more');
        $this->assertStringEndsWith('/payment/paytm/response?payment_id=' . $payment->id, $form['CALLBACK_URL']);
        $this->assertTrue($this->isSignedWith(self::MERCHANT_KEY, $form), 'Paytm refuses a form whose checksum does not hold');
        Http::assertNothingSent();
    }

    /** What was asked for, order id and amount alike, is what comes back and settles. */
    public function test_a_payment_settles_under_the_order_id_and_the_amount_it_was_started_with(): void
    {
        $payment = $this->aWaitingTopUp(amount: 1010.456);
        $started = $this->theFormOf($payment);

        $form = $this->aSignedForm($payment, ['ORDERID' => $started['ORDER_ID'], 'TXNAMOUNT' => $started['TXN_AMOUNT']]);
        $this->assertShowsSuccess($this->returnsTo($payment, $form));

        $this->assertSettledOnceBy($payment, self::TRANSACTION);
    }

    public function test_a_customer_who_tries_again_starts_the_same_payment_under_a_new_order_id(): void
    {
        $payment = $this->aWaitingTopUp();

        $this->assertNotSame($this->theFormOf($payment)['ORDER_ID'], $this->theFormOf($payment)['ORDER_ID'], 'Paytm refuses an order id it has seen');
    }

    /** Paytm is told a figure and takes it in rupees, so a payment in another currency could be paid for and never settled. */
    public function test_a_payment_in_another_currency_is_not_started(): void
    {
        $payment = $this->aWaitingTopUp(currency: 'USD');

        $this->assertShowsFailure($this->get('/payment/paytm/pay?payment_id=' . $payment->id));

        $this->assertStillWaiting($payment);
    }

    /** @param array<string, mixed> $form */
    private function returnsTo(PaymentRequest $payment, array $form): TestResponse
    {
        return $this->posts('/payment/paytm/response?payment_id=' . $payment->id, $form);
    }

    /** @return array<string, string> the form the customer's browser takes to Paytm */
    private function theFormOf(PaymentRequest $payment): array
    {
        $page = $this->get('/payment/paytm/pay?payment_id=' . $payment->id)->assertOk()->getContent();
        preg_match_all('/<input type="hidden" name="([^"]+)" value="([^"]*)">/', (string) $page, $inputs);

        return array_map(html_entity_decode(...), array_combine($inputs[1], $inputs[2]));
    }

    /**
     * The form Paytm posts, in the fields its documentation prints, under its checksum.
     *
     * @param array<string, string> $changes
     * @return array<string, string>
     */
    private function aSignedForm(PaymentRequest $payment, array $changes = [], string $key = self::MERCHANT_KEY): array
    {
        $form = array_replace([
            'ORDERID' => $payment->id . '-aBcD1234', 'MID' => 'LavkooOfTheTest', 'TXNID' => self::TRANSACTION, 'TXNAMOUNT' => '100.00', 'PAYMENTMODE' => 'UPI',
            'CURRENCY' => 'INR', 'TXNDATE' => '2026-12-22 14:05:11.0', 'STATUS' => 'TXN_SUCCESS', 'RESPCODE' => '01', 'RESPMSG' => 'Txn Success',
            'GATEWAYNAME' => 'PPBLC', 'BANKTXNID' => '635812345678', 'BANKNAME' => '',
        ], $changes);
        ksort($form);

        return $form + ['CHECKSUMHASH' => $this->checksum($form, salt: 'aB3d', key: $key)];
    }

    /** @param array<string, string> $form */
    private function isSignedWith(string $key, array $form): bool
    {
        $checksum = $form['CHECKSUMHASH'];
        unset($form['CHECKSUMHASH']);
        ksort($form);
        $salt = substr((string) openssl_decrypt($checksum, 'AES-128-CBC', $key, 0, '@@@@&&&&####$$$$'), -4);

        return $this->checksum($form, salt: $salt, key: $key) === $checksum;
    }

    /**
     * Paytm's checksum: the values by the order of their names, a salt, and the digest of both under the merchant key.
     *
     * @param array<string, string> $form
     */
    private function checksum(array $form, string $salt, string $key): string
    {
        return (string) openssl_encrypt(hash('sha256', implode('|', $form) . '|' . $salt) . $salt, 'AES-128-CBC', $key, 0, '@@@@&&&&####$$$$');
    }
}
