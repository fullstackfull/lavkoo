<?php

namespace Tests\Support;

use App\Events\AddFundToWalletEvent;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Models\PaymentRequest;
use Closure;
use Illuminate\Http\Client\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The success hook of the payments below: the wallet top-up of the shop, and a note of whom it ran for. The top-up credits a payment once however
 * often it runs, so the credit alone would not show a second run.
 */
function theSuccessHookOfAnAskedGateway(PaymentRequest $payment): void
{
    config()->push('tests.settled_payments', $payment->id);
    add_fund_to_wallet_success($payment);
}

/** The failure hook of the payments below. It writes down whom it ran for, because what matters is whether it ran at all. */
function theFailureHookOfAnAskedGateway(PaymentRequest $payment): void
{
    config()->push('tests.failed_payments', $payment->id);
}

/**
 * What holds for every gateway whose provider the server asks, driven over the gateway's own addresses (D2-11).
 *
 * A customer's return settles nothing by itself. The provider is asked, and what it answers settles the payment it is about, at that payment's
 * amount and in its currency, once. An answer that is neither a yes nor a no settles nothing and fails nothing.
 *
 * Each gateway extends this with its provider -- where it is asked, and what it answers, printed the way its documentation prints it -- and with
 * what holds for that gateway alone. A wallet top-up is the payment, because what follows it is one number to read. The provider is a closure here:
 * nothing leaves the test.
 */
abstract class AskedGatewayTestCase extends TestCase
{
    use BuildsWalletTopUpWorld;

    protected const OPENING_BALANCE = 10.0;

    /** The key the shop stores the gateway's settings and its payments under. */
    protected const GATEWAY = '';

    /** The reference a payment is settled under: the provider's own name for the transaction, and for another one of its transactions. */
    protected const TRANSACTION = '';

    protected const ANOTHER_TRANSACTION = '';

    protected int $customer;

    /** @var array<string, mixed> what the provider answers, by the method and the path it is asked at; under '*' its answer to everything else */
    protected array $provider = [];

    /** What happens while the provider is still thinking about the first question it is asked. */
    protected ?Closure $meanwhile = null;

    /** @var list<MessageLogged> what this shop wrote down for a person to read */
    private array $written = [];

    /** The status every answer comes with, where it is not the one the answer is printed with. */
    private ?int $statusOfEveryAnswer = null;

    /** @var list<array<string, mixed>> how long the provider had for each question, and whether the question may follow where its answer points */
    private array $terms = [];

    /** @return array<string, string> the settings of the gateway, as an operator types them */
    abstract protected function settings(): array;

    /** The provider took this amount for this payment, in this transaction of its own. */
    abstract protected function theProviderTook(PaymentRequest $for, mixed $amount = '100.00', string $currency = 'SAR', ?string $in = null): void;

    /** The provider says that it did not take the money of this payment. */
    abstract protected function theProviderRefused(PaymentRequest $payment): void;

    /** What this shop calls the transaction by when it asks about it, as a person finds it at the provider. */
    protected function whatWasAskedAbout(PaymentRequest $payment): string
    {
        return static::TRANSACTION;
    }

    /** The provider sends the customer back to the address of this payment, naming its transaction. */
    abstract protected function theCustomerComesBack(PaymentRequest $to, ?string $from = null): TestResponse;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildWalletTopUpWorld();
        $this->installTheTopUpRegister();
        $this->installTheConfirmationRegister();
        $this->customer = $this->aCustomer(balance: self::OPENING_BALANCE);
        $this->switchOn(settings: $this->settings());
        $this->withoutMiddleware([
            Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);
        Event::fake([AddFundToWalletEvent::class]);
        Log::listen(function (MessageLogged $line): void {
            $this->written[] = $line;
        });
        Http::preventStrayRequests();
        Http::fake(function (Request $request, array $options): mixed {
            $this->terms[] = Arr::only($options, ['connect_timeout', 'timeout', 'allow_redirects']);

            return $this->answerOfTheProvider($request);
        });
    }

    public function test_a_payment_the_provider_took_is_settled_once_under_the_providers_own_reference(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->theProviderTook(for: $payment);

        $this->theCustomerComesBack(to: $payment)->assertRedirectContains('payment-success');

        $this->assertSettledOnce($payment);
    }

    public function test_a_page_that_is_opened_again_still_says_the_payment_succeeded_and_credits_nothing(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->theProviderTook(for: $payment);

        $this->theCustomerComesBack(to: $payment)->assertRedirectContains('payment-success');
        $this->theCustomerComesBack(to: $payment)->assertRedirectContains('payment-success');

        $this->assertSettledOnce($payment);
    }

    /** What is known of the payment does not change with what the provider can be asked today. */
    public function test_a_settled_payment_is_still_settled_while_the_provider_cannot_be_reached(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->theProviderTook(for: $payment);
        $this->theCustomerComesBack(to: $payment);

        $this->provider = ['*' => Http::failedConnection()];

        $this->theCustomerComesBack(to: $payment)->assertRedirectContains('payment-success');
        $this->assertSettledOnce($payment);
        $this->assertSame([], $this->linesThatSay('gateway.outcome_not_known'), 'there is nothing to look into for a payment that is settled');
    }

    /** A second tab, or the provider's own notification: it settles the payment while this return is still asking about it. */
    public function test_two_returns_at_once_settle_the_payment_once_and_both_say_so(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->theProviderTook(for: $payment);
        $this->meanwhile = fn () => $this->theCustomerComesBack(to: $payment)->assertRedirectContains('payment-success');

        $this->theCustomerComesBack(to: $payment)->assertRedirectContains('payment-success');

        $this->assertNull($this->meanwhile, 'the other return has to have come while this one was asking');
        $this->assertSettledOnce($payment);
    }

    /** @return array<string, array{mixed, string}> what the provider says it took for a payment of 100.00 riyals */
    public static function somethingOtherThanThePayment(): array
    {
        return [
            'a coin less' => ['99.99', 'SAR'],
            'a coin more' => ['100.01', 'SAR'],
            'nothing' => ['0.00', 'SAR'],
            'no amount at all' => [null, 'SAR'],
            'a word for an amount' => ['a lot', 'SAR'],
            'another currency' => ['100.00', 'AED'],
            'no currency' => ['100.00', ''],
        ];
    }

    #[DataProvider('somethingOtherThanThePayment')]
    public function test_another_amount_or_another_currency_settles_nothing_and_fails_nothing(mixed $amount, string $currency): void
    {
        $payment = $this->aWaitingTopUp();
        $this->theProviderTook(for: $payment, amount: $amount, currency: $currency);

        $this->theCustomerComesBack(to: $payment)->assertRedirectContains('payment-fail');

        $this->assertNothingHappenedTo($payment);
        $this->assertAPersonIsToldToCompare($payment);
    }

    public function test_money_that_was_taken_for_another_payment_settles_neither_and_fails_neither(): void
    {
        $payment = $this->aWaitingTopUp();
        $another = $this->aWaitingTopUp();
        $this->theProviderTook(for: $another);

        $this->theCustomerComesBack(to: $payment)->assertRedirectContains('payment-fail');

        $this->assertNothingHappenedTo($payment);
        $this->assertNothingHappenedTo($another);
    }

    /** Whatever payment the provider names on the second occasion, the transaction has settled one already. */
    public function test_one_transaction_settles_no_second_payment_of_the_same_amount(): void
    {
        $first = $this->aWaitingTopUp();
        $second = $this->aWaitingTopUp();
        $this->theProviderTook(for: $first);
        $this->theCustomerComesBack(to: $first)->assertRedirectContains('payment-success');

        $this->theCustomerComesBack(to: $second)->assertRedirectContains('payment-fail');
        $this->theProviderTook(for: $second);
        $this->theCustomerComesBack(to: $second)->assertRedirectContains('payment-fail');

        $this->assertNothingHappenedTo($second);
        $this->assertSettledOnce($first);
    }

    public function test_the_providers_refusal_fails_the_payment_and_settles_nothing(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->theProviderRefused($payment);

        $this->theCustomerComesBack(to: $payment)->assertRedirectContains('payment-fail');

        $this->assertFailedOnce($payment);
    }

    public function test_the_refusal_of_another_payment_fails_nothing(): void
    {
        $payment = $this->aWaitingTopUp();
        $another = $this->aWaitingTopUp();
        $this->theProviderRefused($another);

        $this->theCustomerComesBack(to: $payment)->assertRedirectContains('payment-fail');

        $this->assertNothingHappenedTo($payment);
        $this->assertNothingHappenedTo($another);
    }

    /** @return array<string, array{Closure(): mixed}> what a server gets on a bad day of the provider's */
    public static function noAnswerAtAll(): array
    {
        return [
            'a timeout' => [static fn () => Http::failedConnection('cURL error 28: Operation timed out after 30001 milliseconds')],
            'an error page' => [static fn () => Http::response('<html><body><h1>502 Bad Gateway</h1></body></html>', 502)],
            'a refusal to answer' => [static fn () => Http::response(['message' => 'Too many requests'], 429)],
            'an empty body' => [static fn () => Http::response('')],
            'a page where an answer belongs' => [static fn () => Http::response('<html><body>Back in a minute</body></html>')],
            'an answer that says nothing' => [static fn () => Http::response([])],
            'a word' => [static fn () => Http::response('"success"')],
            'another address' => [static fn () => Http::response('', 302, ['Location' => 'https://provider.example.test/elsewhere'])],
        ];
    }

    #[DataProvider('noAnswerAtAll')]
    public function test_a_provider_that_gives_no_answer_settles_nothing_and_fails_nothing(Closure $answer): void
    {
        $payment = $this->aWaitingTopUp();
        $this->provider = ['*' => $answer()];

        $this->theCustomerComesBack(to: $payment)->assertRedirectContains('payment-fail');

        $this->assertNothingHappenedTo($payment);
        $this->assertLeftOpen($payment);
    }

    /** A slow provider does not hold the customer's page for as long as it likes, and the shop's key is for nobody it points to. */
    public function test_every_question_has_a_limit_of_time_and_goes_to_the_provider_alone(): void
    {
        config(['gcc.storefronts.payment_accounts.inquiry.connect_timeout' => 3, 'gcc.storefronts.payment_accounts.inquiry.timeout' => 7]);
        $payment = $this->aWaitingTopUp();
        $this->theProviderTook(for: $payment);

        $this->theCustomerComesBack(to: $payment);

        $this->assertNotSame([], $this->terms);
        foreach ($this->terms as $terms) {
            $this->assertEquals(['connect_timeout' => 3, 'timeout' => 7, 'allow_redirects' => false], $terms);
        }
    }

    /** What comes with an error is no answer, however much it reads like one. */
    public function test_a_yes_that_comes_with_an_error_settles_nothing_and_fails_nothing(): void
    {
        $payment = $this->aWaitingTopUp();
        $this->theProviderTook(for: $payment);
        $this->statusOfEveryAnswer = 500;

        $this->theCustomerComesBack(to: $payment)->assertRedirectContains('payment-fail');

        $this->assertNothingHappenedTo($payment);
        $this->assertLeftOpen($payment);
    }

    public function test_a_return_that_names_no_payment_of_this_shop_is_answered_and_nothing_is_asked(): void
    {
        $gone = $this->aWaitingTopUp();
        DB::table('payment_requests')->delete();

        $this->assertAnsweredWithoutAPage($this->theCustomerComesBack(to: $gone));

        Http::assertNothingSent();
    }

    protected function aWaitingTopUp(string $amount = '100', string $currency = 'SAR'): PaymentRequest
    {
        $payment = $this->aPaidTopUp(customer: $this->customer, amount: (float) $amount, currency: $currency);
        DB::table('payment_requests')->where('id', $payment->id)->update([
            'is_paid' => 0,
            'payment_method' => static::GATEWAY,
            'payer_information' => json_encode(['name' => 'Noura Customer', 'email' => 'noura@example.test', 'phone' => '0500000000']),
            'success_hook' => __NAMESPACE__ . '\theSuccessHookOfAnAskedGateway',
            'failure_hook' => __NAMESPACE__ . '\theFailureHookOfAnAskedGateway',
        ]);

        return $payment->refresh();
    }

    /** The customer is sent to the provider to pay. */
    protected function start(string $address, PaymentRequest $payment): TestResponse
    {
        return $this->get("/payment/{$address}?payment_id={$payment->id}");
    }

    /** @return list<Request> what the provider was asked at this address, in the order it was asked */
    protected function askedAt(string $address): array
    {
        return Http::recorded(static fn (Request $request): bool => self::addressOf($request) === $address)
            ->map(static fn (array $pair): Request => $pair[0])
            ->values()
            ->all();
    }

    protected function assertSettledOnce(PaymentRequest $payment, ?string $by = null): void
    {
        $settled = DB::table('payment_requests')->where('id', $payment->id)->first();

        $this->assertSame(1, (int) $settled->is_paid, 'the payment was made and must be settled');
        $this->assertSame($by ?? static::TRANSACTION, $settled->transaction_id);
        $this->assertSame(self::OPENING_BALANCE + (float) $payment->payment_amount, $this->walletBalanceOf($this->customer));
        $this->assertSame(1, DB::table('wallet_transactions')->count(), 'one payment is one credit');
        $this->assertSame([$payment->id], $this->settledPayments(), 'and what follows a payment runs once');
        $this->assertNotContains($payment->id, $this->failedPayments(), 'and it did not fail');
    }

    protected function assertNothingHappenedTo(PaymentRequest $payment): void
    {
        $this->assertStillWaiting($payment);
        $this->assertNotContains($payment->id, $this->failedPayments(), 'and nobody said it failed');
    }

    /**
     * The payment stays open, and one line says which one it is, what to look it up by and the provider's own word for it. Nobody else tells this
     * shop what became of it, so whoever looks into it starts from that line.
     */
    protected function assertLeftOpen(PaymentRequest $payment, string $said = '', bool $saysTaken = false): void
    {
        $this->assertStillWaiting($payment);
        $this->assertSame([[$saysTaken ? 'critical' : 'warning', [
            'gateway' => static::GATEWAY,
            'payment' => $payment->id,
            'reference' => $this->whatWasAskedAbout($payment),
            'said' => $said,
            'says_taken' => $saysTaken,
        ]]], $this->linesThatSay('gateway.outcome_not_known'));
    }

    /** The provider says that it took money, and this payment is not settled by it: that is for a person to compare. */
    protected function assertAPersonIsToldToCompare(PaymentRequest $payment): void
    {
        $told = array_filter($this->written, static fn (MessageLogged $line): bool => $line->level === 'critical'
            && ($line->context['payment'] ?? null) === $payment->id);

        $this->assertNotSame([], $told, 'nothing that was written down names the payment');
    }

    /** @return list<array{string, array<string, mixed>}> how loud each line is, and what it says */
    protected function linesThatSay(string $message): array
    {
        $lines = array_filter($this->written, static fn (MessageLogged $line): bool => $line->message === $message);

        return array_values(array_map(static fn (MessageLogged $line): array => [$line->level, $line->context], $lines));
    }

    protected function assertFailedOnce(PaymentRequest $payment): void
    {
        $this->assertStillWaiting($payment);
        $this->assertSame([$payment->id], $this->failedPayments());
        $this->assertSame(self::OPENING_BALANCE, $this->walletBalanceOf($this->customer));
    }

    /** What this application answers where there is no payment to say anything about: no page, and no server error. */
    protected function assertAnsweredWithoutAPage(TestResponse $response): void
    {
        $response->assertOk()->assertJsonPath('response_code', GATEWAYS_DEFAULT_204['response_code']);
    }

    /** @param array<string, string> $settings */
    protected function switchOn(array $settings): void
    {
        DB::table('addon_settings')->where('key_name', static::GATEWAY)->delete();
        DB::table('addon_settings')->insert([
            'id' => (string) Str::uuid(), 'key_name' => static::GATEWAY, 'settings_type' => 'payment_config', 'mode' => 'test', 'is_active' => 1,
            'test_values' => json_encode($settings), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function assertStillWaiting(PaymentRequest $payment): void
    {
        $isPaid = DB::table('payment_requests')->where('id', $payment->id)->value('is_paid');

        $this->assertSame(0, (int) $isPaid, 'a payment nobody confirmed must not be settled');
        $this->assertNotContains($payment->id, $this->settledPayments(), 'and nothing follows from it');
    }

    /** @return list<string> the payments the success hook ran for, once for every time it ran */
    private function settledPayments(): array
    {
        return config('tests.settled_payments', []);
    }

    /** @return list<string> */
    private function failedPayments(): array
    {
        return config('tests.failed_payments', []);
    }

    private function answerOfTheProvider(Request $request): mixed
    {
        if ($this->meanwhile !== null) {
            $meanwhile = $this->meanwhile;
            $this->meanwhile = null;
            $meanwhile();
        }

        $address = self::addressOf($request);
        $answer = $this->provider[$address] ?? $this->provider['*'] ?? null;
        $this->assertNotNull($answer, "the provider was asked something this test did not expect: {$address}");

        return $this->statusOfEveryAnswer === null ? $answer : Http::response(
            value($answer, $request)->wait()->getBody()->getContents(),
            $this->statusOfEveryAnswer,
        );
    }

    private static function addressOf(Request $request): string
    {
        return $request->method() . ' ' . parse_url($request->url(), PHP_URL_PATH);
    }
}
