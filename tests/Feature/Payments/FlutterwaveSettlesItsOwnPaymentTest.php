<?php

namespace Tests\Feature\Payments;

use App\Models\PaymentRequest;
use App\Services\Payments\CurrencyMinorUnit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\AskedGatewayTestCase;

/**
 * Flutterwave is asked what became of the transaction a customer comes back with, and settles the payment its reference names, at its amount and in
 * its currency (D2-11).
 *
 * The address the customer comes back to carries a word for the outcome, and the answer to the shop's question carries two: one for the question and
 * one for the transaction. Only the last of the three is Flutterwave's word for the money.
 */
class FlutterwaveSettlesItsOwnPaymentTest extends AskedGatewayTestCase
{
    protected const GATEWAY = 'flutterwave';

    protected const TRANSACTION = '288200108';

    protected const ANOTHER_TRANSACTION = '288200994';

    private const PAGE = 'https://checkout.flutterwave.com/v3/hosted/pay/f524c1196ffda5556341';

    /** The kind of reference a payment was started with before the reference named it: the second it was started in. */
    private const OLD_REFERENCE = '1766390400';

    protected function settings(): array
    {
        return ['public_key' => 'the-public-key-of-this-test', 'secret_key' => 'the-secret-key-of-this-test', 'hash' => 'the-hash-of-this-test'];
    }

    protected function theProviderTook(PaymentRequest $for, mixed $amount = '100.00', string $currency = 'SAR', ?string $in = null): void
    {
        $taken = is_numeric($amount) ? (float) $amount : $amount;

        $this->theTransactionIs($this->aTransaction(about: $for, fields: [
            'id' => (int) ($in ?? self::TRANSACTION), 'amount' => $taken, 'charged_amount' => $taken, 'currency' => $currency,
        ]));
    }

    protected function theProviderRefused(PaymentRequest $payment): void
    {
        $this->theTransactionIs($this->aTransaction(about: $payment, fields: ['status' => 'failed', 'processor_response' => 'Insufficient Funds']));
    }

    protected function theCustomerComesBack(PaymentRequest $to, ?string $from = null): TestResponse
    {
        return $this->theCustomerBrings([
            'status' => 'successful', 'tx_ref' => $this->aReferenceTo($to), 'transaction_id' => $from ?? self::TRANSACTION,
        ], to: $to);
    }

    /** @return array<string, array{string, string, bool, string, int|float}> the stored amount, its currency, the switch, and what it is asked for as */
    public static function whatFlutterwaveIsAskedFor(): array
    {
        return [
            'dollars' => ['100', 'USD', false, 'USD', 100],
            'dollars and cents' => ['1234.56', 'USD', false, 'USD', 1234.56],
            'an unrounded amount' => ['33.3333333333', 'NGN', false, 'NGN', 33.33],
            'dollars, written small' => ['100', 'usd', false, 'USD', 100],
        ];
    }

    #[DataProvider('whatFlutterwaveIsAskedFor')]
    public function test_a_payment_is_started_at_its_amount_and_under_its_id(
        string $amount,
        string $currency,
        bool $exact,
        string $askedIn,
        int|float $asked,
    ): void {
        config([CurrencyMinorUnit::SWITCH => $exact]);
        $payment = $this->aWaitingTopUp(amount: $amount, currency: $currency);
        DB::table('payment_requests')->where('id', $payment->id)->update(['additional_data' => json_encode(['business_name' => 'The Shop'])]);
        $this->flutterwaveOpensAPage();

        $this->start('flutterwave-v3/pay', $payment)->assertRedirect(self::PAGE);

        [$request] = $this->askedAt('POST /v3/payments');
        $sent = json_decode($request->body(), true);
        $this->assertSame('Bearer the-secret-key-of-this-test', $request->header('Authorization')[0]);
        $this->assertStringStartsWith($payment->id, $sent['tx_ref']);
        $this->assertSame([
            'tx_ref' => $sent['tx_ref'],
            'amount' => $asked,
            'currency' => $askedIn,
            'payment_options' => 'card',
            'redirect_url' => route('flutterwave-v3.callback', ['payment_id' => $payment->id]),
            'customer' => ['email' => 'noura@example.test', 'name' => 'Noura Customer'],
            'meta' => ['price' => $asked],
            'customizations' => ['title' => 'The Shop', 'description' => $payment->id],
        ], $sent);
    }

    public function test_every_start_of_a_payment_has_a_reference_of_its_own(): void
    {
        $payment = $this->aWaitingTopUp(currency: 'USD');
        $this->flutterwaveOpensAPage();

        $this->start('flutterwave-v3/pay', $payment);
        $this->start('flutterwave-v3/pay', $payment);

        [$first, $second] = array_map(static fn ($request): string => $request->data()['tx_ref'], $this->askedAt('POST /v3/payments'));
        $this->assertNotSame($first, $second);
        $this->assertStringStartsWith($payment->id, $first);
        $this->assertStringStartsWith($payment->id, $second);
        $this->assertLessThanOrEqual(100, strlen($first), 'Flutterwave takes no longer reference');
    }

    /** @return array<string, array{array<string, mixed>, int}> */
    public static function noPageToPayOn(): array
    {
        return [
            'a refusal' => [['status' => 'error', 'message' => 'Invalid authorization key', 'data' => null], 401],
            'an answer without a page' => [['status' => 'success', 'message' => 'Hosted Link', 'data' => []], 200],
        ];
    }

    #[DataProvider('noPageToPayOn')]
    public function test_a_payment_flutterwave_opens_no_page_for_is_answered_and_stays_as_it_was(array $answer, int $status): void
    {
        $payment = $this->aWaitingTopUp(currency: 'USD');
        $this->provider = ['*' => Http::response($answer, $status)];

        $this->start('flutterwave-v3/pay', $payment)->assertOk()->assertSeeText('We can not process your payment');

        $this->assertNothingHappenedTo($payment);
    }

    public function test_the_transaction_is_looked_up_under_the_key_of_the_shop(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->theProviderTook(for: $payment);

        $this->theCustomerComesBack(to: $payment);

        [$question] = $this->askedAt('GET /v3/transactions/' . self::TRANSACTION . '/verify');
        $this->assertSame('Bearer the-secret-key-of-this-test', $question->header('Authorization')[0]);
    }

    /** @return array<string, array{string, bool}> a currency that is not in Flutterwave's list, and whether the shop counts in its coins */
    public static function aCurrencyFlutterwaveDoesNotTake(): array
    {
        return ['riyals' => ['SAR', false], 'dinars' => ['KWD', false], 'dinars, counted in fils' => ['KWD', true]];
    }

    /** What is paid in one currency does not settle a payment in another, so nobody is sent to pay it. */
    #[DataProvider('aCurrencyFlutterwaveDoesNotTake')]
    public function test_a_payment_in_a_currency_flutterwave_does_not_take_is_not_started(string $currency, bool $exact): void
    {
        config([CurrencyMinorUnit::SWITCH => $exact]);
        $payment = $this->aWaitingTopUp(currency: $currency);
        $this->flutterwaveOpensAPage();

        $this->start('flutterwave-v3/pay', $payment)->assertRedirectContains('payment-fail');

        Http::assertNothingSent();
        $this->assertNothingHappenedTo($payment);
        $this->assertSame(
            [['warning', ['gateway' => self::GATEWAY, 'payment' => $payment->id, 'currency' => $currency]]],
            $this->linesThatSay('gateway.currency_not_taken'),
        );
    }

    /** A payment may have been sent to pay in naira before that was so, and what was paid in naira is not a payment in riyals. */
    public function test_a_payment_that_was_charged_in_another_currency_is_not_settled_in_its_own(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->theProviderTook(for: $payment, currency: 'NGN');

        $this->theCustomerComesBack(to: $payment)->assertRedirectContains('payment-fail');

        $this->assertNothingHappenedTo($payment);
        $this->assertAPersonIsToldToCompare($payment);
    }

    /** @return array<string, array{string}> Flutterwave's words for a transaction that is neither paid nor refused */
    public static function neitherAYesNorANo(): array
    {
        return [
            'under way' => ['pending'],
            'a word it has not had before' => ['reviewing'],
            'a yes to another question' => ['success'],
            'a yes in capitals' => ['SUCCESSFUL'],
            'no word' => [''],
        ];
    }

    /** Every one of these comes inside an answer whose own status is a success. */
    #[DataProvider('neitherAYesNorANo')]
    public function test_an_answered_question_is_not_a_paid_transaction(string $status): void
    {
        $payment = $this->aWaitingTopUp();
        $this->theTransactionIs($this->aTransaction(about: $payment, fields: ['status' => $status]));

        $this->theCustomerComesBack(to: $payment)->assertRedirectContains('payment-fail');

        $this->assertNothingHappenedTo($payment);
        $this->assertLeftOpen($payment, said: $status);
    }

    /** @return array<string, array{string}> */
    public static function theWordInTheAddress(): array
    {
        return ['successful' => ['successful'], 'completed' => ['completed'], 'failed' => ['failed'], 'cancelled' => ['cancelled'], 'none' => ['']];
    }

    #[DataProvider('theWordInTheAddress')]
    public function test_a_payment_that_was_made_is_settled_whatever_the_address_says(string $word): void
    {
        $payment = $this->aWaitingTopUp();
        $this->theProviderTook(for: $payment);

        $this->theCustomerBrings(['status' => $word, 'tx_ref' => $this->aReferenceTo($payment), 'transaction_id' => self::TRANSACTION], to: $payment)
            ->assertRedirectContains('payment-success');

        $this->assertSettledOnce($payment);
    }

    #[DataProvider('theWordInTheAddress')]
    public function test_a_payment_that_was_refused_fails_whatever_the_address_says(string $word): void
    {
        $payment = $this->aWaitingTopUp();
        $this->theProviderRefused($payment);

        $this->theCustomerBrings(['status' => $word, 'tx_ref' => $this->aReferenceTo($payment), 'transaction_id' => self::TRANSACTION], to: $payment)
            ->assertRedirectContains('payment-fail');

        $this->assertFailedOnce($payment);
    }

    /** Flutterwave gives a transaction its number when the customer pays. Who turned back before that comes without one, and may still pay. */
    public function test_a_customer_who_turned_back_fails_no_payment(): void
    {
        $payment = $this->aWaitingTopUp();

        $this->theCustomerBrings(['status' => 'cancelled', 'tx_ref' => $this->aReferenceTo($payment)], to: $payment)
            ->assertRedirectContains('payment-fail');

        Http::assertNothingSent();
        $this->assertNothingHappenedTo($payment);
    }

    /** @return array<string, array{string}> */
    public static function whatIsNoTransaction(): array
    {
        return [
            'another address' => ['../../v3/balances'],
            'an address with a question' => ['288200108?expand=1'],
            'a word' => ['latest'],
            'a number of another kind' => ['2882.5'],
            'too long' => ['123456789012345678901'],
        ];
    }

    #[DataProvider('whatIsNoTransaction')]
    public function test_only_a_transactions_number_is_asked_about(string $named): void
    {
        $payment = $this->aWaitingTopUp();

        $this->theCustomerComesBack(to: $payment, from: $named)->assertRedirectContains('payment-fail');

        Http::assertNothingSent();
        $this->assertNothingHappenedTo($payment);
    }

    /** @return array<string, array{array<string, mixed>, bool}> what the customer was charged for a payment of 100.00, and whether that pays for it */
    public static function whatTheCustomerWasCharged(): array
    {
        return [
            'the fee on top, borne by the customer' => [['amount' => 100, 'charged_amount' => 101.4, 'app_fee' => 1.4], true],
            'less than was asked for' => [['amount' => 100, 'charged_amount' => 99.99], false],
            'the payment, and no word of what was charged' => [['amount' => 100, 'charged_amount' => null], true],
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

    /** Such a transaction names no payment, and is held by its amount, its currency and by settling one payment only. */
    public function test_a_payment_that_was_started_before_its_reference_named_it_is_settled_once(): void
    {
        $payment = $this->aWaitingTopUp();
        $another = $this->aWaitingTopUp();
        $this->theTransactionIs($this->aTransaction(about: $payment, fields: ['tx_ref' => self::OLD_REFERENCE]));

        $this->theCustomerComesBack(to: $payment)->assertRedirectContains('payment-success');
        $this->theCustomerComesBack(to: $payment)->assertRedirectContains('payment-success');
        $this->theCustomerComesBack(to: $another)->assertRedirectContains('payment-fail');

        $this->assertSettledOnce($payment);
        $this->assertNothingHappenedTo($another);
    }

    public function test_a_payment_that_was_started_before_its_reference_named_it_is_held_by_its_amount(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->theTransactionIs($this->aTransaction(about: $payment, fields: [
            'tx_ref' => self::OLD_REFERENCE, 'amount' => 1, 'charged_amount' => 100,
        ]));

        $this->theCustomerComesBack(to: $payment)->assertRedirectContains('payment-fail');

        $this->assertNothingHappenedTo($payment);
    }

    /** @return array<string, array{string}> */
    public static function aReferenceOfAnotherMaking(): array
    {
        return ['of a link' => ['LiveCardTest'], 'of another shop' => ['hooli-tx-1920bbtytty'], 'none' => ['']];
    }

    /** The account the shop has at Flutterwave may take money for something else as well, and no such transaction was started here. */
    #[DataProvider('aReferenceOfAnotherMaking')]
    public function test_a_transaction_this_shop_did_not_start_settles_none_of_its_payments(string $reference): void
    {
        $payment = $this->aWaitingTopUp();
        $this->theTransactionIs($this->aTransaction(about: $payment, fields: ['tx_ref' => $reference]));

        $this->theCustomerComesBack(to: $payment)->assertRedirectContains('payment-fail');

        $this->assertNothingHappenedTo($payment);
        $this->assertLeftOpen($payment, said: 'successful', saysTaken: true);
    }

    /** An operator who has not filled the settings in yet has a gateway that takes no payment, and not a shop that breaks. */
    public function test_a_shop_without_flutterwaves_settings_is_answered_at_both_ends(): void
    {
        $payment = $this->aWaitingTopUp(currency: 'USD');
        $this->switchOn(settings: []);
        $this->provider = ['*' => Http::response(['status' => 'error', 'message' => 'Authorization required', 'data' => null], 401)];

        $this->start('flutterwave-v3/pay', $payment)->assertOk()->assertSeeText('We can not process your payment');
        $this->theCustomerComesBack(to: $payment)->assertRedirectContains('payment-fail');

        $this->assertNothingHappenedTo($payment);
    }

    /** What Flutterwave answers about a transaction, printed as its documentation prints it. */
    private function aTransaction(PaymentRequest $about, array $fields = []): array
    {
        return $fields + [
            'id' => (int) self::TRANSACTION,
            'tx_ref' => $this->aReferenceTo($about),
            'flw_ref' => 'TheShop/FLW275407301',
            'device_fingerprint' => 'N/A',
            'amount' => 100,
            'currency' => 'SAR',
            'charged_amount' => 100,
            'app_fee' => 1.4,
            'merchant_fee' => 0,
            'processor_response' => 'Approved by Financial Institution',
            'auth_model' => 'PIN',
            'ip' => '::ffff:203.0.113.7',
            'narration' => 'CARD Transaction ',
            'status' => 'successful',
            'payment_type' => 'card',
            'created_at' => '2026-12-22T14:31:16.000Z',
            'account_id' => 17321,
            'card' => [
                'first_6digits' => '232343', 'last_4digits' => '4567', 'issuer' => 'TEST BANK CREDIT', 'country' => 'SA', 'type' => 'VERVE',
            ],
            'meta' => ['price' => '100'],
            'amount_settled' => 98.6,
            'customer' => ['id' => 216519823, 'name' => 'Noura Customer', 'phone_number' => 'N/A', 'email' => 'noura@example.test'],
        ];
    }

    private function theTransactionIs(array $transaction): void
    {
        $this->provider = ["GET /v3/transactions/{$transaction['id']}/verify" => Http::response([
            'status' => 'success', 'message' => 'Transaction fetched successfully', 'data' => $transaction,
        ])];
    }

    private function flutterwaveOpensAPage(): void
    {
        $this->provider = ['POST /v3/payments' => Http::response([
            'status' => 'success', 'message' => 'Hosted Link', 'data' => ['link' => self::PAGE],
        ])];
    }

    private function aReferenceTo(PaymentRequest $payment): string
    {
        return $payment->id . '-aTt3mPt1';
    }

    /** @param array<string, string> $brought what Flutterwave adds to the address the customer is sent back to */
    private function theCustomerBrings(array $brought, PaymentRequest $to): TestResponse
    {
        return $this->get('/payment/flutterwave-v3/callback?' . http_build_query(['payment_id' => $to->id] + $brought));
    }
}
