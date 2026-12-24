<?php

namespace Tests\Feature\Payments;

use App\Models\PaymentRequest;
use App\Services\Payments\CurrencyMinorUnit;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\AskedGatewayTestCase;

/**
 * PayTabs is asked what became of the transaction it names, and settles the payment it was started for, at its amount and in its currency (D2-11).
 *
 * It names the transaction twice, at one address and in two ways: its server posts a notification, and the customer's browser brings a form. Each is
 * signed with the shop's own key and neither says anything that is believed: the transaction is looked up. Either of them settles the payment, and
 * both settle it once.
 */
class PaytabsSettlesItsOwnPaymentTest extends AskedGatewayTestCase
{
    protected const GATEWAY = 'paytabs';

    protected const TRANSACTION = 'TST2235601368418';

    protected const ANOTHER_TRANSACTION = 'TST2235601368555';

    private const KEY = 'the-server-key-of-this-test';

    private const PAGE = 'https://secure.paytabs.test/payment/page/5A8D3B4182E43C5F6E7D8C9B0A1F2E3D';

    protected function settings(): array
    {
        return ['profile_id' => '70518', 'server_key' => self::KEY, 'base_url' => 'https://secure.paytabs.test'];
    }

    protected function theProviderTook(PaymentRequest $for, mixed $amount = '100.00', string $currency = 'SAR', ?string $in = null): void
    {
        $this->theTransactionIs($this->aTransaction(about: $for, letter: 'A', fields: [
            'tran_ref' => $in ?? self::TRANSACTION,
            'cart_amount' => $amount,
            'cart_currency' => $currency,
            'tran_total' => $amount,
            'tran_currency' => $currency,
        ]));
    }

    protected function theProviderRefused(PaymentRequest $payment): void
    {
        $this->theTransactionIs($this->aTransaction(about: $payment, letter: 'D'));
    }

    protected function theCustomerComesBack(PaymentRequest $to, ?string $from = null): TestResponse
    {
        return $this->theBrowserPosts($this->signed($this->aReturn(of: $to, transaction: $from ?? self::TRANSACTION)), to: $to);
    }

    /** @return array<string, array{string, string, bool, int|float}> the stored amount, its currency, the switch, and the figure PayTabs is asked for */
    public static function whatPaytabsIsAskedFor(): array
    {
        return [
            'riyals' => ['100', 'SAR', false, 100],
            'riyals and halalas' => ['49.95', 'SAR', false, 49.95],
            'an unrounded amount' => ['33.3333333333', 'SAR', false, 33.33],
            'dinars, as it ships' => ['10.234', 'KWD', false, 10.23],
            'dinars, counted in fils' => ['10.234', 'KWD', true, 10.234],
            'riyals, whatever the switch says' => ['33.3333333333', 'SAR', true, 33.33],
        ];
    }

    #[DataProvider('whatPaytabsIsAskedFor')]
    public function test_a_payment_is_started_at_its_amount_in_its_currency_and_under_its_own_id(
        string $amount,
        string $currency,
        bool $exact,
        int|float $asked,
    ): void {
        config([CurrencyMinorUnit::SWITCH => $exact]);
        $payment = $this->aWaitingTopUp(amount: $amount, currency: $currency);
        $this->provider = ['POST /payment/request' => Http::response([
            'tran_ref' => self::TRANSACTION, 'cart_id' => $payment->id, 'redirect_url' => self::PAGE,
        ])];

        $this->start('paytabs/pay', $payment)->assertRedirect(self::PAGE);

        [$request] = $this->askedAt('POST /payment/request');
        $nowhere = ['street1' => 'N/A', 'city' => 'N/A', 'state' => 'N/A', 'country' => 'N/A'];
        $this->assertSame(self::KEY, $request->header('authorization')[0]);
        $this->assertSame([
            'tran_type' => 'sale',
            'tran_class' => 'ecom',
            'cart_id' => $payment->id,
            'cart_currency' => $currency,
            'cart_amount' => $asked,
            'cart_description' => 'products',
            'paypage_lang' => 'en',
            'callback' => $this->addressOfTheReturn($payment),
            'return' => $this->addressOfTheReturn($payment),
            'customer_details' => ['name' => 'Noura Customer', 'email' => 'noura@example.test', 'phone' => '0500000000'] + $nowhere + ['zip' => '00000'],
            'shipping_details' => ['name' => 'N/A', 'email' => 'N/A', 'phone' => 'N/A'] + $nowhere + ['zip' => '0000'],
            'user_defined' => ['udf9' => 'UDF9', 'udf3' => 'UDF3'],
            'profile_id' => '70518',
        ], json_decode($request->body(), true));
    }

    public function test_a_payment_paytabs_opens_no_page_for_is_answered_and_stays_as_it_was(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->provider = ['*' => Http::response(['code' => 1, 'message' => 'Authentication failed. Check authentication header.'], 401)];

        $this->assertAnsweredWithoutAPage($this->start('paytabs/pay', $payment));

        $this->assertNothingHappenedTo($payment);
    }

    public function test_the_transaction_is_looked_up_under_the_profile_and_the_key_of_the_shop(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->theProviderTook(for: $payment);

        $this->theCustomerComesBack(to: $payment);

        [$question] = $this->askedAt('POST /payment/query');
        $this->assertSame(['tran_ref' => self::TRANSACTION, 'profile_id' => '70518'], $question->data());
        $this->assertSame(self::KEY, $question->header('authorization')[0]);
    }

    /** The address of PayTabs is typed by an operator, with a slash at its end or without one. */
    public function test_a_slash_at_the_end_of_the_address_changes_nothing(): void
    {
        $this->switchOn(settings: ['base_url' => 'https://secure.paytabs.test/'] + $this->settings());
        $payment = $this->aWaitingTopUp();
        $this->theProviderTook(for: $payment);

        $this->theCustomerComesBack(to: $payment)->assertRedirectContains('payment-success');

        $this->assertSettledOnce($payment);
    }

    /** The customer paid and closed the page: PayTabs' server is the only one who tells the shop. */
    public function test_the_notification_alone_settles_the_payment_and_is_answered_without_a_page(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->theProviderTook(for: $payment);

        $this->theServerNotifies($payment)->assertOk()->assertJsonPath('response_code', GATEWAYS_DEFAULT_200['response_code']);

        $this->assertSettledOnce($payment);
    }

    public function test_the_notification_and_the_customer_arriving_together_settle_the_payment_once(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->theProviderTook(for: $payment);
        $this->meanwhile = fn () => $this->theServerNotifies($payment)->assertOk();

        $this->theCustomerComesBack(to: $payment)->assertRedirectContains('payment-success');

        $this->assertNull($this->meanwhile);
        $this->assertSettledOnce($payment);
    }

    /** There is nothing left to tell the shop about it, so PayTabs need not send it again. */
    public function test_a_notification_about_a_settled_payment_is_acknowledged_while_paytabs_cannot_be_asked(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->theProviderTook(for: $payment);
        $this->theCustomerComesBack(to: $payment);
        $this->provider = ['*' => Http::failedConnection()];

        $this->theServerNotifies($payment)->assertOk();

        $this->assertSettledOnce($payment);
    }

    /** The customer's own question to PayTabs got lost, and the notification's did not: the customer paid, and the page says so. */
    public function test_a_customer_whose_payment_was_settled_by_the_notification_is_not_told_it_failed(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->theProviderTook(for: $payment);
        $answer = $this->provider['POST /payment/query'];
        $this->provider['POST /payment/query'] = function () use ($payment, $answer): Closure {
            $this->provider['POST /payment/query'] = $answer;
            $this->theServerNotifies($payment)->assertOk();

            return Http::failedConnection();
        };

        $response = $this->theCustomerComesBack(to: $payment);

        $response->assertRedirectContains('payment-success');
        $this->assertSettledOnce($payment);
    }

    /** @return array<string, array{string}> PayTabs' own words for a sale that took no money */
    public static function aRefusal(): array
    {
        return ['declined' => ['D'], 'an error' => ['E'], 'expired' => ['X'], 'cancelled by the customer' => ['C'], 'voided' => ['V']];
    }

    #[DataProvider('aRefusal')]
    public function test_every_word_paytabs_has_for_money_it_did_not_take_fails_the_payment(string $letter): void
    {
        $payment = $this->aWaitingTopUp();
        $this->theTransactionIs($this->aTransaction(about: $payment, letter: $letter));

        $this->theServerNotifies($payment)->assertOk();

        $this->assertFailedOnce($payment);
    }

    /** @return array<string, array{string}> */
    public static function neitherAYesNorANo(): array
    {
        return [
            'on hold for a review' => ['H'],
            'pending' => ['P'],
            'a letter it has not had before' => ['Z'],
            'a yes in small print' => ['a'],
            'no letter' => [''],
        ];
    }

    #[DataProvider('neitherAYesNorANo')]
    public function test_a_payment_that_is_still_undecided_is_left_as_it_is_and_asked_about_again(string $letter): void
    {
        $payment = $this->aWaitingTopUp();
        $this->theTransactionIs($this->aTransaction(about: $payment, letter: $letter));

        $this->theCustomerComesBack(to: $payment)->assertRedirectContains('payment-fail');
        $this->assertLeftOpen($payment, said: $letter);
        $this->theServerNotifies($payment)->assertStatus(503);

        $this->assertNothingHappenedTo($payment);
    }

    public function test_a_payment_that_was_on_hold_is_settled_when_paytabs_has_decided(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->theTransactionIs($this->aTransaction(about: $payment, letter: 'H'));
        $this->theCustomerComesBack(to: $payment);

        $this->theProviderTook(for: $payment);
        $this->theServerNotifies($payment)->assertOk();

        $this->assertSettledOnce($payment);
    }

    /** PayTabs answers a question it cannot answer with a code and a sentence, and that is no transaction at all. */
    public function test_an_answer_that_is_no_transaction_settles_nothing_and_fails_nothing(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->theTransactionIs(['code' => 4, 'message' => 'Transaction not found', 'trace' => 'PMNT0402.6385C7B1.00012D5B']);

        $this->theCustomerComesBack(to: $payment)->assertRedirectContains('payment-fail');

        $this->assertNothingHappenedTo($payment);
    }

    /** @return array<string, array{array<string, string>}> the cart of a sale this shop did not start */
    public static function aCartOfAnotherMaking(): array
    {
        return ['another number' => [['cart_id' => 'INV-1001']], 'none' => [['cart_id' => '']]];
    }

    #[DataProvider('aCartOfAnotherMaking')]
    public function test_a_sale_that_names_no_payment_of_this_shop_settles_nothing(array $cart): void
    {
        $payment = $this->aWaitingTopUp();
        $this->theTransactionIs($this->aTransaction(about: $payment, letter: 'A', fields: $cart));

        $this->theCustomerComesBack(to: $payment)->assertRedirectContains('payment-fail');

        $this->assertNothingHappenedTo($payment);
        $this->assertLeftOpen($payment, said: 'A', saysTaken: true);
    }

    /** The type is read to tell a refund from a sale, and an answer that leaves it out has said nothing of a refund. */
    public function test_an_answer_that_leaves_out_the_type_of_the_transaction_settles_the_payment(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->theTransactionIs(Arr::except($this->aTransaction(about: $payment, letter: 'A'), 'tran_type'));

        $this->theCustomerComesBack(to: $payment)->assertRedirectContains('payment-success');

        $this->assertSettledOnce($payment);
    }

    /** A refund is approved as well, and says that the money went back. */
    public function test_an_approved_refund_of_the_payment_does_not_settle_it(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->theTransactionIs($this->aTransaction(about: $payment, letter: 'A', fields: [
            'tran_type' => 'Refund', 'previous_tran_ref' => self::ANOTHER_TRANSACTION,
        ]));

        $this->theServerNotifies($payment);

        $this->assertNothingHappenedTo($payment);
        $this->assertLeftOpen($payment, said: 'A');
    }

    /** @return array<string, array{array<string, string>, bool}> what was charged for a cart of 100.00 riyals, and whether that pays for it */
    public static function whatTheCardWasCharged(): array
    {
        return [
            'less than the cart, for a discount' => [['tran_total' => '90.00', 'tran_currency' => 'SAR'], false],
            'more than the cart, for a fee' => [['tran_total' => '102.75', 'tran_currency' => 'SAR'], true],
            'the cart, in the money of the card' => [['tran_total' => '26.66', 'tran_currency' => 'USD'], true],
        ];
    }

    #[DataProvider('whatTheCardWasCharged')]
    public function test_a_payment_is_settled_by_what_was_paid_of_it(array $charged, bool $isPaid): void
    {
        $payment = $this->aWaitingTopUp();
        $this->theTransactionIs($this->aTransaction(about: $payment, letter: 'A', fields: $charged));

        $this->theCustomerComesBack(to: $payment)->assertRedirectContains($isPaid ? 'payment-success' : 'payment-fail');

        $isPaid ? $this->assertSettledOnce($payment) : $this->assertNothingHappenedTo($payment);
    }

    /** @return array<string, array{bool, string, bool}> the switch, what PayTabs says it took for 10.234 dinars, and whether that is the payment */
    public static function whatPaytabsTookInDinars(): array
    {
        return [
            'in fils, the amount' => [true, '10.234', true],
            'in fils, the amount without its last coin' => [true, '10.23', false],
            'in fils, a coin more' => [true, '10.235', false],
            'as it ships, the figure it was asked for' => [false, '10.23', true],
            'as it ships, another figure' => [false, '10.24', false],
        ];
    }

    #[DataProvider('whatPaytabsTookInDinars')]
    public function test_a_payment_in_dinars_is_checked_at_the_figure_it_was_asked_for(bool $exact, string $taken, bool $isPaid): void
    {
        config([CurrencyMinorUnit::SWITCH => $exact]);
        $payment = $this->aPaymentInDinars(amount: '10.234');
        $this->theProviderTook(for: $payment, amount: $taken, currency: 'KWD');

        $this->theCustomerComesBack(to: $payment)->assertRedirectContains($isPaid ? 'payment-success' : 'payment-fail');

        $isPaid ? $this->assertSettledOnce($payment) : $this->assertNothingHappenedTo($payment);
    }

    /** The form is signed over its fields, and what is not signed with the shop's key names nothing. */
    public function test_a_form_that_paytabs_did_not_sign_is_answered_and_nothing_is_asked(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->theProviderTook(for: $payment);
        $signed = $this->signed($this->aReturn(of: $payment, transaction: self::ANOTHER_TRANSACTION));

        foreach ([['tranRef' => self::TRANSACTION] + $signed, Arr::except($signed, 'signature'), ['signature' => ''] + $signed] as $form) {
            $this->assertAnsweredWithoutAPage($this->theBrowserPosts($form, to: $payment));
        }

        Http::assertNothingSent();
        $this->assertNothingHappenedTo($payment);
    }

    public function test_a_notification_that_paytabs_did_not_sign_is_answered_and_nothing_is_asked(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->theProviderTook(for: $payment);

        foreach ([hash_hmac('sha256', 'another body', self::KEY), ''] as $signature) {
            $this->assertAnsweredWithoutAPage($this->theServerNotifies($payment, signature: $signature));
        }

        Http::assertNothingSent();
        $this->assertNothingHappenedTo($payment);
    }

    /** The shop trims what it is sent and empties what is blank before a controller sees it; the signature is over what PayTabs sent. */
    public function test_a_form_is_read_as_paytabs_sent_it(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->theProviderTook(for: $payment);
        $form = $this->signed(['respMessage' => ' Authorised ', 'token' => ''] + $this->aReturn(of: $payment, transaction: self::TRANSACTION));

        $this->theBrowserPosts($form, to: $payment)->assertRedirectContains('payment-success');

        $this->assertSettledOnce($payment);
    }

    /** What PayTabs answers to payment/query, printed as its documentation prints it. */
    private function aTransaction(PaymentRequest $about, string $letter, array $fields = []): array
    {
        return $fields + [
            'tran_ref' => self::TRANSACTION,
            'tran_type' => 'Sale',
            'cart_id' => $about->id,
            'cart_description' => 'products',
            'cart_currency' => 'SAR',
            'cart_amount' => '100.00',
            'tran_currency' => 'SAR',
            'tran_total' => '100.00',
            'customer_details' => ['name' => 'Noura Customer', 'email' => 'noura@example.test', 'phone' => '0500000000', 'country' => 'SA'],
            'payment_result' => [
                'response_status' => $letter,
                'response_code' => $letter === 'A' ? '831000' : '316',
                'response_message' => $letter === 'A' ? 'Authorised' : 'Declined',
                'transaction_time' => '2026-12-22T10:15:30Z',
            ],
            'payment_info' => ['payment_method' => 'Visa', 'card_type' => 'Credit', 'payment_description' => '4111 11## #### 1111'],
            'serviceId' => 2,
            'profileId' => 70518,
            'merchantId' => 34567,
            'trace' => 'PMNT0402.6385C7B1.00012D5B',
        ];
    }

    private function theTransactionIs(array $transaction): void
    {
        $this->provider = ['POST /payment/query' => Http::response($transaction)];
    }

    /** The form a browser brings back, before it is signed. */
    private function aReturn(PaymentRequest $of, string $transaction): array
    {
        return [
            'acquirerMessage' => '', 'acquirerRRN' => '', 'cartId' => $of->id, 'customerEmail' => 'noura@example.test', 'respCode' => 'G64181',
            'respMessage' => 'Authorised', 'respStatus' => 'A', 'token' => '', 'tranRef' => $transaction,
        ];
    }

    /** PayTabs signs the fields that are filled, in the order of their names. */
    private function signed(array $form): array
    {
        $filled = array_filter($form);
        ksort($filled);

        return $form + ['signature' => hash_hmac('sha256', http_build_query($filled), self::KEY)];
    }

    private function theBrowserPosts(array $form, PaymentRequest $to): TestResponse
    {
        $asAForm = ['CONTENT_TYPE' => 'application/x-www-form-urlencoded'];

        return $this->call('POST', $this->addressOfTheReturn($to), $form, [], [], $asAForm, http_build_query($form));
    }

    /** PayTabs' own server posts what it knows of the transaction, and signs the whole body of it in a header. */
    private function theServerNotifies(PaymentRequest $payment, ?string $signature = null): TestResponse
    {
        $body = json_encode($this->aTransaction(about: $payment, letter: 'A'));

        return $this->call('POST', $this->addressOfTheReturn($payment), [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_SIGNATURE' => $signature ?? hash_hmac('sha256', $body, self::KEY),
        ], $body);
    }

    private function addressOfTheReturn(PaymentRequest $payment): string
    {
        return route('paytabs.callback', ['payment_id' => $payment->id]);
    }

    /** A dinar is worth a riyal in this shop, so that what is credited is the figure that was paid. */
    private function aPaymentInDinars(string $amount): PaymentRequest
    {
        DB::table('currencies')->insert([
            'name' => 'Kuwaiti Dinar', 'symbol' => 'KWD', 'code' => 'KWD', 'exchange_rate' => 1, 'status' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $this->aWaitingTopUp(amount: $amount, currency: 'KWD');
    }
}
