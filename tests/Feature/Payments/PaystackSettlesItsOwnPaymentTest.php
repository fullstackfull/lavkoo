<?php

namespace Tests\Feature\Payments;

use App\Models\PaymentRequest;
use App\Services\Payments\CurrencyMinorUnit;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\AskedGatewayTestCase;

/**
 * Paystack is asked what became of the transaction a customer comes back with, and settles the payment its reference names, at its amount and in its
 * currency (D2-11).
 *
 * Paystack answers with two statuses. The one around the answer says that the question was answered, and the one inside says what became of the
 * money. And it answers with two amounts: what the shop asked for, and what the customer was charged, which is more where the customer bears
 * Paystack's fee.
 */
class PaystackSettlesItsOwnPaymentTest extends AskedGatewayTestCase
{
    protected const GATEWAY = 'paystack';

    protected const TRANSACTION = '4099260516';

    protected const ANOTHER_TRANSACTION = '4099271840';

    private const PAGE = 'https://checkout.paystack.com/3ni8kdavz62431k';

    /** The kind of reference a payment was started with before the reference named it. */
    private const OLD_REFERENCE = 'REF1766390400RANDOM';

    /** @var array<string, string> the reference each transaction was started under */
    private array $references = [];

    protected function settings(): array
    {
        return [
            'public_key' => 'the-public-key-of-this-test',
            'secret_key' => 'the-secret-key-of-this-test',
            'merchant_email' => 'shop@example.test',
        ];
    }

    protected function theProviderTook(PaymentRequest $for, mixed $amount = '100.00', string $currency = 'SAR', ?string $in = null): void
    {
        $taken = is_numeric($amount) ? (int) round($amount * 100) : $amount;

        $this->theTransactionIs($this->aTransaction(about: $for, id: $in ?? self::TRANSACTION, fields: [
            'amount' => $taken, 'requested_amount' => $taken, 'currency' => $currency,
        ]));
    }

    protected function theProviderRefused(PaymentRequest $payment): void
    {
        $this->theTransactionIs($this->aTransaction(about: $payment, fields: [
            'status' => 'failed', 'gateway_response' => 'Declined', 'paid_at' => null,
        ]));
    }

    /** Paystack is asked by the shop's own reference, which its dashboard is searched by as well. */
    protected function whatWasAskedAbout(PaymentRequest $payment): string
    {
        return $this->aReferenceTo($payment);
    }

    protected function theCustomerComesBack(PaymentRequest $to, ?string $from = null): TestResponse
    {
        return $this->theCustomerBrings($this->references[$from ?? self::TRANSACTION] ?? $this->aReferenceTo($to), to: $to);
    }

    /** @return array<string, array{string, string, bool, string}> the stored amount, its currency, the switch, and the figure Paystack is asked for */
    public static function whatPaystackIsAskedFor(): array
    {
        return [
            'naira' => ['100', 'NGN', false, '10000'],
            'naira and kobo' => ['1234.56', 'NGN', false, '123456'],
            'an unrounded amount' => ['33.3333333333', 'ZAR', false, '3333'],
            'francs, which have no coins and are counted in hundredths there' => ['5000', 'XOF', false, '500000'],
            'dinars, as it ships' => ['10.234', 'KWD', false, '1023'],
            'dinars, counted in fils' => ['10.234', 'KWD', true, '10234'],
            'naira, whatever the switch says' => ['33.3333333333', 'NGN', true, '3333'],
        ];
    }

    #[DataProvider('whatPaystackIsAskedFor')]
    public function test_a_transaction_is_opened_at_the_payments_amount_in_its_currency_and_under_its_id(
        string $amount,
        string $currency,
        bool $exact,
        string $asked,
    ): void {
        config([CurrencyMinorUnit::SWITCH => $exact]);
        $payment = $this->aWaitingTopUp(amount: $amount, currency: $currency);
        $this->paystackOpensATransaction();

        $this->start('paystack/pay', $payment)->assertRedirect(self::PAGE);

        [$request] = $this->askedAt('POST /transaction/initialize');
        [$form] = $this->formsPaystackWasSent();
        $this->assertSame('Bearer the-secret-key-of-this-test', $request->header('Authorization')[0]);
        $this->assertStringStartsWith($payment->id, $form['reference']);
        $this->assertSame([
            'email' => 'noura@example.test',
            'amount' => $asked,
            'currency' => $currency,
            'reference' => $form['reference'],
            'callback_url' => route('paystack.callback', ['payment_id' => $payment->id]),
            'metadata' => ['payment_id' => $payment->id],
        ], $form);
    }

    /** Paystack refuses a reference it has had before, and a customer who tries again starts the same payment a second time. */
    public function test_every_start_of_a_payment_has_a_reference_of_its_own_that_paystack_takes(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->paystackOpensATransaction();

        $this->start('paystack/pay', $payment);
        $this->start('paystack/pay', $payment);

        [$first, $second] = array_column($this->formsPaystackWasSent(), 'reference');
        $this->assertNotSame($first, $second);
        foreach ([$first, $second] as $reference) {
            $this->assertMatchesRegularExpression('/\A' . $payment->id . '-[A-Za-z0-9.=-]+\z/', $reference);
        }
    }

    public function test_a_payment_paystack_opens_no_page_for_is_answered_and_stays_as_it_was(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->provider = ['*' => Http::response($this->aRefusalToAnswer('Currency not supported by merchant', code: 'unsupported_currency'), 403)];

        $this->assertAnsweredWithoutAPage($this->start('paystack/pay', $payment));

        $this->assertNothingHappenedTo($payment);
    }

    public function test_the_transaction_is_looked_up_under_the_key_of_the_shop(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->theProviderTook(for: $payment);

        $this->theCustomerComesBack(to: $payment);

        [$question] = $this->askedAt('GET /transaction/verify/' . $this->references[self::TRANSACTION]);
        $this->assertSame('Bearer the-secret-key-of-this-test', $question->header('Authorization')[0]);
    }

    /** @return array<string, array{string}> Paystack's words for a transaction that is neither paid nor refused */
    public static function neitherAYesNorANo(): array
    {
        return [
            'the customer left' => ['abandoned'],
            'the customer is still at it' => ['ongoing'],
            'under way' => ['pending'],
            'being worked on' => ['processing'],
            'waiting its turn' => ['queued'],
            'given back' => ['reversed'],
            'a word it has not had before' => ['charging'],
            'a yes in capitals' => ['SUCCESS'],
            'no word' => [''],
        ];
    }

    /** Every one of these comes inside an answer whose own status is true. */
    #[DataProvider('neitherAYesNorANo')]
    public function test_an_answered_question_is_not_a_paid_transaction(string $status): void
    {
        $payment = $this->aWaitingTopUp();
        $this->theTransactionIs($this->aTransaction(about: $payment, fields: ['status' => $status]));

        $this->theCustomerComesBack(to: $payment)->assertRedirectContains('payment-fail');

        $this->assertNothingHappenedTo($payment);
        $this->assertLeftOpen($payment, said: $status);
    }

    public function test_a_transaction_that_was_under_way_settles_the_payment_when_paystack_has_decided(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->theTransactionIs($this->aTransaction(about: $payment, fields: ['status' => 'pending']));
        $this->theCustomerComesBack(to: $payment);

        $this->theProviderTook(for: $payment);
        $this->theCustomerComesBack(to: $payment)->assertRedirectContains('payment-success');

        $this->assertSettledOnce($payment);
    }

    /** Paystack answers a question about a reference it has not had with a sentence, and that is no transaction at all. */
    public function test_an_answer_that_is_no_transaction_settles_nothing_and_fails_nothing(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->provider = ['*' => Http::response($this->aRefusalToAnswer('Transaction reference not found.', code: 'transaction_not_found'), 400)];

        $this->theCustomerComesBack(to: $payment)->assertRedirectContains('payment-fail');

        $this->assertNothingHappenedTo($payment);
    }

    /** @return array<string, array{array<string, int|null>, bool}> what the customer was charged for a payment of 100.00, and whether that pays for it */
    public static function whatTheCustomerWasCharged(): array
    {
        return [
            'the fee on top, borne by the customer' => [['requested_amount' => 10000, 'amount' => 10283, 'fees' => 283], true],
            'less, where the card held less' => [['requested_amount' => 10000, 'amount' => 5000], false],
            'the payment, and no word of what was asked for' => [['requested_amount' => null, 'amount' => 10000], true],
            'more, and no word of what was asked for' => [['requested_amount' => null, 'amount' => 10283], false],
        ];
    }

    #[DataProvider('whatTheCustomerWasCharged')]
    public function test_a_payment_is_settled_by_what_was_paid_of_it(array $charged, bool $isPaid): void
    {
        $payment = $this->aWaitingTopUp();
        $this->theTransactionIs($this->aTransaction(about: $payment, fields: $charged));

        $this->theCustomerComesBack(to: $payment)->assertRedirectContains($isPaid ? 'payment-success' : 'payment-fail');

        $isPaid ? $this->assertSettledOnce($payment) : $this->assertNothingHappenedTo($payment);
    }

    /** It is known by the reference it was started with, which is what it would have been settled under before. */
    public function test_a_payment_that_was_started_before_its_reference_named_it_settles_once_under_that_reference(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->theTransactionIs($this->aTransaction(about: $payment, fields: ['reference' => self::OLD_REFERENCE]));

        $this->theCustomerBrings(self::OLD_REFERENCE, to: $payment)->assertRedirectContains('payment-success');
        $this->theCustomerBrings(self::OLD_REFERENCE, to: $payment)->assertRedirectContains('payment-success');

        $this->assertSettledOnce($payment, by: self::OLD_REFERENCE);
    }

    public function test_an_old_reference_settles_only_the_payment_paystack_kept_with_it(): void
    {
        $payment = $this->aWaitingTopUp();
        $another = $this->aWaitingTopUp();
        $this->theTransactionIs($this->aTransaction(about: $another, fields: ['reference' => self::OLD_REFERENCE]));

        $this->theCustomerBrings(self::OLD_REFERENCE, to: $payment)->assertRedirectContains('payment-fail');

        $this->assertNothingHappenedTo($payment);
        $this->assertNothingHappenedTo($another);
    }

    /** The account the shop has at Paystack may take money for something else as well, and no such transaction was started here. */
    public function test_a_transaction_that_names_no_payment_settles_none(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->theTransactionIs($this->aTransaction(about: $payment, fields: ['reference' => 're4lyvq3s3', 'metadata' => '']));

        $this->theCustomerBrings('re4lyvq3s3', to: $payment)->assertRedirectContains('payment-fail');

        $this->assertNothingHappenedTo($payment);
        $this->assertAPersonIsToldToCompare($payment);
    }

    public function test_a_transaction_without_its_number_settles_nothing_and_a_person_is_told(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->theTransactionIs(['id' => null] + $this->aTransaction(about: $payment));

        $this->theCustomerBrings($this->aReferenceTo($payment), to: $payment)->assertRedirectContains('payment-fail');

        $this->assertNothingHappenedTo($payment);
        $this->assertLeftOpen($payment, said: 'success', saysTaken: true);
    }

    /** @return array<string, array{string}> */
    public static function whatIsNoReference(): array
    {
        return [
            'nothing' => [''],
            'another address' => ['../../customer'],
            'an address with a question' => ['re4lyvq3s3?perPage=1'],
            'a sign Paystack does not take' => ['re4lyvq3s3_1'],
            'too long' => [str_repeat('a', 101)],
        ];
    }

    #[DataProvider('whatIsNoReference')]
    public function test_only_a_reference_is_asked_about(string $reference): void
    {
        $payment = $this->aWaitingTopUp();

        $this->theCustomerBrings($reference, to: $payment)->assertRedirectContains('payment-fail');

        Http::assertNothingSent();
        $this->assertNothingHappenedTo($payment);
    }

    public function test_a_customer_who_turned_back_fails_no_payment(): void
    {
        $payment = $this->aWaitingTopUp();

        $this->get('/payment/paystack/cancel?payments_id=' . $payment->id)->assertRedirectContains('payment-fail');

        $this->assertNothingHappenedTo($payment);
    }

    /** @return array<string, array{string}> */
    public static function whatNamesNoPaymentOfPaystacks(): array
    {
        return ['nothing' => [''], 'a word' => ['1 or more'], 'a payment that is not there' => ['0193f3a0-1111-7222-8333-444455556666']];
    }

    #[DataProvider('whatNamesNoPaymentOfPaystacks')]
    public function test_a_customer_who_turned_back_from_no_payment_of_this_shop_is_answered(string $named): void
    {
        $this->assertAnsweredWithoutAPage($this->get('/payment/paystack/cancel?payments_id=' . urlencode($named)));
    }

    public function test_a_payment_of_another_gateway_is_not_turned_back_from_here(): void
    {
        $payment = $this->aWaitingTopUp();
        DB::table('payment_requests')->where('id', $payment->id)->update(['payment_method' => 'paytabs']);

        $this->assertAnsweredWithoutAPage($this->get('/payment/paystack/cancel?payments_id=' . $payment->id));
    }

    /** What Paystack answers to transaction/verify, printed as its documentation prints it. */
    private function aTransaction(PaymentRequest $about, array $fields = [], string $id = self::TRANSACTION): array
    {
        return $fields + [
            'id' => (int) $id,
            'domain' => 'test',
            'status' => 'success',
            'reference' => $this->aReferenceTo($about),
            'receipt_number' => null,
            'amount' => 10000,
            'message' => null,
            'gateway_response' => 'Successful',
            'paid_at' => '2026-12-22T09:15:02.000Z',
            'created_at' => '2026-12-22T09:14:24.000Z',
            'channel' => 'card',
            'currency' => 'SAR',
            'ip_address' => '203.0.113.7',
            'metadata' => ['payment_id' => $about->id],
            'log' => ['start_time' => 1766394864, 'time_spent' => 4, 'attempts' => 1, 'errors' => 0, 'success' => true, 'mobile' => false],
            'fees' => 250,
            'fees_split' => null,
            'authorization' => ['bin' => '408408', 'last4' => '4081', 'channel' => 'card', 'bank' => 'TEST BANK', 'brand' => 'visa'],
            'customer' => ['id' => 181873746, 'email' => 'noura@example.test', 'customer_code' => 'CUS_1rkzaqsv4rrhqo6', 'risk_action' => 'default'],
            'plan' => null,
            'split' => [],
            'order_id' => null,
            'requested_amount' => 10000,
            'transaction_date' => '2026-12-22T09:14:24.000Z',
        ];
    }

    private function theTransactionIs(array $transaction): void
    {
        $this->references[(string) $transaction['id']] = $transaction['reference'];
        $this->provider = ["GET /transaction/verify/{$transaction['reference']}" => Http::response([
            'status' => true, 'message' => 'Verification successful', 'data' => $transaction,
        ])];
    }

    private function paystackOpensATransaction(): void
    {
        $this->provider = ['POST /transaction/initialize' => Http::response([
            'status' => true,
            'message' => 'Authorization URL created',
            'data' => ['authorization_url' => self::PAGE, 'access_code' => '3ni8kdavz62431k', 'reference' => 're4lyvq3s3'],
        ])];
    }

    /** @return array<string, mixed> */
    private function aRefusalToAnswer(string $message, string $code): array
    {
        return ['status' => false, 'message' => $message, 'type' => 'validation_error', 'code' => $code];
    }

    /** @return list<array<string, mixed>> the forms as they left the shop */
    private function formsPaystackWasSent(): array
    {
        return array_map(static function (Request $request): array {
            parse_str($request->body(), $form);

            return $form;
        }, $this->askedAt('POST /transaction/initialize'));
    }

    private function aReferenceTo(PaymentRequest $payment): string
    {
        return $payment->id . '-aTt3mPt1';
    }

    private function theCustomerBrings(string $reference, PaymentRequest $to): TestResponse
    {
        return $this->get('/payment/paystack/callback?' . http_build_query([
            'payment_id' => $to->id, 'trxref' => $reference, 'reference' => $reference,
        ]));
    }
}
