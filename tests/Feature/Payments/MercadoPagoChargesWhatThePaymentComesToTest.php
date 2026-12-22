<?php

namespace Tests\Feature\Payments;

use App\Models\PaymentRequest;
use Closure;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request as SentRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * MercadoPago charges the card of a form of the shop's own page, and its answer to that charge is the confirmation (D2-11).
 *
 * The form says which card. How much is charged, and for which payment, is the payment's own: the answer states both again, and they are compared before
 * anything is settled. The page the customer lands on afterwards says what is true of the payment and not what its address says.
 */
class MercadoPagoChargesWhatThePaymentComesToTest extends GatewayTopUpTestCase
{
    protected const GATEWAY = 'mercadopago';

    protected const CURRENCY = 'BRL';

    protected const SETTINGS = [
        'public_key' => 'the-public-key-of-the-test', 'access_token' => 'the-access-token-of-the-test', 'supported_country' => 'brasil',
    ];

    private const PAYMENTS = 'https://api.mercadopago.com/v1/payments';

    private const TRANSACTION = '1325739471';

    /** The card form as MercadoPago's own page script fills it in. */
    private const CARD_FORM = [
        'token' => 'ff8080814c11e237014c1ff593b57b4d', 'issuer_id' => '25', 'payment_method_id' => 'visa', 'transaction_amount' => 100, 'installments' => 1,
        'payer' => ['email' => 'noura@example.test', 'identification' => ['type' => 'CPF', 'number' => '19119119100']],
    ];

    public function test_a_charge_mercadopago_approves_settles_the_payment_once_and_the_page_says_so(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->mercadoPagoAnswers($payment);

        $this->pays($payment)->assertOk()->assertExactJson(['status' => 'success']);
        $this->assertShowsSuccess($this->comesBackTo($payment, status: 'success'));

        $this->assertSettledOnceBy($payment, self::TRANSACTION);
    }

    /** Whatever figure the form carries, the card is charged what the payment comes to. */
    public function test_the_card_is_charged_the_amount_of_the_payment_under_its_id(): void
    {
        $payment = $this->aWaitingTopUp(amount: 1010.456);
        $this->mercadoPagoAnswers($payment, ['transaction_amount' => 1010.46]);

        $this->pays($payment, ['transaction_amount' => 1, 'external_reference' => 'another', 'installments' => '3'])
            ->assertOk()->assertExactJson(['status' => 'success']);

        $charge = $this->whatWasSentTo(self::PAYMENTS);
        $this->assertSame([
            'token' => self::CARD_FORM['token'], 'issuer_id' => '25', 'payment_method_id' => 'visa', 'transaction_amount' => 1010.46, 'installments' => 3,
            'external_reference' => $payment->id, 'payer' => self::CARD_FORM['payer'],
        ], $charge->data());
        $this->assertSame(['Bearer the-access-token-of-the-test'], $charge->header('Authorization'));
        $this->assertSettledOnceBy($payment, self::TRANSACTION);
    }

    /** @return array<string, array{array<string, mixed>}> what MercadoPago answers to a charge of 100.00 reais */
    public static function anotherSum(): array
    {
        return [
            'less' => [['transaction_amount' => 99.99]],
            'more' => [['transaction_amount' => 100.01]],
            'no amount' => [['transaction_amount' => null]],
            'the currency of an account in another country' => [['currency_id' => 'ARS']],
            'no currency' => [['currency_id' => null]],
            'no payment of its own' => [['id' => null]],
        ];
    }

    #[DataProvider('anotherSum')]
    public function test_an_answer_of_another_sum_neither_settles_the_payment_nor_fails_it(array $answered): void
    {
        $payment = $this->aWaitingTopUp();
        $this->mercadoPagoAnswers($payment, $answered);

        $this->pays($payment)->assertExactJson(['status' => 'fail']);

        $this->assertStillWaiting($payment);
        $this->assertNothingWasCredited();
    }

    /** @return array<string, array{string}> */
    public static function anOutcome(): array
    {
        return ['the money was taken' => ['approved'], 'the money was not taken' => ['rejected']];
    }

    #[DataProvider('anOutcome')]
    public function test_an_answer_about_another_payment_neither_settles_nor_fails_either_of_them(string $status): void
    {
        $payment = $this->aWaitingTopUp();
        $another = $this->aWaitingTopUp();
        $this->mercadoPagoAnswers($another, ['status' => $status]);

        $this->pays($payment)->assertExactJson(['status' => 'fail']);

        $this->assertStillWaiting($payment);
        $this->assertStillWaiting($another);
    }

    public function test_one_transaction_settles_one_payment(): void
    {
        $first = $this->aWaitingTopUp();
        $second = $this->aWaitingTopUp();
        Http::fake([
            self::PAYMENTS => fn (SentRequest $charge) => Http::response($this->anAnswer(PaymentRequest::findOrFail($charge['external_reference'])), 201),
        ]);

        $this->pays($first)->assertExactJson(['status' => 'success']);
        $this->pays($second)->assertExactJson(['status' => 'fail']);

        $this->assertSettledOnceBy($first, self::TRANSACTION);
        $this->assertStillWaiting($second);
    }

    /** @return array<string, array{array<string, string>}> */
    public static function theWordsForMoneyItDidNotTake(): array
    {
        return [
            'the card was refused' => [['status' => 'rejected', 'status_detail' => 'cc_rejected_insufficient_amount']],
            'the charge ran out of time' => [['status' => 'cancelled', 'status_detail' => 'expired']],
        ];
    }

    #[DataProvider('theWordsForMoneyItDidNotTake')]
    public function test_a_refusal_in_mercadopagos_own_word_fails_the_payment(array $answered): void
    {
        $payment = $this->aWaitingTopUp();
        $this->mercadoPagoAnswers($payment, $answered);

        $this->pays($payment)->assertExactJson(['status' => 'fail']);
        $this->assertShowsFailure($this->comesBackTo($payment, status: 'fail'));

        $this->assertRefusedOnce($payment);
    }

    /** @return array<string, array{string}> */
    public static function aStatusThatDecidesNothing(): array
    {
        return array_map(static fn (string $status): array => [$status], [
            'under review' => 'in_process', 'waiting for the customer' => 'pending', 'held and not taken' => 'authorized', 'disputed' => 'in_mediation',
            'given back' => 'refunded', 'taken back by the bank' => 'charged_back', 'no word at all' => '',
        ]);
    }

    #[DataProvider('aStatusThatDecidesNothing')]
    public function test_a_status_that_decides_nothing_neither_settles_nor_fails(string $status): void
    {
        $payment = $this->aWaitingTopUp();
        $this->mercadoPagoAnswers($payment, ['status' => $status]);
        Log::spy();

        $this->pays($payment)->assertExactJson(['status' => 'fail']);
        $this->assertShowsFailure($this->comesBackTo($payment, status: 'fail'));

        $this->assertStillWaiting($payment);
        $this->assertLeftOpenInTheLog($payment, reference: self::TRANSACTION, status: $status);
    }

    #[DataProvider('noAnswerAtAll')]
    public function test_a_charge_that_is_not_answered_decides_nothing(callable $answer): void
    {
        $payment = $this->aWaitingTopUp();
        Http::fake([self::PAYMENTS => $answer()]);
        Log::spy();

        $this->pays($payment)->assertExactJson(['status' => 'fail']);

        $this->assertStillWaiting($payment);
        $this->assertLeftOpenInTheLog($payment, reference: '', status: '');
    }

    /** MercadoPago refuses the question here and not the money: a token it does not know, an amount below what a method takes. */
    public function test_a_charge_mercadopago_does_not_take_up_decides_nothing_and_is_not_sent_again(): void
    {
        $payment = $this->aWaitingTopUp();
        $refusal = ['message' => 'Invalid card_token_id', 'error' => 'bad_request', 'status' => 400, 'cause' => []];
        Http::fake([self::PAYMENTS => Http::response($refusal, 400)]);

        $this->pays($payment)->assertExactJson(['status' => 'fail']);

        $this->assertStillWaiting($payment);
        Http::assertSentCount(1);
    }

    /** @return array<string, array{callable}> */
    public static function anAnswerThatWasLost(): array
    {
        return [
            'the connection was lost' => [static fn (): mixed => Factory::failedConnection()],
            'an error page' => [static fn (): mixed => Http::response('<html><body><h1>504 Gateway Time-out</h1></body></html>', 504)],
        ];
    }

    /** Under one idempotency key the second question is about the first charge, so an answer that was lost costs the customer nothing. */
    #[DataProvider('anAnswerThatWasLost')]
    public function test_an_answer_that_was_lost_is_asked_for_once_more_under_the_same_key(callable $lost): void
    {
        $payment = $this->aWaitingTopUp();
        $answers = [$lost(), Http::response($this->anAnswer($payment), 201)];
        Http::fake([self::PAYMENTS => function (SentRequest $charge, array $options) use (&$answers) {
            $answer = array_shift($answers);

            return $answer instanceof Closure ? $answer($charge, $options) : $answer;
        }]);

        $this->pays($payment)->assertExactJson(['status' => 'success']);

        $this->assertSettledOnceBy($payment, self::TRANSACTION);
        $keys = $this->theKeysOfTheCharges();
        $this->assertCount(2, $keys);
        $this->assertSame($keys->first(), $keys->last());
    }

    /** A form can be sent twice before the first answer is there, and the card is then charged once. */
    public function test_the_same_card_form_sent_again_is_the_same_charge(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->mercadoPagoAnswers($payment, ['status' => 'in_process']);

        $this->pays($payment);
        $this->pays($payment);

        $keys = $this->theKeysOfTheCharges();
        $this->assertCount(2, $keys);
        $this->assertCount(1, $keys->unique(), 'MercadoPago is told of two charges where there is one card form');
    }

    public function test_another_card_is_another_charge(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->mercadoPagoAnswers($payment, ['status' => 'rejected']);

        $this->pays($payment);
        $this->pays($payment, ['token' => 'aa8080814c11e237014c1ff593b57b4e']);

        $keys = $this->theKeysOfTheCharges();
        $this->assertCount(2, $keys->unique());
        $this->assertLessThanOrEqual(64, strlen($keys->first()), 'MercadoPago takes a key of sixty-four characters and no longer');
    }

    public function test_a_payment_that_is_settled_already_is_not_charged_again(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->mercadoPagoAnswers($payment);

        $this->pays($payment);
        $this->pays($payment, ['token' => 'aa8080814c11e237014c1ff593b57b4e'])->assertExactJson(['status' => 'success']);

        $this->assertSettledOnceBy($payment, self::TRANSACTION);
        Http::assertSentCount(1);
    }

    /** The page is the shop's own, so what it says is read from the payment and not from its address. */
    public function test_the_page_shows_what_is_true_of_the_payment_and_not_what_its_address_says(): void
    {
        $payment = $this->aWaitingTopUp();

        $this->assertShowsFailure($this->comesBackTo($payment, status: 'success'));
        $this->assertShowsFailure($this->comesBackTo($payment, status: 'fail'));
        $this->assertStillWaiting($payment);

        $this->mercadoPagoAnswers($payment);
        $this->pays($payment);
        $this->assertShowsSuccess($this->comesBackTo($payment, status: 'success'));
        $this->assertShowsSuccess($this->comesBackTo($payment, status: 'fail'));
        $this->assertSettledOnceBy($payment, self::TRANSACTION);
    }

    public function test_a_payment_that_is_not_there_is_answered_and_charges_nothing(): void
    {
        $payment = $this->aWaitingTopUp();
        DB::table('payment_requests')->delete();

        $this->pays($payment)->assertNotFound()->assertExactJson(['status' => 'fail']);
        $this->postJson('/payment/mercadopago/make-payment', self::CARD_FORM)->assertNotFound()->assertExactJson(['status' => 'fail']);
        $this->assertShowsFailure($this->comesBackTo($payment, status: 'success'));
        $this->assertShowsFailure($this->get('/payment/mercadopago/callback?status=success'));

        Http::assertNothingSent();
    }

    public function test_the_card_form_is_shown_at_the_amount_that_will_be_charged(): void
    {
        $payment = $this->aWaitingTopUp(amount: 1010.456);

        $page = $this->get('/payment/mercadopago/pay?payment_id=' . $payment->id)->assertOk();

        $page->assertSee('amount: 1010.46,', false)->assertSee('/payment/mercadopago/make-payment?payment_id=' . $payment->id, false);
    }

    /** @return array<string, array{string, string}> the countries of the settings page, each with the currency its accounts take */
    public static function theCountryOfTheAccount(): array
    {
        return [
            'Argentina' => ['argentina', 'ARS'], 'Brazil' => ['brasil', 'BRL'], 'Mexico' => ['mexico', 'MXN'], 'Uruguay' => ['uruguay', 'UYU'],
            'Colombia' => ['colombia', 'COP'], 'Chile' => ['chile', 'CLP'], 'Peru' => ['peru', 'PEN'],
        ];
    }

    /** MercadoPago takes the figure it is told in the currency of the shop's account, so a payment in any other could be paid for and never settled. */
    #[DataProvider('theCountryOfTheAccount')]
    public function test_a_payment_is_started_in_the_currency_of_the_shops_account_and_in_no_other(string $country, string $currency): void
    {
        $this->theOperatorSaved(settings: array_replace(self::SETTINGS, ['supported_country' => $country]));

        $this->get('/payment/mercadopago/pay?payment_id=' . $this->aWaitingTopUp(currency: $currency)->id)->assertOk();
        foreach (array_diff([...array_column(self::theCountryOfTheAccount(), 1), 'USD'], [$currency]) as $another) {
            $payment = $this->aWaitingTopUp(currency: $another);

            $this->assertShowsFailure($this->get('/payment/mercadopago/pay?payment_id=' . $payment->id));
            $this->pays($payment)->assertExactJson(['status' => 'fail']);
            $this->assertStillWaiting($payment);
        }

        Http::assertNothingSent();
    }

    /** Where the settings do not say whose account it is, MercadoPago's answer still says which currency it took. */
    public function test_a_shop_that_did_not_say_where_its_account_is_starts_a_payment_in_any_currency_mercadopago_takes(): void
    {
        $this->theOperatorSaved(settings: array_replace(self::SETTINGS, ['supported_country' => '']));
        $payment = $this->aWaitingTopUp();
        $this->mercadoPagoAnswers($payment);

        $this->get('/payment/mercadopago/pay?payment_id=' . $payment->id)->assertOk();
        $this->pays($payment)->assertExactJson(['status' => 'success']);

        $this->assertSettledOnceBy($payment, self::TRANSACTION);
    }

    public function test_a_payment_in_a_currency_mercadopago_has_no_account_in_is_neither_started_nor_charged(): void
    {
        $this->theOperatorSaved(settings: array_replace(self::SETTINGS, ['supported_country' => '']));
        $payment = $this->aWaitingTopUp(currency: 'SAR');

        $this->assertShowsFailure($this->get('/payment/mercadopago/pay?payment_id=' . $payment->id));
        $this->pays($payment)->assertExactJson(['status' => 'fail']);

        $this->assertStillWaiting($payment);
        Http::assertNothingSent();
    }

    /** @param array<string, mixed> $changes */
    private function pays(PaymentRequest $payment, array $changes = []): TestResponse
    {
        return $this->postJson('/payment/mercadopago/make-payment?payment_id=' . $payment->id, array_replace(self::CARD_FORM, $changes));
    }

    /** @return Collection<int, string> what each charge that was sent names itself by, so that MercadoPago can tell a second one from a repetition */
    private function theKeysOfTheCharges(): Collection
    {
        return Http::recorded()->map(static fn (array $pair): string => $pair[0]->header('X-Idempotency-Key')[0]);
    }

    private function comesBackTo(PaymentRequest $payment, string $status): TestResponse
    {
        return $this->get("/payment/mercadopago/callback?status={$status}&payment_id={$payment->id}");
    }

    /** @param array<string, mixed> $changes */
    private function mercadoPagoAnswers(PaymentRequest $payment, array $changes = []): void
    {
        Http::fake([self::PAYMENTS => Http::response($this->anAnswer($payment, $changes), 201)]);
    }

    /**
     * What MercadoPago answers to a charge, in the fields and the types its documentation prints.
     *
     * @param array<string, mixed> $changes
     * @return array<string, mixed>
     */
    private function anAnswer(PaymentRequest $payment, array $changes = []): array
    {
        return array_replace([
            'id' => (int) self::TRANSACTION, 'date_created' => '2026-12-22T14:05:11.000-04:00', 'date_approved' => '2026-12-22T14:05:12.000-04:00',
            'date_last_updated' => '2026-12-22T14:05:12.000-04:00', 'money_release_date' => '2027-01-05T14:05:12.000-04:00', 'issuer_id' => '25',
            'payment_method_id' => 'visa', 'payment_type_id' => 'credit_card', 'status' => 'approved', 'status_detail' => 'accredited', 'currency_id' => 'BRL',
            'description' => null, 'taxes_amount' => 0, 'shipping_amount' => 0, 'collector_id' => 448876418,
            'payer' => ['id' => 123, 'email' => 'noura@example.test', 'identification' => ['number' => '19119119100', 'type' => 'CPF'], 'type' => 'customer'],
            'metadata' => [], 'additional_info' => [], 'external_reference' => $payment->id, 'transaction_amount' => 100, 'transaction_amount_refunded' => 0,
            'coupon_amount' => 0, 'installments' => 1, 'captured' => true, 'binary_mode' => false, 'statement_descriptor' => 'LAVKOO', 'refunds' => [],
            'transaction_details' => ['net_received_amount' => 95.01, 'total_paid_amount' => 100, 'overpaid_amount' => 0, 'installment_amount' => 100],
            'fee_details' => [['type' => 'mercadopago_fee', 'amount' => 4.99, 'fee_payer' => 'collector']],
        ], $changes);
    }
}
