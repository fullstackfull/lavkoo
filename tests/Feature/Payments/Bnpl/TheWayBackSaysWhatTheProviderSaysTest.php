<?php

namespace Tests\Feature\Payments\Bnpl;

use App\Enums\Bnpl\AttemptStatus;
use App\Models\BnplPaymentAttempt;
use App\Models\PaymentRequest;
use App\Services\Analytics\Analytics;
use App\Services\Payments\BasketAPaymentStartedWith;
use App\Services\Payments\Bnpl\BnplProviderOutcome;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsAPayLaterCheckout;

/**
 * The page a customer comes back to asks the provider what happened, and says paid, refused or still being decided (D2-09).
 *
 * It is one address for every outcome, opened by a browser or by the app's web view, and it can be opened by anybody with anything written in it.
 * So "paid" is said about an order that exists, "refused" on the provider's own word, and everything else is a page that asks again.
 */
class TheWayBackSaysWhatTheProviderSaysTest extends ApiAddressTestCase
{
    use BuildsAPayLaterCheckout;

    /** Set on the first payment that failed, so what the failure hook tells the shop's own figures can be counted. */
    private MockInterface $analytics;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildAPayLaterCheckout();
    }

    /** A payment whose customer is on the provider's page. */
    private function anAttemptAtTheProvider(): BnplPaymentAttempt
    {
        $this->openThePayPageOf($this->aStartedPayment())->assertRedirect(self::THE_PROVIDERS_PAGE);

        return $this->theLastAttempt();
    }

    /** As one that was started before the basket was kept with it: there is nothing left to build its order from. */
    private function thePaymentKeptNoBasket(string $paymentId): void
    {
        $payment = PaymentRequest::query()->findOrFail($paymentId);
        $payment->update(['additional_data' => json_encode(array_diff_key(json_decode($payment->additional_data, true), [BasketAPaymentStartedWith::KEPT_WITH_A_PAYMENT_AS => 1]))]);
    }

    /** @return list<int> the orders the address an answer sends the customer to names */
    private function ordersNamedBy(TestResponse $answer): array
    {
        parse_str((string) parse_url((string) $answer->headers->get('location'), PHP_URL_QUERY), $query);

        return json_decode((string) base64_decode($query['order_ids']), true);
    }

    private function assertStillBeingDecided(TestResponse $answer, BnplPaymentAttempt $attempt): void
    {
        $answer->assertOk()->assertViewIs('payment.myfatoorah-pending')
            ->assertViewHasAll(['reference' => $attempt->external_identifier, 'amount' => '30.000', 'currency' => 'KWD'])
            ->assertSee(route('bnpl.return', ['reference' => $attempt->external_identifier]), false);
        $this->assertStringContainsString('no-store', (string) $answer->headers->get('Cache-Control'), 'a kept page would say so for ever');
        $this->assertSame(0, $this->ordersPlaced());
        $this->assertSame(0, (int) PaymentRequest::query()->findOrFail($attempt->payment_request_id)->is_paid);
    }

    private function countWhatIsReportedAsFailed(): void
    {
        $this->analytics = $this->spy(Analytics::class);
    }

    // ---------------------------------------------------------------- paid

    /** @return array<string, array{string}> */
    public static function whereACustomerPays(): array
    {
        return ['in the app' => ['app'], 'on the website' => ['web']];
    }

    #[DataProvider('whereACustomerPays')]
    public function test_a_customer_whose_promise_is_confirmed_is_shown_their_order(string $where): void
    {
        $customer = $this->aCustomerWithAKuwaitiBasket();
        $payment = $this->thePaymentOf($where === 'app' ? $this->startInTheApp($customer) : $this->startOnTheWebsite($customer));
        $this->openThePayPageOf($payment)->assertRedirect(self::THE_PROVIDERS_PAGE);
        $this->assertSame($where, $this->theLastAttempt()->platform);
        $this->theProviderSays(AttemptStatus::Authorised);

        $answer = $this->comeBackFrom($this->theLastAttempt());

        $this->assertStringContainsString('/payment-success?', (string) $answer->assertRedirect()->headers->get('location'));
        $order = DB::table('orders')->sole();
        $this->assertSame([$order->id], $this->ordersNamedBy($answer));
        $this->assertSame(['paid', 'confirmed', 'tabby', 'prov-1', 'KW', 'KWD'], [
            $order->payment_status, $order->order_status, $order->payment_method, $order->transaction_ref, $order->storefront_country, $order->currency_code,
        ]);
        $this->assertEquals($customer->id, $order->customer_id);
        $this->assertSame(0, DB::table('carts')->count(), 'and the basket is sold');
    }

    public function test_opened_again_it_says_the_same_without_asking_or_building_anything(): void
    {
        $attempt = $this->anAttemptAtTheProvider();
        $this->theProviderSays(AttemptStatus::Authorised);
        $first = $this->ordersNamedBy($this->comeBackFrom($attempt));
        $asked = count($this->provider->calls);
        $this->provider->willNotAnswer('read');

        foreach (range(1, 3) as $ignored) {
            $this->assertSame($first, $this->ordersNamedBy($this->comeBackFrom($attempt)));
        }

        $this->assertCount($asked, $this->provider->calls);
        $this->assertSame(1, $this->ordersPlaced());
    }

    // ---------------------------------------------------------------- refused

    /** @return array<string, array{AttemptStatus}> */
    public static function answersThatEndIt(): array
    {
        return ['refused' => [AttemptStatus::Failed], 'lapsed' => [AttemptStatus::Expired], 'given up by the customer' => [AttemptStatus::Cancelled]];
    }

    #[DataProvider('answersThatEndIt')]
    public function test_a_refusal_of_the_provider_is_a_payment_that_failed_and_is_reported_once(AttemptStatus $answer): void
    {
        $attempt = $this->anAttemptAtTheProvider();
        $this->theProviderSays($answer);
        $this->countWhatIsReportedAsFailed();
        $this->insertOrder(id: 9001, overrides: ['payment_method' => 'cash_on_delivery', 'transaction_ref' => null]);

        foreach (range(1, 3) as $ignored) {
            $page = $this->comeBackFrom($attempt);
            $this->assertStringContainsString('/payment-fail?', (string) $page->assertRedirect()->headers->get('location'));
            $this->assertSame([], $this->ordersNamedBy($page), 'a payment without a reference has no orders, and an order without one is not its order');
        }

        $this->analytics->shouldHaveReceived('paymentAttempted')->once()
            ->withArgs(static fn (string $gateway, string $outcome, float $amount): bool => [$gateway, $outcome, $amount] === ['tabby', 'failed', 30.0]);
        $this->assertSame($answer->value, $attempt->refresh()->status);
        $this->assertSame([9001], DB::table('orders')->pluck('id')->all(), 'and none was placed');
        $this->assertSame(1, DB::table('carts')->count(), 'the basket is still there to be paid for another way');
    }

    public function test_one_refused_attempt_is_no_failed_payment_while_another_can_still_succeed(): void
    {
        $first = $this->anAttemptAtTheProvider();
        $second = $this->anAttempt(AttemptStatus::Redirected, [
            'payment_request_id' => $first->payment_request_id, 'attempt_number' => 2, 'provider_reference' => 'prov-2',
            'requested_amount' => $first->requested_amount, 'requested_currency' => $first->requested_currency,
            'storefront_country' => $first->storefront_country,
        ]);
        $this->countWhatIsReportedAsFailed();

        $this->provider->willAnswerTo('read', $this->theProviderAuthorised($first, AttemptStatus::Failed));
        $this->comeBackFrom($first);
        $this->analytics->shouldNotHaveReceived('paymentAttempted');

        $this->provider->willAnswerTo('read', $this->theProviderAuthorised($second));
        $this->assertStringContainsString('/payment-success?', (string) $this->comeBackFrom($second)->headers->get('location'));
        $this->assertStringContainsString(
            '/payment-success?',
            (string) $this->comeBackFrom($first)->headers->get('location'),
            'and the first address now shows the order',
        );
    }

    // ---------------------------------------------------------------- still being decided

    /** @return array<string, array{string}> */
    public static function answersThatDecideNothing(): array
    {
        return ['the provider is thinking' => ['pending'], 'the customer is still on its page' => ['redirected'], 'no answer' => ['silence']];
    }

    #[DataProvider('answersThatDecideNothing')]
    public function test_what_is_not_decided_is_called_neither_paid_nor_refused(string $answer): void
    {
        $attempt = $this->anAttemptAtTheProvider();
        $this->countWhatIsReportedAsFailed();
        $answer === 'silence' ? $this->provider->willNotAnswer('read') : $this->theProviderSays(AttemptStatus::from($answer));

        $this->assertStillBeingDecided($this->comeBackFrom($attempt), $attempt);

        $this->analytics->shouldNotHaveReceived('paymentAttempted');
        $this->theProviderSays(AttemptStatus::Authorised);
        $this->assertStringContainsString(
            '/payment-success?',
            (string) $this->comeBackFrom($attempt)->headers->get('location'),
            'the page that asks again gets the answer',
        );
    }

    /** @return array<string, array{?string, ?string}> */
    public static function promisesThatAreNotThisPayments(): array
    {
        return [
            'less than was asked for' => ['29.999', null],
            'more than was asked for' => ['30.001', null],
            'the same figure of another currency' => [null, 'SAR'],
        ];
    }

    #[DataProvider('promisesThatAreNotThisPayments')]
    public function test_a_promise_that_does_not_match_the_stored_payment_builds_no_order_and_is_not_called_refused(?string $amount, ?string $currency): void
    {
        $attempt = $this->anAttemptAtTheProvider();
        $this->theProviderSays(AttemptStatus::Authorised, amount: $amount, currency: $currency);

        $this->assertStillBeingDecided($this->comeBackFrom($attempt), $attempt);

        $this->assertSame('mismatch', $attempt->refresh()->status);
    }

    public function test_a_confirmed_promise_whose_order_could_not_be_built_is_not_called_paid_and_not_called_refused(): void
    {
        $attempt = $this->anAttemptAtTheProvider();
        $this->theProviderSays(AttemptStatus::Authorised);
        DB::table('carts')->delete();
        $this->thePaymentKeptNoBasket($attempt->payment_request_id);
        $this->countWhatIsReportedAsFailed();

        $this->comeBackFrom($attempt)->assertOk()->assertViewIs('payment.myfatoorah-pending');

        $this->assertSame(['authorised', 'the_success_hook_returned_and_there_is_no_order'], array_values($attempt->refresh()->only(['status', 'hook_error'])));
        $this->analytics->shouldNotHaveReceived('paymentAttempted');
        $this->assertSame(0, $this->ordersPlaced());
    }

    // ---------------------------------------------------------------- the address is not believed

    public function test_nothing_the_address_says_about_the_payment_is_believed(): void
    {
        $attempt = $this->anAttemptAtTheProvider();
        $this->theProviderSays(AttemptStatus::Pending);

        $answer = $this->get('/payment/bnpl/return?reference=' . $attempt->external_identifier
            . '&status=authorised&payment_status=approved&success=true&flag=success&amount=30.000&currency=KWD&transaction_id=prov-1');

        $this->assertStillBeingDecided($answer, $attempt);
        $this->assertSame(['read', 'prov-1'], [end($this->provider->calls)['operation'], end($this->provider->calls)['key']], 'the provider was asked');
    }

    public function test_an_address_that_names_no_attempt_is_no_page(): void
    {
        $attempt = $this->anAttemptAtTheProvider();
        $asked = count($this->provider->calls);

        $theirs = $attempt->provider_reference;
        foreach (['', '?reference=', '?reference=unknown', '?reference[]=' . $attempt->external_identifier, '?reference=' . $theirs] as $query) {
            $this->get('/payment/bnpl/return' . $query)->assertNotFound();
        }

        $this->assertCount($asked, $this->provider->calls);
    }

    /**
     * The customer app closes its payment window on an address of this shop that contains `fail` or `cancel`, or `success` with `token`
     * (lavkooapp, digital_payment_order_place_screen.dart), and reads the outcome out of it. So neither page of ours may contain one of these
     * before the provider has been asked, and the page that says how it ended has to.
     */
    public function test_only_the_address_that_follows_the_providers_answer_names_an_outcome(): void
    {
        $payment = $this->aStartedPayment();
        $attempt = $this->theLastAttemptOf($payment);

        foreach ([url('payment/bnpl/pay?payment_id=' . $payment->id), $this->provider->intent->returnUrl] as $address) {
            $this->assertDoesNotMatchRegularExpression('/success|token|fail|cancel/i', $address);
        }

        $this->theProviderSays(AttemptStatus::Authorised);
        $this->assertMatchesRegularExpression('/success.*token/', (string) $this->comeBackFrom($attempt)->headers->get('location'));
    }

    private function theLastAttemptOf(PaymentRequest $payment): BnplPaymentAttempt
    {
        $this->openThePayPageOf($payment);

        return $this->theLastAttempt();
    }
}
