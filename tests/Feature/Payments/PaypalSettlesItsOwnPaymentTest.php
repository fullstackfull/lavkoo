<?php

namespace Tests\Feature\Payments;

use App\Models\PaymentRequest;
use App\Services\Payments\CurrencyMinorUnit;
use Closure;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\AskedGatewayTestCase;

/**
 * PayPal is asked for the order a customer comes back with, and its money is taken only when the order is this payment's, at its amount and in its
 * currency (D2-11).
 *
 * At PayPal the customer agrees and the shop takes: the return is where the money moves. So the order is read first and captured after, the money of
 * one payment is taken once however often the return arrives, and what PayPal says of the capture is what settles the payment or fails it.
 *
 * The PayPal of this test takes the money of an approved order once, and answers a request id it has seen with what it answered the first time.
 */
class PaypalSettlesItsOwnPaymentTest extends AskedGatewayTestCase
{
    protected const GATEWAY = 'paypal';

    protected const TRANSACTION = '5O190127TN364715T';

    protected const ANOTHER_TRANSACTION = '8MC585209K746392H';

    private const A_THIRD_TRANSACTION = '2GG279541U471931P';

    private const APPROVAL_PAGE = 'https://www.sandbox.paypal.com/checkoutnow?token=5O190127TN364715T';

    /** @var array<string, array<string, mixed>> the orders PayPal holds, by their id */
    private array $orders = [];

    /** @var array<string, array{array<string, mixed>, int}> what PayPal answered to a capture, by the id of the request */
    private array $answered = [];

    /** What the next capture comes to: the status of the capture, or PayPal's reason for not making one. */
    private string $outcome = 'COMPLETED';

    protected function settings(): array
    {
        return ['client_id' => 'the-client-id-of-this-test', 'client_secret' => 'the-client-secret-of-this-test'];
    }

    protected function theProviderTook(PaymentRequest $for, mixed $amount = '100.00', string $currency = 'SAR', ?string $in = null): void
    {
        $this->theCustomerAgreedTo($this->anOrder(for: $for, amount: $amount, currency: $currency, id: $in ?? self::TRANSACTION));
    }

    protected function theProviderRefused(PaymentRequest $payment): void
    {
        $this->theProviderTook(for: $payment);
        $this->outcome = 'INSTRUMENT_DECLINED';
    }

    protected function theCustomerComesBack(PaymentRequest $to, ?string $from = null): TestResponse
    {
        return $this->get('/payment/paypal/success?' . http_build_query([
            'payment_id' => $to->id, 'token' => $from ?? self::TRANSACTION, 'PayerID' => 'QYR5Z8XDVJNXQ',
        ]));
    }

    /** @return array<string, array{string, string, bool, string}> the stored amount, its currency, the switch, and the figure PayPal is asked for */
    public static function whatPaypalIsAskedFor(): array
    {
        return [
            'dollars' => ['100', 'USD', false, '100.00'],
            'dollars and cents' => ['1234.5', 'USD', false, '1234.50'],
            'an unrounded amount' => ['33.3333333333', 'EUR', false, '33.33'],
            'a currency of three places, as it ships' => ['10.234', 'KWD', false, '10.23'],
            'a currency of three places, counted in its own coin' => ['10.234', 'KWD', true, '10.234'],
            'dollars, whatever the switch says' => ['33.3333333333', 'USD', true, '33.33'],
        ];
    }

    #[DataProvider('whatPaypalIsAskedFor')]
    public function test_an_order_is_opened_at_the_payments_amount_in_its_currency_and_under_its_id(
        string $amount,
        string $currency,
        bool $exact,
        string $asked,
    ): void {
        config([CurrencyMinorUnit::SWITCH => $exact]);
        $payment = $this->aWaitingTopUp(amount: $amount, currency: $currency);
        $this->payPalOpensAnOrder(links: $this->linksOf(self::TRANSACTION));

        $this->start('paypal/pay', $payment)->assertRedirect(self::APPROVAL_PAGE);

        [$request] = $this->askedAt('POST /v2/checkout/orders');
        $this->assertSame('Bearer A21AAFEpH4PsADK7qSS7pSRsgz', $request->header('Authorization')[0]);
        $this->assertSame([
            'intent' => 'CAPTURE',
            'purchase_units' => [[
                'reference_id' => $payment->id,
                'amount' => ['currency_code' => $currency, 'value' => $asked],
                'description' => 'payment ID :' . $payment->id,
            ]],
            'application_context' => [
                'return_url' => route('paypal.success', ['payment_id' => $payment->id]),
                'cancel_url' => route('paypal.cancel', ['payment_id' => $payment->id]),
            ],
        ], $request->data());
    }

    /** @return array<string, array{list<array<string, string>>}> the ways PayPal has of naming the page the customer agrees on */
    public static function whereThePageStands(): array
    {
        $order = 'https://api-m.sandbox.paypal.com/v2/checkout/orders/' . self::TRANSACTION;
        $page = ['href' => self::APPROVAL_PAGE, 'method' => 'GET'];
        $self = ['href' => $order, 'rel' => 'self', 'method' => 'GET'];
        $capture = ['href' => $order . '/capture', 'rel' => 'capture', 'method' => 'POST'];

        return [
            'second' => [[$self, ['rel' => 'approve'] + $page, $capture]],
            'last' => [[$self, $capture, ['rel' => 'approve'] + $page]],
            'under its other name' => [[$self, ['rel' => 'payer-action'] + $page]],
        ];
    }

    #[DataProvider('whereThePageStands')]
    public function test_the_customer_is_sent_to_the_page_paypal_names_for_it(array $links): void
    {
        $payment = $this->aWaitingTopUp();
        $this->payPalOpensAnOrder(links: $links);

        $this->start('paypal/pay', $payment)->assertRedirect(self::APPROVAL_PAGE);
    }

    public function test_a_payment_paypal_opens_no_order_for_is_answered_and_stays_as_it_was(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->provider = ['*' => Http::response(['error' => 'invalid_client', 'error_description' => 'Client Authentication failed'], 401)];

        $this->assertAnsweredWithoutAPage($this->start('paypal/pay', $payment));

        $this->assertNothingHappenedTo($payment);
    }

    public function test_the_order_is_read_before_its_money_is_taken(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->theProviderTook(for: $payment);

        $this->theCustomerComesBack(to: $payment);

        $this->assertSame(
            ['POST /v1/oauth2/token', 'GET /v2/checkout/orders/' . self::TRANSACTION, 'POST /v2/checkout/orders/' . self::TRANSACTION . '/capture'],
            Http::recorded()->map(static fn (array $pair): string => $pair[0]->method() . ' ' . parse_url($pair[0]->url(), PHP_URL_PATH))->all(),
        );
        [$capture] = $this->askedAt('POST /v2/checkout/orders/' . self::TRANSACTION . '/capture');
        $this->assertSame('return=representation', $capture->header('Prefer')[0]);
        $this->assertSame('application/json', $capture->header('Content-Type')[0]);
        $this->assertLessThanOrEqual(38, strlen($capture->header('PayPal-Request-Id')[0]), 'PayPal takes no longer id');
    }

    #[DataProvider('somethingOtherThanThePayment')]
    public function test_the_money_of_an_order_that_is_not_the_payments_is_not_taken(mixed $amount, string $currency): void
    {
        $payment = $this->aWaitingTopUp();
        $this->theProviderTook(for: $payment, amount: $amount, currency: $currency);

        $this->theCustomerComesBack(to: $payment);

        $this->assertSame([], $this->askedAt('POST /v2/checkout/orders/' . self::TRANSACTION . '/capture'));
    }

    public function test_the_money_of_an_order_of_another_payment_is_not_taken(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->theProviderTook(for: $this->aWaitingTopUp());

        $this->theCustomerComesBack(to: $payment);

        $this->assertSame([], $this->askedAt('POST /v2/checkout/orders/' . self::TRANSACTION . '/capture'));
    }

    /** @return array<string, array{string}> PayPal's words for an order the customer has not agreed to */
    public static function anOrderTheCustomerDidNotAgreeTo(): array
    {
        return ['created' => ['CREATED'], 'saved' => ['SAVED'], 'waiting for the customer' => ['PAYER_ACTION_REQUIRED']];
    }

    #[DataProvider('anOrderTheCustomerDidNotAgreeTo')]
    public function test_an_order_the_customer_did_not_agree_to_is_left_as_it_is(string $status): void
    {
        $payment = $this->aWaitingTopUp();
        $this->payPalHolds(['status' => $status] + $this->anOrder(for: $payment));

        $this->theCustomerComesBack(to: $payment)->assertRedirectContains('payment-fail');

        $this->assertNothingHappenedTo($payment);
        $this->assertSame([], $this->askedAt('POST /v2/checkout/orders/' . self::TRANSACTION . '/capture'));
    }

    public function test_an_order_whose_money_was_taken_before_is_concluded_from_paypals_record_of_it(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->payPalHolds($this->captured($this->anOrder(for: $payment), 'COMPLETED'));

        $this->theCustomerComesBack(to: $payment)->assertRedirectContains('payment-success');

        $this->assertSettledOnce($payment);
        $this->assertSame([], $this->askedAt('POST /v2/checkout/orders/' . self::TRANSACTION . '/capture'));
    }

    /** @return array<string, array{string}> what PayPal wrote down of the capture of another payment's order */
    public static function whatBecameOfAnotherPaymentsOrder(): array
    {
        return ['its money was taken' => ['COMPLETED'], 'its money was refused' => ['DECLINED']];
    }

    #[DataProvider('whatBecameOfAnotherPaymentsOrder')]
    public function test_paypals_record_of_another_payments_order_settles_nothing_and_fails_nothing(string $capture): void
    {
        $payment = $this->aWaitingTopUp();
        $another = $this->aWaitingTopUp();
        $this->payPalHolds($this->captured($this->anOrder(for: $another), $capture));

        $this->theCustomerComesBack(to: $payment)->assertRedirectContains('payment-fail');

        $this->assertNothingHappenedTo($payment);
        $this->assertNothingHappenedTo($another);
        $this->assertSame($payment->additional_data, $payment->fresh()->additional_data, 'and it is no refusal of this payment');
    }

    /** An order that was opened without a reference carries PayPal's own word for that, and this shop opens none without one. */
    public function test_an_order_that_names_no_payment_of_this_shop_settles_nothing(): void
    {
        $payment = $this->aWaitingTopUp();
        $order = $this->captured($this->anOrder(for: $payment), 'COMPLETED');
        $order['purchase_units'][0]['reference_id'] = 'default';
        $this->payPalHolds($order);

        $this->theCustomerComesBack(to: $payment)->assertRedirectContains('payment-fail');

        $this->assertNothingHappenedTo($payment);
        $this->assertLeftOpen($payment, said: 'COMPLETED', saysTaken: true);
    }

    public function test_an_order_that_was_called_off_fails_the_payment(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->payPalHolds(['status' => 'VOIDED'] + $this->anOrder(for: $payment));

        $this->theCustomerComesBack(to: $payment)->assertRedirectContains('payment-fail');

        $this->assertFailedOnce($payment);
    }

    /** @return array<string, array{string}> PayPal's words for a capture that took nothing, as a status or as a reason */
    public static function aRefusal(): array
    {
        return [
            'declined' => ['DECLINED'],
            'failed' => ['FAILED'],
            'the card was declined' => ['INSTRUMENT_DECLINED'],
            'the payment was refused' => ['TRANSACTION_REFUSED'],
        ];
    }

    #[DataProvider('aRefusal')]
    public function test_every_word_paypal_has_for_money_it_did_not_take_fails_the_payment(string $outcome): void
    {
        $payment = $this->aWaitingTopUp();
        $this->theProviderTook(for: $payment);
        $this->outcome = $outcome;

        $this->theCustomerComesBack(to: $payment)->assertRedirectContains('payment-fail');

        $this->assertFailedOnce($payment);
    }

    /** @return array<string, array{string}> what a capture comes to that is neither a yes nor a no, as a status or as a reason */
    public static function neitherAYesNorANo(): array
    {
        return [
            'under review' => ['PENDING'],
            'given back' => ['REFUNDED'],
            'given back in part' => ['PARTIALLY_REFUNDED'],
            'a word it has not had before' => ['ON_ITS_WAY'],
            'a reason about the request' => ['ORDER_NOT_APPROVED'],
        ];
    }

    #[DataProvider('neitherAYesNorANo')]
    public function test_a_capture_that_is_still_undecided_is_left_as_it_is(string $outcome): void
    {
        $payment = $this->aWaitingTopUp();
        $this->theProviderTook(for: $payment);
        $this->outcome = $outcome;

        $this->theCustomerComesBack(to: $payment)->assertRedirectContains('payment-fail');

        $this->assertNothingHappenedTo($payment);
        $this->assertLeftOpen($payment, said: str_contains($outcome, 'ORDER_') ? 'APPROVED' : $outcome);
    }

    public function test_a_capture_that_was_under_review_settles_the_payment_when_paypal_has_decided(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->theProviderTook(for: $payment);
        $this->outcome = 'PENDING';
        $this->theCustomerComesBack(to: $payment);

        $this->payPalHolds($this->captured($this->anOrder(for: $payment), 'COMPLETED'));
        $this->theCustomerComesBack(to: $payment)->assertRedirectContains('payment-success');

        $this->assertSettledOnce($payment);
    }

    /** What settles a payment is what was taken, and an order of the right amount does not say that all of it was. */
    public function test_a_capture_of_less_than_the_order_settles_nothing(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->payPalHolds($this->captured($this->anOrder(for: $payment), 'COMPLETED', amount: '99.99'));

        $this->theCustomerComesBack(to: $payment)->assertRedirectContains('payment-fail');

        $this->assertNothingHappenedTo($payment);
    }

    /** The money was taken and the answer that says so got lost: PayPal's record of the order is what is left to read. */
    public function test_a_capture_whose_answer_got_lost_is_concluded_from_paypals_record_of_the_order(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->theProviderTook(for: $payment);
        $this->theAnswerToTheCaptureGetsLost(isTaken: true);

        $this->theCustomerComesBack(to: $payment)->assertRedirectContains('payment-success');

        $this->assertSettledOnce($payment);
    }

    /** The money was taken, and neither the answer nor PayPal's record could be read: what is left is a line that says which payment it is. */
    public function test_a_capture_nobody_could_say_anything_about_is_written_down(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->theProviderTook(for: $payment);
        $this->theAnswerToTheCaptureGetsLost(isTaken: true, andTheRecordOfTheOrder: true);

        $this->theCustomerComesBack(to: $payment)->assertRedirectContains('payment-fail');

        $this->assertNothingHappenedTo($payment);
        $this->assertLeftOpen($payment);
    }

    /** Nothing was taken and nobody knows it yet. The next return asks for the same capture again, so that what was taken is not taken twice. */
    public function test_a_capture_that_never_reached_paypal_is_asked_for_again_as_the_same_one(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->theProviderTook(for: $payment);
        $this->theAnswerToTheCaptureGetsLost(isTaken: false);

        $this->theCustomerComesBack(to: $payment)->assertRedirectContains('payment-fail');
        $this->assertNothingHappenedTo($payment);
        $this->payPalAnswers();
        $this->theCustomerComesBack(to: $payment)->assertRedirectContains('payment-success');

        $this->assertSettledOnce($payment);
        $this->assertCount(1, array_unique($this->requestIdsOfTheCaptures()));
        $this->assertCount(2, $this->requestIdsOfTheCaptures());
    }

    /** Both returns found the order waiting, and both ask for its money. */
    public function test_two_returns_that_take_the_money_at_once_take_it_once(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->theProviderTook(for: $payment);
        $capture = 'POST /v2/checkout/orders/' . self::TRANSACTION . '/capture';
        $answer = $this->provider[$capture];
        $this->provider[$capture] = function (Request $request) use ($capture, $answer, $payment): PromiseInterface {
            $this->provider[$capture] = $answer;
            $this->theCustomerComesBack(to: $payment)->assertRedirectContains('payment-success');

            return $answer($request);
        };

        $this->theCustomerComesBack(to: $payment)->assertRedirectContains('payment-success');

        $this->assertSettledOnce($payment);
        $this->assertCount(2, $this->requestIdsOfTheCaptures());
        $this->assertCount(1, $this->answered, 'to PayPal the two are one capture');
    }

    public function test_an_order_another_request_has_captured_already_is_concluded_from_paypals_record_of_it(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->theProviderTook(for: $payment);
        $this->provider['POST /v2/checkout/orders/' . self::TRANSACTION . '/capture'] = function (): PromiseInterface {
            $this->orders[self::TRANSACTION] = $this->captured($this->orders[self::TRANSACTION], 'COMPLETED');

            return Http::response($this->aReasonNotTo('ORDER_ALREADY_CAPTURED'), 422);
        };

        $this->theCustomerComesBack(to: $payment)->assertRedirectContains('payment-success');

        $this->assertSettledOnce($payment);
    }

    /** The customer agreed to two orders for one payment. The first has settled it, and the money of the second stays where it is. */
    public function test_the_money_of_a_second_order_for_a_settled_payment_is_not_taken(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->theProviderTook(for: $payment);
        $this->theCustomerComesBack(to: $payment)->assertRedirectContains('payment-success');

        $this->theProviderTook(for: $payment, in: self::ANOTHER_TRANSACTION);
        $this->theCustomerComesBack(to: $payment, from: self::ANOTHER_TRANSACTION)->assertRedirectContains('payment-success');

        $this->assertSame([], $this->askedAt('POST /v2/checkout/orders/' . self::ANOTHER_TRANSACTION . '/capture'));
        $this->assertSettledOnce($payment);
    }

    /** @return array<string, array{string}> what PayPal answered to the first capture */
    public static function anAnswerThatTookNothing(): array
    {
        return [
            'the card was declined' => ['INSTRUMENT_DECLINED'],
            'the capture was declined' => ['DECLINED'],
            'the order had expired' => ['ORDER_EXPIRED'],
        ];
    }

    /** PayPal answers a request it has seen with what it answered the first time, so a customer who comes back with another card needs a new one. */
    #[DataProvider('anAnswerThatTookNothing')]
    public function test_a_customer_who_was_refused_can_still_pay(string $refusal): void
    {
        $payment = $this->aWaitingTopUp();
        $this->theProviderTook(for: $payment);
        $this->outcome = $refusal;
        $this->theCustomerComesBack(to: $payment)->assertRedirectContains('payment-fail');

        $this->theProviderTook(for: $payment, in: self::ANOTHER_TRANSACTION);
        $this->outcome = 'COMPLETED';
        $this->theCustomerComesBack(to: $payment, from: self::ANOTHER_TRANSACTION)->assertRedirectContains('payment-success');

        $settled = $this->assertSettledUnder(self::ANOTHER_TRANSACTION, $payment);
        $this->assertSame('web', json_decode($settled->additional_data)->payment_mode, 'what the payment carried before is still there');
        $this->assertCount(2, array_unique($this->requestIdsOfTheCaptures()));
    }

    /** PayPal looked at the first capture for a while and then declined it. The customer learned that from the page, and comes back with another card. */
    public function test_a_customer_whose_capture_was_declined_after_a_review_can_still_pay(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->aCaptureUnderReview(of: $payment);
        $this->payPalDecides('DECLINED');
        $this->theCustomerComesBack(to: $payment)->assertRedirectContains('payment-fail');
        $this->assertFailedOnce($payment);

        $this->theProviderTook(for: $payment, in: self::ANOTHER_TRANSACTION);
        $this->theCustomerComesBack(to: $payment, from: self::ANOTHER_TRANSACTION)->assertRedirectContains('payment-success');

        $this->assertSettledUnder(self::ANOTHER_TRANSACTION, $payment);
        $this->assertCount(2, array_unique($this->requestIdsOfTheCaptures()));
    }

    /** The same, and the customer did not wait for the page: the shop learns of the refusal from the answer to the second capture. */
    public function test_a_customer_who_did_not_wait_for_the_refusal_can_still_pay(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->aCaptureUnderReview(of: $payment);
        $this->payPalDecides('DECLINED');

        $this->theProviderTook(for: $payment, in: self::ANOTHER_TRANSACTION);
        $this->theCustomerComesBack(to: $payment, from: self::ANOTHER_TRANSACTION)->assertRedirectContains('payment-success');

        $this->assertSettledUnder(self::ANOTHER_TRANSACTION, $payment);
    }

    /** The first money was taken after all, so that is what the payment is settled by, and the second stays where it is. */
    public function test_a_second_order_is_not_captured_when_the_first_one_was_paid_after_its_review(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->aCaptureUnderReview(of: $payment);
        $this->payPalDecides('COMPLETED');

        $this->theProviderTook(for: $payment, in: self::ANOTHER_TRANSACTION);
        $this->theCustomerComesBack(to: $payment, from: self::ANOTHER_TRANSACTION)->assertRedirectContains('payment-success');

        $this->assertSettledOnce($payment);
        $this->assertSame('APPROVED', $this->orders[self::ANOTHER_TRANSACTION]['status'], 'the customer pays once');
    }

    public function test_a_second_order_is_not_captured_while_paypal_still_looks_at_the_first(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->aCaptureUnderReview(of: $payment);

        $this->theProviderTook(for: $payment, in: self::ANOTHER_TRANSACTION);
        $this->theCustomerComesBack(to: $payment, from: self::ANOTHER_TRANSACTION)->assertRedirectContains('payment-fail');

        $this->assertNothingHappenedTo($payment);
        $this->assertSame('APPROVED', $this->orders[self::ANOTHER_TRANSACTION]['status'], 'the first may still be paid');
        $this->assertCount(1, array_unique($this->requestIdsOfTheCaptures()));
        $lines = $this->linesThatSay('gateway.outcome_not_known');
        $this->assertSame([self::TRANSACTION, self::TRANSACTION], [$lines[0][1]['reference'], $lines[1][1]['reference']], 'it is the one to look up');
    }

    /** Opening the page of a refused order again is no second refusal: a capture whose answer got lost in the meantime is still asked for as itself. */
    public function test_a_refusal_that_is_read_again_does_not_let_the_money_be_taken_twice(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->aCaptureUnderReview(of: $payment);
        $this->payPalDecides('DECLINED');
        $this->theCustomerComesBack(to: $payment);
        $this->theProviderTook(for: $payment, in: self::ANOTHER_TRANSACTION);
        $this->theAnswerToTheCaptureGetsLost(isTaken: true, of: self::ANOTHER_TRANSACTION, andTheRecordOfTheOrder: true);
        $this->theCustomerComesBack(to: $payment, from: self::ANOTHER_TRANSACTION)->assertRedirectContains('payment-fail');
        $this->theCustomerComesBack(to: $payment)->assertRedirectContains('payment-fail');

        $this->theProviderTook(for: $payment, in: self::A_THIRD_TRANSACTION);
        $this->theCustomerComesBack(to: $payment, from: self::A_THIRD_TRANSACTION)->assertRedirectContains('payment-success');

        $this->assertSettledUnder(self::ANOTHER_TRANSACTION, $payment);
        $this->assertSame('APPROVED', $this->orders[self::A_THIRD_TRANSACTION]['status'], 'the customer pays once');
    }

    /** @return array<string, array{string}> */
    public static function whatIsNoOrderOfPaypals(): array
    {
        return [
            'nothing' => [''],
            'another address' => ['../../v1/billing/plans'],
            'an address with a question' => ['5O190127TN364715T?fields=id'],
            'small letters' => ['5o190127tn364715t'],
            'too long' => [str_repeat('A', 37)],
        ];
    }

    #[DataProvider('whatIsNoOrderOfPaypals')]
    public function test_only_an_order_of_paypals_is_asked_for(string $token): void
    {
        $payment = $this->aWaitingTopUp();

        $this->theCustomerComesBack(to: $payment, from: $token)->assertRedirectContains('payment-fail');

        Http::assertNothingSent();
        $this->assertNothingHappenedTo($payment);
    }

    /** @return array<string, array{array<string, string>, string}> how the payment was started, and what the customer who turned back is sent to */
    public static function whereACustomerWhoTurnedBackLands(): array
    {
        return [
            'the shop itself, which has one page for both' => [['external_redirect_link' => null], 'payment-fail?'],
            'a front end that is told which' => [
                ['external_redirect_link' => 'https://shop.example.test/payment'], 'https://shop.example.test/payment?flag=cancel&&',
            ],
        ];
    }

    #[DataProvider('whereACustomerWhoTurnedBackLands')]
    public function test_a_customer_who_turned_back_fails_no_payment(array $started, string $lands): void
    {
        $payment = $this->aWaitingTopUp();
        DB::table('payment_requests')->where('id', $payment->id)->update($started);

        $this->get('/payment/paypal/cancel?payment_id=' . $payment->id . '&token=' . self::TRANSACTION)->assertRedirectContains($lands);

        $this->assertNothingHappenedTo($payment);
    }

    public function test_a_customer_who_turned_back_from_no_payment_of_this_shop_is_answered(): void
    {
        $gone = $this->aWaitingTopUp();
        DB::table('payment_requests')->delete();

        $this->assertAnsweredWithoutAPage($this->get('/payment/paypal/cancel?payment_id=' . $gone->id));
    }

    /** An operator who has not filled the settings in yet has a gateway that takes no payment, and not a shop that breaks. */
    public function test_a_shop_without_paypals_settings_is_answered_at_both_ends(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->switchOn(settings: []);

        $this->assertAnsweredWithoutAPage($this->start('paypal/pay', $payment));
        $this->theCustomerComesBack(to: $payment)->assertRedirectContains('payment-fail');

        Http::assertNothingSent();
        $this->assertNothingHappenedTo($payment);
    }

    /** An order as PayPal's documentation prints it, that the customer has agreed to. */
    private function anOrder(PaymentRequest $for, mixed $amount = '100.00', string $currency = 'SAR', string $id = self::TRANSACTION): array
    {
        return [
            'id' => $id,
            'intent' => 'CAPTURE',
            'status' => 'APPROVED',
            'payment_source' => ['paypal' => ['email_address' => 'noura@example.test', 'account_id' => 'QYR5Z8XDVJNXQ']],
            'purchase_units' => [[
                'reference_id' => $for->id,
                'amount' => ['currency_code' => $currency, 'value' => $amount],
                'payee' => ['email_address' => 'shop@example.test', 'merchant_id' => 'C7CYMKZDG8D6E'],
                'description' => 'payment ID :' . $for->id,
            ]],
            'payer' => ['name' => ['given_name' => 'Noura', 'surname' => 'Customer'], 'payer_id' => 'QYR5Z8XDVJNXQ'],
            'create_time' => '2026-12-22T10:14:02Z',
            'links' => $this->linksOf($id),
        ];
    }

    private function captured(array $order, string $status, ?string $amount = null): array
    {
        $order['status'] = 'COMPLETED';
        $order['purchase_units'][0]['payments']['captures'] = [[
            'id' => '3C679366HH908993F',
            'status' => $status,
            'amount' => ['value' => $amount ?? $order['purchase_units'][0]['amount']['value']] + $order['purchase_units'][0]['amount'],
            'final_capture' => true,
            'seller_protection' => ['status' => 'ELIGIBLE', 'dispute_categories' => ['ITEM_NOT_RECEIVED', 'UNAUTHORIZED_TRANSACTION']],
            'create_time' => '2026-12-22T10:15:30Z',
            'update_time' => '2026-12-22T10:15:30Z',
        ]];

        return $order;
    }

    private function theCustomerAgreedTo(array $order): void
    {
        $this->payPalHolds($order);
        $capture = "POST /v2/checkout/orders/{$order['id']}/capture";
        $this->provider[$capture] = fn (Request $request): PromiseInterface => $this->capture($order['id'], $request);
    }

    private function payPalHolds(array $order): void
    {
        $this->orders[$order['id']] = $order;
        $this->provider = [
            'POST /v1/oauth2/token' => Http::response($this->aToken()),
        ];
        foreach (array_keys($this->orders) as $id) {
            $this->provider["GET /v2/checkout/orders/{$id}"] = fn (): PromiseInterface => Http::response($this->orders[$id]);
        }
    }

    /** The customer agreed to an order and came back, and PayPal has yet to say whether it takes the money. */
    private function aCaptureUnderReview(PaymentRequest $of): void
    {
        $this->theProviderTook(for: $of);
        $this->outcome = 'PENDING';
        $this->theCustomerComesBack(to: $of)->assertRedirectContains('payment-fail');
        $this->outcome = 'COMPLETED';
    }

    /** PayPal has finished looking at the first order. What it answered to the capture back then stays what it answered. */
    private function payPalDecides(string $status): void
    {
        $this->orders[self::TRANSACTION] = $this->captured($this->orders[self::TRANSACTION], $status);
    }

    private function assertSettledUnder(string $order, PaymentRequest $payment): object
    {
        $settled = DB::table('payment_requests')->where('id', $payment->id)->first();
        $this->assertSame([1, $order], [(int) $settled->is_paid, $settled->transaction_id]);

        return $settled;
    }

    private function capture(string $id, Request $request): PromiseInterface
    {
        [$body, $status] = $this->answered[$request->header('PayPal-Request-Id')[0]] ??= $this->answerToANewCapture($id);

        return Http::response($body, $status);
    }

    /** @return array{array<string, mixed>, int} */
    private function answerToANewCapture(string $id): array
    {
        if (str_contains($this->outcome, 'ORDER_') || in_array($this->outcome, ['INSTRUMENT_DECLINED', 'TRANSACTION_REFUSED'], true)) {
            return [$this->aReasonNotTo($this->outcome), 422];
        }

        return [$this->orders[$id] = $this->captured($this->orders[$id], $this->outcome), 201];
    }

    /** The shop's request to capture is answered by nobody, whether PayPal carried it out or not. */
    private function theAnswerToTheCaptureGetsLost(bool $isTaken, string $of = self::TRANSACTION, bool $andTheRecordOfTheOrder = false): void
    {
        $capture = "POST /v2/checkout/orders/{$of}/capture";
        $answer = $this->provider[$capture];
        $this->provider[$capture] = function (Request $request) use ($answer, $isTaken, $of, $andTheRecordOfTheOrder): Closure {
            !$isTaken || $answer($request);
            if ($andTheRecordOfTheOrder) {
                $this->provider["GET /v2/checkout/orders/{$of}"] = Http::failedConnection();
            }

            return Http::failedConnection('cURL error 28: Operation timed out after 30001 milliseconds');
        };
    }

    private function payPalAnswers(): void
    {
        $this->theCustomerAgreedTo($this->orders[self::TRANSACTION]);
    }

    /** @param list<array<string, string>> $links */
    private function payPalOpensAnOrder(array $links): void
    {
        $this->provider = [
            'POST /v1/oauth2/token' => Http::response($this->aToken()),
            'POST /v2/checkout/orders' => Http::response(['id' => self::TRANSACTION, 'status' => 'CREATED', 'links' => $links], 201),
        ];
    }

    private function aToken(): array
    {
        return [
            'scope' => 'https://uri.paypal.com/services/payments/payment',
            'access_token' => 'A21AAFEpH4PsADK7qSS7pSRsgz',
            'token_type' => 'Bearer',
            'app_id' => 'APP-80W284485P519543T',
            'expires_in' => 31668,
            'nonce' => '2026-12-22T10:00:00Z',
        ];
    }

    /** @return list<array<string, string>> */
    private function linksOf(string $order): array
    {
        $address = "https://api-m.sandbox.paypal.com/v2/checkout/orders/{$order}";

        return [
            ['href' => $address, 'rel' => 'self', 'method' => 'GET'],
            ['href' => "https://www.sandbox.paypal.com/checkoutnow?token={$order}", 'rel' => 'approve', 'method' => 'GET'],
            ['href' => $address, 'rel' => 'update', 'method' => 'PATCH'],
            ['href' => "{$address}/capture", 'rel' => 'capture', 'method' => 'POST'],
        ];
    }

    private function aReasonNotTo(string $issue): array
    {
        return [
            'name' => 'UNPROCESSABLE_ENTITY',
            'details' => [['issue' => $issue, 'description' => 'The reason in a sentence.']],
            'message' => 'The requested action could not be performed, semantically incorrect, or failed business validation.',
            'debug_id' => '90957fca61718',
        ];
    }

    /** @return list<string> */
    private function requestIdsOfTheCaptures(): array
    {
        return Http::recorded(static fn (Request $request): bool => str_ends_with($request->url(), '/capture'))
            ->map(static fn (array $pair): string => $pair[0]->header('PayPal-Request-Id')[0])->values()->all();
    }
}
