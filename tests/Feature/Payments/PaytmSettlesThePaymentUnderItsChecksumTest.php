<?php

namespace Tests\Feature\Payments;

use App\Models\PaymentRequest;
use Illuminate\Http\Client\Request as SentRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Paytm posts a form when a payment is over, and what became of the payment is what it answers about the order of that form (D2-11).
 *
 * The form has to be under Paytm's checksum before anything is asked, and the order id is all that is taken from it. The order id is the payment's own id
 * and something new for every attempt, because Paytm takes an order id once.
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

    private const ORDER_STATUS = 'https://securestage.paytmpayments.com/v3/order/status';

    /** @var array<string, array<string, mixed>> what Paytm answers about each order it knows */
    private array $orders = [];

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake([self::ORDER_STATUS => fn (SentRequest $asked) => Http::response(
            $this->orders[$asked['body']['orderId']] ?? ['body' => ['resultInfo' => ['resultStatus' => 'NO_RECORD_FOUND', 'resultCode' => '331']]],
        )]);
    }

    public function test_a_payment_paytm_took_is_settled_once_by_its_own_transaction(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->paytmTook($payment);

        $this->assertShowsSuccess($this->returnsTo($payment, $this->aSignedForm($payment)));

        $this->assertSettledOnceBy($payment, self::TRANSACTION);
    }

    /** Paytm reads the question under a signature over its body, and answers it about this shop's order and no other. */
    public function test_paytm_is_asked_once_about_the_order_of_the_form_under_the_shops_signature(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->paytmTook($payment);

        $this->assertShowsSuccess($this->returnsTo($payment, $this->aSignedForm($payment)));

        $asked = $this->whatWasSentTo(self::ORDER_STATUS);
        $body = json_encode(['mid' => 'LavkooOfTheTest', 'orderId' => $this->anOrderOf($payment)], JSON_UNESCAPED_SLASHES);
        $this->assertSame('POST', $asked->method());
        $this->assertStringStartsWith('{"body":' . $body . ',"head":', $asked->body(), 'Paytm checks the signature over the body as it was sent');
        $this->assertTrue($this->isTheSignatureOf($body, $asked['head']['signature']), 'Paytm refuses a question whose signature does not hold');
    }

    public function test_a_shop_that_takes_real_payments_asks_the_paytm_that_takes_them(): void
    {
        DB::table('addon_settings')->where('key_name', self::GATEWAY)->update(['mode' => 'live', 'live_values' => json_encode(self::SETTINGS)]);
        $payment = $this->aWaitingTopUp();
        Http::fake(['https://secure.paytmpayments.com/v3/order/status' => Http::response($this->anAnswer($payment))]);

        $this->assertShowsSuccess($this->returnsTo($payment, $this->aSignedForm($payment)));

        $this->assertSettledOnceBy($payment, self::TRANSACTION);
    }

    /** @return array<string, array{array<string, string>}> what a form can say beside the order it is about */
    public static function whatAFormSays(): array
    {
        return [
            'another transaction' => [['TXNID' => '20261222111212800110168075507654321']],
            'another amount' => [['TXNAMOUNT' => '1.00']],
            'another currency' => [['CURRENCY' => 'USD']],
            'another outcome' => [['STATUS' => 'TXN_FAILURE']],
        ];
    }

    #[DataProvider('whatAFormSays')]
    public function test_the_payment_is_concluded_by_paytms_answer_and_not_by_the_form(array $signed): void
    {
        $payment = $this->aWaitingTopUp();
        $this->paytmTook($payment);

        $this->assertShowsSuccess($this->returnsTo($payment, $this->aSignedForm($payment, $signed)));

        $this->assertSettledOnceBy($payment, self::TRANSACTION);
    }

    /** @return array<string, array{array<string, string>}> */
    public static function anOrderPaytmDoesNotKnow(): array
    {
        return [
            'as paid' => [['ORDERID' => '1766412311']], 'as failed' => [['ORDERID' => '1766412311', 'STATUS' => 'TXN_FAILURE']],
            'something that is no order id' => [['ORDERID' => 'an order|id']], 'no order id' => [['ORDERID' => '']],
        ];
    }

    #[DataProvider('anOrderPaytmDoesNotKnow')]
    public function test_a_form_about_an_order_paytm_does_not_know_neither_settles_nor_fails(array $signed): void
    {
        $payment = $this->aWaitingTopUp();

        $this->assertShowsFailure($this->returnsTo($payment, $this->aSignedForm($payment, $signed)));

        $this->assertStillWaiting($payment);
    }

    public function test_nothing_is_asked_about_something_that_is_no_order_id(): void
    {
        $payment = $this->aWaitingTopUp();

        foreach (['', 'an order|id', str_repeat('9', 51)] as $orderId) {
            $this->assertShowsFailure($this->returnsTo($payment, $this->aSignedForm($payment, ['ORDERID' => $orderId])));
        }

        Http::assertNothingSent();
    }

    /** An answer about another order says nothing about this one. */
    public function test_an_answer_about_another_order_neither_settles_nor_fails(): void
    {
        $payment = $this->aWaitingTopUp();
        foreach (['TXN_SUCCESS', 'TXN_FAILURE'] as $status) {
            $this->orders[$this->anOrderOf($payment)] = $this->anAnswer($payment, [
                'orderId' => $payment->id . '-another1', 'resultInfo' => ['resultStatus' => $status],
            ]);

            $this->assertShowsFailure($this->returnsTo($payment, $this->aSignedForm($payment)));
        }

        $this->assertStillWaiting($payment);
    }

    #[DataProvider('noAnswerAtAll')]
    public function test_a_question_paytm_does_not_answer_neither_settles_nor_fails_and_is_left_in_the_log(callable $answer): void
    {
        DB::table('addon_settings')->where('key_name', self::GATEWAY)->update(['mode' => 'live', 'live_values' => json_encode(self::SETTINGS)]);
        $payment = $this->aWaitingTopUp();
        Http::fake(['https://secure.paytmpayments.com/v3/order/status' => $answer()]);
        Log::spy();

        $this->assertShowsFailure($this->returnsTo($payment, $this->aSignedForm($payment)));

        $this->assertStillWaiting($payment);
        $this->assertLeftOpenInTheLog($payment, reference: $this->anOrderOf($payment), status: '');
    }

    /** A checksum is over what was sent, and this application trims what it is sent and turns an empty field into none. */
    public function test_the_checksum_is_checked_over_the_form_as_it_was_sent(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->paytmTook($payment);

        $this->assertShowsSuccess($this->returnsTo($payment, $this->aSignedForm($payment, ['RESPMSG' => ' Txn Success ', 'BANKNAME' => ''])));

        $this->assertSettledOnceBy($payment, self::TRANSACTION);
    }

    /** PHP keeps no original of a form sent in parts, so the fields are read from what it made of it. */
    public function test_a_form_that_is_sent_in_parts_is_read_as_well(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->paytmTook($payment);

        $this->assertShowsSuccess($this->call(
            'POST', '/payment/paytm/response?payment_id=' . $payment->id, $this->aSignedForm($payment), [], [],
            ['CONTENT_TYPE' => 'multipart/form-data; boundary=part'],
        ));

        $this->assertSettledOnceBy($payment, self::TRANSACTION);
    }

    /** @return array<string, array{array<string, string>}> what Paytm answers about a payment of 100.00 rupees */
    public static function anotherSum(): array
    {
        return ['less' => [['txnAmount' => '99.99']], 'more' => [['txnAmount' => '100.01']]];
    }

    #[DataProvider('anotherSum')]
    public function test_an_answer_of_another_sum_neither_settles_the_payment_nor_fails_it(array $answered): void
    {
        $payment = $this->aWaitingTopUp();
        $this->orders[$this->anOrderOf($payment)] = $this->anAnswer($payment, $answered);

        $this->assertShowsFailure($this->returnsTo($payment, $this->aSignedForm($payment)));

        $this->assertStillWaiting($payment);
        $this->assertNothingWasCredited();
    }

    /** @return array<string, array{string}> */
    public static function anOutcome(): array
    {
        return ['the money was taken' => ['TXN_SUCCESS'], 'the money was not taken' => ['TXN_FAILURE']];
    }

    /** @return array<string, array{array<string, string>, string}> what an answer can leave out, and what is left to look the payment up by */
    public static function whatAnAnswerLeavesOut(): array
    {
        return ['how much' => [['txnAmount' => ''], self::TRANSACTION], 'which transaction' => [['txnId' => ''], '-aBcD1234']];
    }

    /** An answer that says the money was taken, and not how much or by which transaction, confirms nothing. */
    #[DataProvider('whatAnAnswerLeavesOut')]
    public function test_an_answer_that_leaves_out_what_was_taken_is_an_outcome_that_is_not_known(array $answered, string $reference): void
    {
        $payment = $this->aWaitingTopUp();
        $this->orders[$this->anOrderOf($payment)] = $this->anAnswer($payment, $answered);
        Log::spy();

        $this->assertShowsFailure($this->returnsTo($payment, $this->aSignedForm($payment)));

        $this->assertStillWaiting($payment);
        $this->assertLeftOpenInTheLog($payment, reference: $reference === self::TRANSACTION ? $reference : $payment->id . $reference, status: 'TXN_SUCCESS');
        Log::shouldNotHaveReceived('critical');
    }

    /** Paytm answers with a figure and no currency, and it is rupees. */
    public function test_a_payment_that_was_never_in_rupees_is_not_settled_by_them(): void
    {
        $payment = $this->aWaitingTopUp(currency: 'USD');
        $this->paytmTook($payment);

        $this->assertShowsFailure($this->returnsTo($payment, $this->aSignedForm($payment)));

        $this->assertStillWaiting($payment);
    }

    #[DataProvider('anOutcome')]
    public function test_a_form_about_another_payment_neither_settles_nor_fails_either_of_them(string $status): void
    {
        $payment = $this->aWaitingTopUp();
        $another = $this->aWaitingTopUp();
        $this->orders[$this->anOrderOf($another)] = $this->anAnswer($another, ['resultInfo' => ['resultStatus' => $status]]);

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
        $this->orders['1766412311'] = $this->anAnswer($first, ['orderId' => '1766412311']);

        $this->assertShowsSuccess($this->returnsTo($first, $form));
        $this->assertShowsFailure($this->returnsTo($second, $form));

        $this->assertSettledOnceBy($first, self::TRANSACTION);
        $this->assertStillWaiting($second);
    }

    public function test_a_refusal_in_paytms_own_word_fails_the_payment(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->orders[$this->anOrderOf($payment)] = $this->anAnswer($payment, ['resultInfo' => ['resultStatus' => 'TXN_FAILURE', 'resultCode' => '227']]);

        $this->assertShowsFailure($this->returnsTo($payment, $this->aSignedForm($payment, ['STATUS' => 'TXN_FAILURE', 'RESPCODE' => '227'])));

        $this->assertRefusedOnce($payment);
    }

    /** A refusal carries no money to tell one payment from another by. */
    public function test_a_refusal_that_names_no_payment_fails_none(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->orders['1766412311'] = $this->anAnswer($payment, ['orderId' => '1766412311', 'resultInfo' => ['resultStatus' => 'TXN_FAILURE']]);

        $this->assertShowsFailure($this->returnsTo($payment, $this->aSignedForm($payment, ['STATUS' => 'TXN_FAILURE', 'ORDERID' => '1766412311'])));

        $this->assertStillWaiting($payment);
    }

    /** Paytm says the same word of a question it does not take up, and then it names no transaction. */
    public function test_a_question_paytm_did_not_take_up_fails_nothing(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->orders[$this->anOrderOf($payment)] = $this->anAnswer($payment, [
            'txnId' => '', 'resultInfo' => ['resultStatus' => 'TXN_FAILURE', 'resultCode' => '334'],
        ]);

        $this->assertShowsFailure($this->returnsTo($payment, $this->aSignedForm($payment)));

        $this->assertStillWaiting($payment);
    }

    /** @return array<string, array{string}> */
    public static function anOutcomeThatIsNotKnownYet(): array
    {
        return [
            'on its way' => ['PENDING'], 'an order that is not there yet' => ['NO_RECORD_FOUND'],
            'a word Paytm has not got' => ['SUCCESS'], 'no word at all' => [''],
        ];
    }

    #[DataProvider('anOutcomeThatIsNotKnownYet')]
    public function test_an_outcome_that_is_not_known_yet_neither_settles_nor_fails_and_is_left_in_the_log(string $status): void
    {
        $payment = $this->aWaitingTopUp();
        $this->orders[$this->anOrderOf($payment)] = $this->anAnswer($payment, ['resultInfo' => ['resultStatus' => $status]]);
        Log::spy();

        $this->assertShowsFailure($this->returnsTo($payment, $this->aSignedForm($payment)));

        $this->assertStillWaiting($payment);
        $this->assertLeftOpenInTheLog($payment, reference: self::TRANSACTION, status: $status);
    }

    public function test_a_checksum_that_does_not_hold_is_left_in_the_log(): void
    {
        $payment = $this->aWaitingTopUp();
        Log::spy();

        $this->assertShowsFailure($this->returnsTo($payment, $this->aSignedForm($payment, key: 'KeyOfAnotherShop')));
        $this->assertShowsFailure($this->returnsTo($payment, []));

        $this->assertStillWaiting($payment);
        $this->assertSaidNotToHoldInTheLog($payment, reference: self::TRANSACTION);
    }

    public function test_a_form_that_paytm_did_not_sign_neither_settles_nor_fails(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->paytmTook($payment);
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
        Http::assertNothingSent();
    }

    /** Without the merchant's key there is nothing to check a checksum with. */
    public function test_a_shop_that_saved_no_merchant_key_settles_nothing(): void
    {
        $this->theOperatorSaved(settings: array_replace(self::SETTINGS, ['merchant_key' => '']));
        $payment = $this->aWaitingTopUp();
        $this->paytmTook($payment);

        $this->assertShowsFailure($this->returnsTo($payment, $this->aSignedForm($payment, key: '')));

        $this->assertStillWaiting($payment);
    }

    /** Paytm posts the same form from its own server and through the customer's browser, and a page can be opened again. */
    public function test_the_same_form_delivered_again_says_the_payment_succeeded_and_credits_nothing_more(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->paytmTook($payment);
        $form = $this->aSignedForm($payment);

        $this->assertShowsSuccess($this->returnsTo($payment, $form));
        $this->assertShowsSuccess($this->returnsTo($payment, $form));

        $this->assertSettledOnceBy($payment, self::TRANSACTION);
        Http::assertSentCount(1);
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
        $this->orders[$started['ORDER_ID']] = $this->anAnswer($payment, ['orderId' => $started['ORDER_ID'], 'txnAmount' => $started['TXN_AMOUNT']]);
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

    /** The order id of an attempt at this payment. */
    private function anOrderOf(PaymentRequest $payment): string
    {
        return $payment->id . '-aBcD1234';
    }

    private function paytmTook(PaymentRequest $payment): void
    {
        $this->orders[$this->anOrderOf($payment)] = $this->anAnswer($payment);
    }

    /**
     * What Paytm answers about an order, in the fields its documentation prints: a figure in rupees, and no currency.
     *
     * @param array<string, mixed> $changes
     * @return array<string, mixed>
     */
    private function anAnswer(PaymentRequest $payment, array $changes = []): array
    {
        return ['head' => ['version' => 'v1', 'signature' => 'of-the-answer'], 'body' => array_replace([
            'resultInfo' => ['resultStatus' => 'TXN_SUCCESS', 'resultCode' => '01', 'resultMsg' => 'Txn Success'],
            'txnId' => self::TRANSACTION, 'bankTxnId' => '635812345678', 'orderId' => $this->anOrderOf($payment), 'txnAmount' => '100.00', 'txnType' => 'SALE',
            'gatewayName' => 'PPBLC', 'mid' => 'LavkooOfTheTest', 'paymentMode' => 'UPI', 'refundAmt' => '0.00', 'txnDate' => '2026-12-22 14:05:11.0',
        ], $changes)];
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
            'ORDERID' => $this->anOrderOf($payment), 'MID' => 'LavkooOfTheTest', 'TXNID' => self::TRANSACTION, 'TXNAMOUNT' => '100.00', 'PAYMENTMODE' => 'UPI',
            'CURRENCY' => 'INR', 'TXNDATE' => '2026-12-22 14:05:11.0', 'STATUS' => 'TXN_SUCCESS', 'RESPCODE' => '01', 'RESPMSG' => 'Txn Success',
            'GATEWAYNAME' => 'PPBLC', 'BANKTXNID' => '635812345678', 'BANKNAME' => '',
        ], $changes);
        ksort($form);

        return $form + ['CHECKSUMHASH' => $this->checksum($form, salt: 'aB3d', key: $key)];
    }

    private function isTheSignatureOf(string $body, string $signature): bool
    {
        $salt = substr((string) openssl_decrypt($signature, 'AES-128-CBC', self::MERCHANT_KEY, 0, '@@@@&&&&####$$$$'), -4);

        return $this->checksum([$body], salt: $salt, key: self::MERCHANT_KEY) === $signature;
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
