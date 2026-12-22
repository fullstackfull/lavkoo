<?php

namespace Tests\Feature\Payments;

use App\Models\PaymentRequest;
use App\Services\Payments\CurrencyMinorUnit;
use Illuminate\Http\Client\Request as SentRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * SSLCommerz posts the customer back to the shop with a signed form, and is asked itself what the payment came to (D2-11).
 *
 * The signature says the form is SSLCommerz's. Its answer to the validation call says which payment the money was for, how much it was and in which
 * currency, and that answer settles. The reference a payment may be started with is thirty characters, which a payment's id is longer than, so the id goes
 * and comes back in `value_a`.
 */
class SslCommerzSettlesWhatItsValidationCallConfirmsTest extends GatewayTopUpTestCase
{
    protected const GATEWAY = 'ssl_commerz';

    protected const CURRENCY = 'BDT';

    private const STORE_PASSWORD = 'the-store-password-of-the-test';

    protected const SETTINGS = ['store_id' => 'lavkootestbox', 'store_password' => self::STORE_PASSWORD];

    private const START = 'https://sandbox.sslcommerz.com/gwprocess/v4/api.php';

    private const VALIDATION = 'https://sandbox.sslcommerz.com/validator/api/validationserverAPI.php';

    private const REFERENCE = 'k3Jx0mQv7TzR1yBnE5WcL8uHsG2dPa';

    private const VALIDATION_ID = '2612221405111AbCdEfGhIjKlM';

    /** @return array<string, array{string}> the second is what SSLCommerz says when the same payment is asked about again */
    public static function theWordsForMoneyItTook(): array
    {
        return ['asked for the first time' => ['VALID'], 'asked again' => ['VALIDATED']];
    }

    #[DataProvider('theWordsForMoneyItTook')]
    public function test_a_payment_the_validation_call_confirms_is_settled_once(string $status): void
    {
        $payment = $this->aWaitingTopUp();
        $this->sslCommerzAnswers($payment, ['status' => $status]);

        $this->assertShowsSuccess($this->returnsFrom('success', $payment, $this->aSignedForm($payment)));

        $this->assertSettledOnceBy($payment, self::REFERENCE);
        parse_str((string) parse_url($this->whatWasSentTo(self::VALIDATION)->url(), PHP_URL_QUERY), $question);
        $this->assertSame([
            'val_id' => self::VALIDATION_ID, 'store_id' => 'lavkootestbox', 'store_passwd' => self::STORE_PASSWORD, 'v' => '1', 'format' => 'json',
        ], $question);
    }

    /** SSLCommerz settles with the shop in taka whatever a payment was in, and states both figures. */
    public function test_a_payment_in_another_currency_is_compared_as_it_was_started_and_not_as_it_was_converted(): void
    {
        $this->theShopSellsIn(currency: 'USD');
        $payment = $this->aWaitingTopUp(currency: 'USD');
        $this->sslCommerzAnswers($payment, [
            'amount' => '12000.00', 'currency' => 'BDT', 'currency_type' => 'USD', 'currency_amount' => '100.00', 'currency_rate' => '120.0000',
        ]);

        $this->assertShowsSuccess($this->returnsFrom('success', $payment, $this->aSignedForm($payment)));

        $this->assertSettledOnceBy($payment, self::REFERENCE);
    }

    /** @return array<string, array{bool, string, string}> is a currency counted in its own places, what 10.234 dinars are asked for as, another sum */
    public static function howADinarIsCounted(): array
    {
        return ['in hundredths, as shipped' => [false, '10.23', '10.24'], 'in fils' => [true, '10.234', '10.23']];
    }

    /** What is asked for and what the answer is compared with come from one place, so a currency of three decimals is counted one way on both sides. */
    #[DataProvider('howADinarIsCounted')]
    public function test_what_is_asked_for_is_what_an_answer_is_compared_with(bool $inItsOwnPlaces, string $asked, string $another): void
    {
        config([CurrencyMinorUnit::SWITCH => $inItsOwnPlaces]);
        $this->theShopSellsIn(currency: 'KWD');
        $payment = $this->aWaitingTopUp(amount: 10.234, currency: 'KWD');
        $answers = array_map(
            fn (string $amount): mixed => Http::response($this->aValidation($payment, ['currency_type' => 'KWD', 'currency_amount' => $amount]), 200),
            [$another, $asked],
        );
        Http::fake([
            self::START => Http::response(['status' => 'SUCCESS', 'GatewayPageURL' => 'https://sandbox.sslcommerz.com/EasyCheckOut/test'], 200),
            self::VALIDATION . '*' => static function () use (&$answers): mixed {
                return array_shift($answers);
            },
        ]);

        $this->get('/payment/sslcommerz/pay?payment_id=' . $payment->id);
        $this->assertSame($asked, (string) collect($this->whatWasSentTo(self::START)->data())->pluck('contents', 'name')['total_amount']);

        $this->assertShowsFailure($this->returnsFrom('success', $payment, $this->aSignedForm($payment)));
        $this->assertStillWaiting($payment);
        $this->assertShowsSuccess($this->returnsFrom('success', $payment, $this->aSignedForm($payment)));
        $this->assertSettledOnceBy($payment, self::REFERENCE);
    }

    /** @return array<string, array{array<string, string>}> what the validation call says of a payment of 100.00 taka */
    public static function anotherSum(): array
    {
        return [
            'less' => [['currency_amount' => '99.99']],
            'more' => [['currency_amount' => '100.01']],
            'no amount' => [['currency_amount' => '']],
            'another currency' => [['currency_type' => 'USD']],
            'no currency' => [['currency_type' => '']],
        ];
    }

    #[DataProvider('anotherSum')]
    public function test_an_answer_of_another_sum_neither_settles_the_payment_nor_fails_it(array $answered): void
    {
        $payment = $this->aWaitingTopUp();
        $this->sslCommerzAnswers($payment, $answered);

        $this->assertShowsFailure($this->returnsFrom('success', $payment, $this->aSignedForm($payment)));

        $this->assertStillWaiting($payment);
        $this->assertNothingWasCredited();
    }

    public function test_an_answer_about_another_payment_settles_neither_of_them(): void
    {
        $payment = $this->aWaitingTopUp();
        $another = $this->aWaitingTopUp();
        $this->sslCommerzAnswers($another);

        $this->assertShowsFailure($this->returnsFrom('success', $payment, $this->aSignedForm($another)));

        $this->assertStillWaiting($payment);
        $this->assertStillWaiting($another);
    }

    /** A payment that was started before its id travelled in `value_a` comes back with the word that did. */
    public function test_one_transaction_settles_one_payment_where_the_answer_names_none(): void
    {
        $first = $this->aWaitingTopUp();
        $second = $this->aWaitingTopUp();
        $form = $this->aSignedForm($first, ['value_a' => 'ref001']);
        $this->sslCommerzAnswers($first, ['value_a' => 'ref001']);

        $this->assertShowsSuccess($this->returnsFrom('success', $first, $form));
        $this->assertShowsFailure($this->returnsFrom('success', $second, $form));

        $this->assertSettledOnceBy($first, self::REFERENCE);
        $this->assertStillWaiting($second);
    }

    /** @return array<string, array{string, string}> */
    public static function theWordsForMoneyItDidNotTake(): array
    {
        return ['the card was refused' => ['failed', 'FAILED'], 'the customer gave up' => ['canceled', 'CANCELLED']];
    }

    #[DataProvider('theWordsForMoneyItDidNotTake')]
    public function test_a_signed_refusal_fails_the_payment_it_names(string $address, string $status): void
    {
        $payment = $this->aWaitingTopUp();

        $this->assertShowsFailure($this->returnsFrom($address, $payment, $this->aSignedForm($payment, ['status' => $status])));

        $this->assertRefusedOnce($payment);
        Http::assertNothingSent();
    }

    /** A front end of its own is told a cancelled payment from a failed one, which the shop's own page does not tell apart. */
    public function test_a_front_end_that_is_sent_a_flag_is_told_that_the_customer_gave_up(): void
    {
        $payment = $this->aWaitingTopUp();
        DB::table('payment_requests')->where('id', $payment->id)->update(['external_redirect_link' => 'https://app.example.test/paid']);

        $this->returnsFrom('canceled', $payment, $this->aSignedForm($payment, ['status' => 'CANCELLED']))
            ->assertRedirectContains('app.example.test/paid?flag=cancel');

        $this->assertRefusedOnce($payment);
    }

    /** A refusal carries no money to tell one payment from another by, so it is one only of the payment it names. */
    public function test_a_refusal_that_is_unsigned_or_does_not_name_the_payment_fails_nothing(): void
    {
        $payment = $this->aWaitingTopUp();
        $another = $this->aWaitingTopUp();

        $this->assertShowsFailure($this->returnsFrom('failed', $payment, []));
        $this->assertShowsFailure($this->returnsFrom('failed', $payment, ['status' => 'FAILED', 'value_a' => $payment->id]));
        $this->assertShowsFailure($this->returnsFrom('failed', $payment, $this->aSignedForm($another, ['status' => 'FAILED'])));
        $this->assertShowsFailure($this->returnsFrom('failed', $payment, $this->aSignedForm($payment, ['status' => 'FAILED', 'value_a' => 'ref001'])));
        $this->assertShowsFailure($this->returnsFrom('failed', $payment, $this->aSignedForm($payment, ['status' => 'PENDING'])));

        $this->assertStillWaiting($payment);
        $this->assertStillWaiting($another);
    }

    #[DataProvider('noAnswerAtAll')]
    public function test_a_validation_call_that_is_not_answered_decides_nothing(callable $answer): void
    {
        $payment = $this->aWaitingTopUp();
        Http::fake([self::VALIDATION . '*' => $answer()]);
        Log::spy();

        $this->assertShowsFailure($this->returnsFrom('success', $payment, $this->aSignedForm($payment)));

        $this->assertLeftOpenInTheLog($payment, reference: self::REFERENCE, status: '');
        $this->assertStillWaiting($payment);
        $this->assertNothingWasCredited();
    }

    /** @return array<string, array{string}> statuses of the validation call, all of which are about the question */
    public static function aStatusThatConfirmsNothing(): array
    {
        return ['an id it does not know' => ['INVALID_TRANSACTION'], 'on its way' => ['PENDING'], 'a word it has not got' => ['success'], 'none' => ['']];
    }

    #[DataProvider('aStatusThatConfirmsNothing')]
    public function test_a_status_that_is_no_confirmation_neither_settles_nor_fails(string $status): void
    {
        $payment = $this->aWaitingTopUp();
        $this->sslCommerzAnswers($payment, ['status' => $status]);
        Log::spy();

        $this->assertShowsFailure($this->returnsFrom('success', $payment, $this->aSignedForm($payment)));

        $this->assertStillWaiting($payment);
        $this->assertLeftOpenInTheLog($payment, reference: self::REFERENCE, status: $status);
    }

    public function test_a_form_that_is_not_signed_by_sslcommerz_asks_nothing_and_settles_nothing(): void
    {
        $payment = $this->aWaitingTopUp();
        $signed = $this->aSignedForm($payment);

        $this->assertShowsFailure($this->returnsFrom('success', $payment, []));
        $this->assertShowsFailure($this->returnsFrom('success', $payment, $this->aSignedForm($payment, password: 'the-password-of-another-store')));
        $this->assertShowsFailure($this->returnsFrom('success', $payment, array_replace($signed, ['val_id' => 'another'])));
        $this->assertShowsFailure($this->returnsFrom('success', $payment, $this->aSignedForm($payment, ['val_id' => '../../elsewhere?x='])));

        $this->assertStillWaiting($payment);
        Http::assertNothingSent();
    }

    public function test_a_signature_that_does_not_hold_is_left_in_the_log(): void
    {
        $payment = $this->aWaitingTopUp();
        Log::spy();

        $this->assertShowsFailure($this->returnsFrom('success', $payment, $this->aSignedForm($payment, password: 'the-password-of-another-store')));
        $this->assertShowsFailure($this->returnsFrom('success', $payment, []));

        $this->assertStillWaiting($payment);
        $this->assertSaidNotToHoldInTheLog($payment, reference: self::REFERENCE);
    }

    /** Without the store's password there is nothing to check a signature with. */
    public function test_a_shop_that_saved_no_store_password_settles_nothing(): void
    {
        $this->theOperatorSaved(settings: ['store_id' => 'lavkootestbox', 'store_password' => '']);
        $payment = $this->aWaitingTopUp();

        $this->assertShowsFailure($this->returnsFrom('success', $payment, $this->aSignedForm($payment, password: '')));

        $this->assertStillWaiting($payment);
        Http::assertNothingSent();
    }

    public function test_the_page_opened_again_says_the_payment_succeeded_and_credits_nothing_more(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->sslCommerzAnswers($payment);

        $this->assertShowsSuccess($this->returnsFrom('success', $payment, $this->aSignedForm($payment)));
        $this->assertShowsSuccess($this->returnsFrom('success', $payment, $this->aSignedForm($payment)));

        $this->assertSettledOnceBy($payment, self::REFERENCE);
        $this->whatWasSentTo(self::VALIDATION);
    }

    /** The second copy of the form arrives while the first is waiting for the validation call. */
    public function test_two_deliveries_of_one_form_that_overlap_settle_it_once_and_both_say_so(): void
    {
        $payment = $this->aWaitingTopUp();
        $form = $this->aSignedForm($payment);
        $deliveries = [];
        Http::fake([self::VALIDATION . '*' => function () use ($payment, $form, &$deliveries) {
            if ($deliveries === []) {
                $deliveries[] = null;
                $deliveries[0] = $this->returnsFrom('success', $payment, $form);
            }

            return Http::response($this->aValidation($payment), 200);
        }]);

        $deliveries[] = $this->returnsFrom('success', $payment, $form);

        array_map($this->assertShowsSuccess(...), $deliveries);
        $this->assertSettledOnceBy($payment, self::REFERENCE);
    }

    /** SSLCommerz took this money and asks the shop to look at the customer first, which is a person's to do. */
    public function test_a_payment_sslcommerz_marks_as_risky_is_settled_and_said_out_loud(): void
    {
        Log::spy();
        $payment = $this->aWaitingTopUp();
        $this->sslCommerzAnswers($payment, ['risk_level' => '1', 'risk_title' => 'Not Safe']);

        $this->assertShowsSuccess($this->returnsFrom('success', $payment, $this->aSignedForm($payment)));

        $this->assertSettledOnceBy($payment, self::REFERENCE);
        Log::shouldHaveReceived('warning')->with('ssl_commerz.payment_is_marked_risky', ['payment' => $payment->id, 'reference' => self::REFERENCE])->once();
    }

    public function test_a_return_that_names_no_payment_of_this_shop_is_answered_and_asks_nothing(): void
    {
        $payment = $this->aWaitingTopUp();
        $form = $this->aSignedForm($payment);
        DB::table('payment_requests')->delete();

        foreach (['success', 'failed', 'canceled'] as $address) {
            $this->assertShowsFailure($this->returnsFrom($address, $payment, $form));
            $this->assertShowsFailure($this->posts("/payment/sslcommerz/{$address}", $form));
        }

        Http::assertNothingSent();
    }

    public function test_a_payment_is_started_at_its_amount_in_its_currency_and_under_its_id(): void
    {
        $payment = $this->aWaitingTopUp(amount: 1010.456);
        Http::fake([self::START => Http::response([
            'status' => 'SUCCESS', 'failedreason' => '', 'sessionkey' => 'F1C2D3', 'storeLogo' => '',
            'GatewayPageURL' => 'https://sandbox.sslcommerz.com/EasyCheckOut/testcdeF1C2D3',
        ], 200)]);

        $this->get('/payment/sslcommerz/pay?payment_id=' . $payment->id)->assertRedirect('https://sandbox.sslcommerz.com/EasyCheckOut/testcdeF1C2D3');

        $sent = collect($this->whatWasSentTo(self::START)->data())->pluck('contents', 'name');
        $this->assertSame('1010.46', (string) $sent['total_amount'], 'the amount is not the payment\'s, in the two places the currency has');
        $this->assertSame('BDT', $sent['currency']);
        $this->assertSame($payment->id, $sent['value_a'], 'SSLCommerz reports this field back, so it has to say which payment the money is for');
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{30}$/', $sent['tran_id'], 'SSLCommerz takes thirty characters and no more');
        $this->assertSame(['lavkootestbox', self::STORE_PASSWORD], [$sent['store_id'], $sent['store_passwd']]);
        foreach (['success_url' => 'success', 'fail_url' => 'failed', 'cancel_url' => 'canceled'] as $field => $address) {
            $this->assertStringEndsWith("/payment/sslcommerz/{$address}?payment_id={$payment->id}", $sent[$field]);
        }
    }

    /** What the customer was charged is what the answer is compared with, for an amount with more places than the currency has as well. */
    public function test_an_amount_with_more_places_than_the_currency_has_settles_at_what_was_asked_for(): void
    {
        $payment = $this->aWaitingTopUp(amount: 1010.456);
        $this->sslCommerzAnswers($payment, ['amount' => '1010.46', 'currency_amount' => '1010.46']);

        $this->assertShowsSuccess($this->returnsFrom('success', $payment, $this->aSignedForm($payment)));

        $this->assertSettledOnceBy($payment, self::REFERENCE);
    }

    #[DataProvider('noAnswerAtAll')]
    public function test_a_start_that_is_not_answered_is_no_server_error_and_leaves_the_payment_waiting(callable $answer): void
    {
        $payment = $this->aWaitingTopUp();
        Http::fake([self::START => $answer()]);

        $this->from('/checkout')->get('/payment/sslcommerz/pay?payment_id=' . $payment->id)->assertRedirect('/checkout');

        $this->assertStillWaiting($payment);
    }

    /** @param array<string, string> $form */
    private function returnsFrom(string $address, PaymentRequest $payment, array $form): TestResponse
    {
        return $this->posts("/payment/sslcommerz/{$address}?payment_id={$payment->id}", $form);
    }

    /** @param array<string, string> $changes */
    private function sslCommerzAnswers(PaymentRequest $payment, array $changes = []): void
    {
        Http::fake([self::VALIDATION . '*' => fn (SentRequest $asked) => Http::response($this->aValidation($payment, $changes), 200)]);
    }

    /**
     * The whole answer of the validation call, in the fields and the types its documentation prints.
     *
     * @param array<string, string> $changes
     * @return array<string, string>
     */
    private function aValidation(PaymentRequest $payment, array $changes = []): array
    {
        return array_replace([
            'status' => 'VALID', 'tran_date' => '2026-12-22 14:05:11', 'tran_id' => self::REFERENCE, 'val_id' => self::VALIDATION_ID, 'amount' => '100.00',
            'store_amount' => '97.50', 'currency' => 'BDT', 'bank_tran_id' => '26122214051116V9oWLtrJj0zuJ', 'card_type' => 'VISA-Dutch Bangla',
            'card_no' => '432149XXXXXX0667', 'card_issuer' => 'TRUST BANK, LTD.', 'card_brand' => 'VISA', 'card_issuer_country' => 'Bangladesh',
            'card_issuer_country_code' => 'BD', 'currency_type' => 'BDT', 'currency_amount' => '100.00', 'currency_rate' => '1.0000', 'base_fair' => '0.00',
            'value_a' => $payment->id, 'value_b' => 'ref002', 'value_c' => 'ref003', 'value_d' => 'ref004', 'risk_title' => 'Safe', 'risk_level' => '0',
            'APIConnect' => 'DONE', 'validated_on' => '2026-12-22 14:05:30', 'gw_version' => '',
        ], $changes);
    }

    /**
     * The form SSLCommerz posts, signed as its documentation says: an MD5 over the named fields and the digest of the store's password, by name.
     *
     * @param array<string, string> $changes
     * @return array<string, string>
     */
    private function aSignedForm(PaymentRequest $payment, array $changes = [], string $password = self::STORE_PASSWORD): array
    {
        $form = array_replace([
            'tran_id' => self::REFERENCE, 'val_id' => self::VALIDATION_ID, 'amount' => '100.00', 'card_type' => 'VISA-Dutch Bangla', 'store_amount' => '97.50',
            'card_no' => '432149XXXXXX0667', 'bank_tran_id' => '26122214051116V9oWLtrJj0zuJ', 'status' => 'VALID', 'tran_date' => '2026-12-22 14:05:11',
            'error' => '', 'currency' => 'BDT', 'card_issuer' => 'TRUST BANK, LTD.', 'card_brand' => 'VISA', 'card_issuer_country' => 'Bangladesh',
            'store_id' => 'lavkootestbox', 'currency_type' => 'BDT', 'currency_amount' => '100.00', 'currency_rate' => '1.0000', 'base_fair' => '0.00',
            'value_a' => $payment->id, 'value_b' => 'ref002', 'value_c' => 'ref003', 'value_d' => 'ref004', 'risk_level' => '0', 'risk_title' => 'Safe',
        ], $changes);

        $signed = $form + ['store_passwd' => md5($password)];
        ksort($signed);
        $pairs = array_map(static fn (string $field, string $value): string => "{$field}={$value}", array_keys($signed), $signed);

        return $form + ['verify_key' => implode(',', array_keys($form)), 'verify_sign' => md5(implode('&', $pairs))];
    }
}
