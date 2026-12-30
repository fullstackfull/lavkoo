<?php

namespace Tests\Feature\Payments;

use App\Events\AddFundToWalletEvent;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Models\PaymentRequest;
use App\Services\Payments\ConcludesAGatewayReturn;
use App\Services\Payments\CurrencyMinorUnit;
use App\Services\Payments\GatewayConfirmations;
use App\Services\Payments\GatewaysThatCanBeAsked;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Tests\Support\BuildsWalletTopUpWorld;
use Tests\TestCase;

/** The failure hook of the payments below. It writes down whom it ran for, because what matters is whether it ran at all. */
function theFailureHookOfAStripePayment(PaymentRequest $payment): void
{
    config()->push('tests.failed_payments', $payment->id);
}

/**
 * Stripe is asked for the session a customer comes back with, and the session settles the payment only when it is that payment's: made for it, at its
 * amount counted in its currency's own coin, and in its currency (axis-d:811). A currency that either side does not name is no match.
 *
 * Stripe's library does not ask through Laravel's client, so its calls end in this test.
 */
class StripeSettlesItsOwnPaymentTest extends TestCase
{
    use BuildsWalletTopUpWorld;

    private const OPENING_BALANCE = 10.0;

    private const TRANSACTION = 'pi_of_the_test';

    private int $customer;

    /** @var array<string, mixed>|null what Stripe says of the session, or null when it does not answer about one */
    private ?array $session = null;

    /** @var list<array<string, mixed>> what Stripe was told, call by call */
    private array $told = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildWalletTopUpWorld();
        $this->installTheTopUpRegister();
        $this->installTheConfirmationRegister();
        $this->customer = $this->aCustomer(balance: self::OPENING_BALANCE);
        DB::table('addon_settings')->insert([
            'id' => (string) Str::uuid(), 'key_name' => 'stripe', 'settings_type' => 'payment_config', 'mode' => 'test', 'is_active' => 1,
            'test_values' => json_encode(['api_key' => 'the-key-of-this-test', 'published_key' => 'the-public-key-of-this-test']),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->withoutMiddleware([
            Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);
        Event::fake([AddFundToWalletEvent::class]);
        Http::preventStrayRequests();
        ApiRequestor::setHttpClient($this->stripeAnswersHere());
    }

    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(null);

        parent::tearDown();
    }

    public function test_a_paid_session_settles_its_payment_once_however_often_the_page_is_opened(): void
    {
        $payment = $this->aWaitingPayment();
        $this->stripeSays(for: $payment);

        $this->theCustomerComesBack($payment)->assertRedirectContains('payment-success');
        $this->theCustomerComesBack($payment)->assertRedirectContains('payment-success');

        $this->assertSettledOnce($payment);
    }

    /** @return array<string, array{array<string, mixed>}> what the session says where it differs from the payment of 100.00 riyals */
    public static function somethingOtherThanThePayment(): array
    {
        return [
            'no currency at all' => [['currency' => null]],
            'an empty currency' => [['currency' => '']],
            'another currency' => [['currency' => 'usd']],
            'a coin less' => [['amount_total' => 9999]],
            'a coin more' => [['amount_total' => 10001]],
            'no amount at all' => [['amount_total' => null]],
            'another payment' => [['metadata' => ['payment_id' => '0b0f5a52-3c1c-4a0e-9d53-6f1f0b7f9a11']]],
            'a name that is no payment' => [['metadata' => ['payment_id' => 'another-payment']]],
            'no transaction' => [['payment_intent' => null]],
        ];
    }

    #[DataProvider('somethingOtherThanThePayment')]
    public function test_a_session_that_says_something_else_leaves_the_payment_open(array $said): void
    {
        $payment = $this->aWaitingPayment();
        $this->stripeSays(for: $payment, said: $said);

        $this->theCustomerComesBack($payment)->assertRedirectContains('payment-fail');

        $this->assertNothingHappenedTo($payment);
    }

    /** @return array<string, array{?string}> */
    public static function noCurrency(): array
    {
        return ['null' => [null], 'empty' => [''], 'spaces' => ['   ']];
    }

    #[DataProvider('noCurrency')]
    public function test_a_payment_that_names_no_currency_is_settled_by_no_session(?string $stored): void
    {
        $payment = $this->aWaitingPayment();
        DB::table('payment_requests')->where('id', $payment->id)->update(['currency_code' => $stored]);

        foreach (['sar', '', null] as $currency) {
            $this->stripeSays(for: $payment, said: ['currency' => $currency]);
            $this->theCustomerComesBack($payment)->assertRedirectContains('payment-fail');
        }

        $this->assertNothingHappenedTo($payment);
    }

    /** What every gateway's return is judged by says the same: a currency nobody names is nobody's, and spaces around one are not part of it. */
    public function test_two_currencies_nobody_names_are_not_one_currency(): void
    {
        $payment = $this->aWaitingPayment();
        $isTheAmountOf = function (?string $stored, string $taken) use ($payment): bool {
            DB::table('payment_requests')->where('id', $payment->id)->update(['currency_code' => $stored]);

            return app(GatewayConfirmations::class)->thePaymentItSettles(
                gateway: 'stripe', paymentId: $payment->id, reference: self::TRANSACTION, minorUnits: 10000, currency: $taken,
            ) !== null;
        };

        $this->assertFalse($isTheAmountOf(null, ''));
        $this->assertFalse($isTheAmountOf('', ''));
        $this->assertFalse($isTheAmountOf(' ', '  '));
        $this->assertFalse($isTheAmountOf('SAR', ''));
        $this->assertTrue($isTheAmountOf('SAR', 'sar'));
        $this->assertTrue($isTheAmountOf(' SAR', 'SAR '));
    }

    /** @return array<string, array{float, string, bool, int}> the amount, its currency, whether coins are counted in the currency's own places, and the count */
    public static function coins(): array
    {
        return [
            'riyals, as it ships' => [100.0, 'SAR', false, 10000],
            'riyals and halalas' => [19.99, 'SAR', false, 1999],
            'riyals, counted in their own coin' => [19.99, 'SAR', true, 1999],
            'yen, as it ships' => [1250.0, 'JPY', false, 125000],
            'yen, which have no smaller coin' => [1250.0, 'JPY', true, 1250],
            'dinars, as it ships' => [10.23, 'KWD', false, 1023],
            'dinars, which have a thousand fils' => [10.23, 'KWD', true, 10230],
        ];
    }

    /** One count for the question and for the answer. Counted one way and compared another, a payment would be refused though it was made, or taken short. */
    #[DataProvider('coins')]
    public function test_stripe_is_asked_for_the_count_of_coins_its_answer_is_compared_with(float $amount, string $currency, bool $exact, int $coins): void
    {
        config([CurrencyMinorUnit::SWITCH => $exact, 'gcc.storefronts.currency.decimals' => ['KWD' => 3, 'JPY' => 0]]);
        $payment = $this->aWaitingPayment(amount: $amount, currency: $currency);

        $this->get('/payment/stripe/token?payment_id=' . $payment->id)->assertOk()->assertJsonPath('id', 'cs_of_the_test');

        $line = $this->told[0]['line_items'][0]['price_data'];
        $this->assertSame([$currency, $coins], [$line['currency'], $line['unit_amount']]);
        $this->assertSame($payment->id, $this->told[0]['metadata']['payment_id']);

        $this->stripeSays(for: $payment, said: ['amount_total' => $coins * 10, 'currency' => strtolower($currency)]);
        $this->theCustomerComesBack($payment)->assertRedirectContains('payment-fail');
        $this->assertNothingHappenedTo($payment);

        $this->stripeSays(for: $payment, said: ['amount_total' => $coins, 'currency' => strtolower($currency)]);
        $this->theCustomerComesBack($payment)->assertRedirectContains('payment-success');
        $this->assertSame(1, (int) DB::table('payment_requests')->where('id', $payment->id)->value('is_paid'));
    }

    public function test_a_session_that_was_not_paid_fails_the_payment_and_settles_nothing(): void
    {
        $payment = $this->aWaitingPayment();
        $this->stripeSays(for: $payment, said: ['payment_status' => 'unpaid', 'status' => 'open']);

        $this->theCustomerComesBack($payment)->assertRedirectContains('payment-fail');

        $this->assertStillWaiting($payment);
        $this->assertSame([$payment->id], config('tests.failed_payments'));
    }

    public function test_a_stripe_that_gives_no_answer_settles_nothing_and_fails_nothing(): void
    {
        Log::spy();
        $payment = $this->aWaitingPayment();

        $this->theCustomerComesBack($payment)->assertRedirectContains('payment-fail');
        $this->get('/payment/stripe/success?payment_id=' . $payment->id)->assertRedirectContains('payment-fail');

        $this->assertNothingHappenedTo($payment);
        Log::shouldHaveReceived('warning')->with('gateway.outcome_not_known', Mockery::subset(['gateway' => 'stripe', 'payment' => $payment->id]))->twice();
    }

    public function test_one_transaction_settles_no_second_payment_of_the_same_amount(): void
    {
        $first = $this->aWaitingPayment();
        $second = $this->aWaitingPayment();
        $this->stripeSays(for: $first, said: ['metadata' => []]);

        $this->theCustomerComesBack($first)->assertRedirectContains('payment-success');
        $this->theCustomerComesBack($second)->assertRedirectContains('payment-fail');

        $this->assertNothingHappenedTo($second);
        $this->assertSettledOnce($first);
    }

    public function test_a_return_for_a_payment_this_shop_has_not_got_is_shown_the_failed_page(): void
    {
        $payment = $this->aWaitingPayment();
        $this->stripeSays(for: $payment);

        $this->get('/payment/stripe/success?payment_session_id=cs_of_the_test&payment_id=' . Str::uuid())->assertRedirectContains('payment-fail');

        $this->assertNothingHappenedTo($payment);
    }

    public function test_a_session_whose_customer_never_came_back_is_asked_about_and_settles_its_payment_once(): void
    {
        $payment = $this->aWaitingPayment();
        $this->get('/payment/stripe/token?payment_id=' . $payment->id)->assertOk();
        $this->stripeSays(for: $payment, said: ['payment_status' => 'unpaid', 'status' => 'open']);
        $this->assertFalse($this->isSettledByAsking($payment));
        $this->assertNothingHappenedTo($payment);

        $this->stripeSays(for: $payment);
        $this->assertTrue($this->isSettledByAsking($payment));
        $this->theCustomerComesBack($payment);

        $this->assertSettledOnce($payment);
    }

    private function isSettledByAsking(PaymentRequest $payment): bool
    {
        $said = GatewaysThatCanBeAsked::named('stripe')->whatBecameOf($payment->refresh());

        return app(ConcludesAGatewayReturn::class)->settleWhereItWasPaid(gateway: 'stripe', payment: $payment, state: $said);
    }

    private function aWaitingPayment(float $amount = 100, string $currency = 'SAR'): PaymentRequest
    {
        $payment = $this->aPaidTopUp(customer: $this->customer, amount: $amount, currency: $currency);
        DB::table('payment_requests')->where('id', $payment->id)->update([
            'is_paid' => 0,
            'payment_method' => 'stripe',
            'failure_hook' => __NAMESPACE__ . '\theFailureHookOfAStripePayment',
        ]);

        return $payment->refresh();
    }

    /** @param array<string, mixed> $said */
    private function stripeSays(PaymentRequest $for, array $said = []): void
    {
        $this->session = $said + [
            'id' => 'cs_of_the_test', 'object' => 'checkout.session', 'payment_status' => 'paid', 'status' => 'complete',
            'payment_intent' => self::TRANSACTION, 'amount_total' => 10000, 'currency' => 'sar', 'metadata' => ['payment_id' => $for->id],
        ];
    }

    private function theCustomerComesBack(PaymentRequest $payment): TestResponse
    {
        return $this->get('/payment/stripe/success?payment_session_id=cs_of_the_test&payment_id=' . $payment->id);
    }

    private function assertSettledOnce(PaymentRequest $payment): void
    {
        $settled = DB::table('payment_requests')->where('id', $payment->id)->first();

        $this->assertSame([1, self::TRANSACTION], [(int) $settled->is_paid, $settled->transaction_id]);
        $this->assertSame(self::OPENING_BALANCE + 100, $this->walletBalanceOf($this->customer));
        $this->assertSame(1, DB::table('wallet_transactions')->count(), 'one payment is one credit');
    }

    private function assertNothingHappenedTo(PaymentRequest $payment): void
    {
        $this->assertStillWaiting($payment);
        $this->assertNotContains($payment->id, config('tests.failed_payments', []), 'Stripe has not said that it failed');
    }

    private function assertStillWaiting(PaymentRequest $payment): void
    {
        $this->assertSame(0, (int) DB::table('payment_requests')->where('id', $payment->id)->value('is_paid'));
    }

    private function stripeAnswersHere(): ClientInterface
    {
        return new class (fn (string $method, array $params): ?array => $this->answerTo($method, $params)) implements ClientInterface {
            public function __construct(private readonly Closure $answer)
            {
            }

            public function request($method, $absUrl, $headers, $params, $hasFile): array
            {
                $answer = ($this->answer)($method, $params);

                return $answer === null
                    ? ['{"error": {"message": "try again later"}}', 503, []]
                    : [json_encode($answer), 200, []];
            }
        };
    }

    /** @return array<string, mixed>|null */
    private function answerTo(string $method, array $params): ?array
    {
        if ($method === 'post') {
            $this->told[] = $params;

            return ['id' => 'cs_of_the_test', 'object' => 'checkout.session'];
        }

        return $this->session;
    }
}
