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
use App\Services\Payments\GatewayConfirmations;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request as SentRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Tests\Support\BuildsWalletTopUpWorld;
use Tests\TestCase;

/** The failure hook of the payments of these tests: it counts, because what matters here is whether it ran at all. */
function theFailureHookOfATopUp(PaymentRequest $payment): void
{
    GatewayTopUpTestCase::$failed[] = $payment->id;
}

/**
 * A wallet top-up through one gateway, over that gateway's real addresses, with the test answering in the provider's place (D2-11).
 *
 * The rule is the same for every gateway and each of them states it in its own fields: a payment is settled by the gateway's own word that it took this
 * payment's money, at its amount and in its currency, once; a refusal in the gateway's own word runs the failure hook; anything else does neither. So what
 * is here is the shop, the payment and what is read off them afterwards, and a gateway's own test holds what that gateway says.
 *
 * A top-up is the payment because what follows it is one number to read.
 */
abstract class GatewayTopUpTestCase extends TestCase
{
    use BuildsWalletTopUpWorld;

    protected const OPENING_BALANCE = 10.0;

    /** The key the shop stores the gateway's settings and its payments under. */
    protected const GATEWAY = '';

    /** What the operator saved for the gateway. */
    protected const SETTINGS = [];

    /** A currency the gateway takes. The shop of the test sells in it. */
    protected const CURRENCY = '';

    /** @var list<string> the payments whose failure hook ran */
    public static array $failed = [];

    protected int $customer;

    protected function setUp(): void
    {
        parent::setUp();

        self::$failed = [];
        $this->buildWalletTopUpWorld();
        $this->installTheTopUpRegister();
        $this->installTheConfirmationRegister();
        $this->theShopSellsIn(currency: static::CURRENCY);
        $this->theOperatorSaved(settings: static::SETTINGS);
        $this->customer = $this->aCustomer(balance: self::OPENING_BALANCE);
        $this->withoutMiddleware([
            Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);
        Event::fake([AddFundToWalletEvent::class]);
        Http::preventStrayRequests();
    }

    /** @return array<string, array{callable}> what comes back from a provider that did not say what became of the money */
    public static function noAnswerAtAll(): array
    {
        return [
            'the connection was lost' => [static fn (): mixed => Factory::failedConnection()],
            'an error page' => [static fn (): mixed => Http::response('<html><body><h1>502 Bad Gateway</h1></body></html>', 502)],
            'a page where an answer belongs' => [static fn (): mixed => Http::response('<html><body>Down for maintenance</body></html>', 200)],
            'an empty answer' => [static fn (): mixed => Http::response('', 200)],
            'an answer that is no list of fields' => [static fn (): mixed => Http::response('"success"', 200)],
        ];
    }

    /** One currency, of which a unit is a unit: what is credited to the wallet is then the amount of the payment. */
    protected function theShopSellsIn(string $currency): void
    {
        DB::table('currencies')->update(['code' => $currency, 'symbol' => $currency, 'name' => $currency]);
    }

    /** @param array<string, string> $settings */
    protected function theOperatorSaved(array $settings): void
    {
        DB::table('addon_settings')->updateOrInsert(['id' => static::GATEWAY . '-of-the-test'], [
            'key_name' => static::GATEWAY, 'settings_type' => 'payment_config', 'mode' => 'test', 'is_active' => 1,
            'test_values' => json_encode($settings), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** A top-up the customer has started with the gateway and nobody has paid for yet. */
    protected function aWaitingTopUp(float $amount = 100, ?string $currency = null): PaymentRequest
    {
        $payment = $this->aPaidTopUp(customer: $this->customer, amount: $amount, currency: $currency ?? static::CURRENCY);
        DB::table('payment_requests')->where('id', $payment->id)->update([
            'is_paid' => 0, 'payment_method' => static::GATEWAY, 'failure_hook' => __NAMESPACE__ . '\theFailureHookOfATopUp',
            'payer_information' => json_encode(['name' => 'Noura Customer', 'email' => 'noura@example.test', 'phone' => '+96650000001', 'address' => '']),
        ]);

        return $payment->refresh();
    }

    /**
     * Posts these fields byte for byte, as a gateway's server or a form of its page does.
     *
     * The framework trims what it is posted and turns an empty field into none before a controller reads it, and a signature is over what was sent.
     *
     * @param array<string, mixed> $fields
     */
    protected function posts(string $address, array $fields): TestResponse
    {
        return $this->call('POST', $address, $fields, [], [], ['CONTENT_TYPE' => 'application/x-www-form-urlencoded'], http_build_query($fields));
    }

    protected function assertShowsSuccess(TestResponse $page): void
    {
        $page->assertRedirectContains('payment-success');
    }

    protected function assertShowsFailure(TestResponse $page): void
    {
        $page->assertRedirectContains('payment-fail');
    }

    /** The payment is settled by this transaction of the gateway, what follows a payment happened once, and nothing was failed on the way. */
    protected function assertSettledOnceBy(PaymentRequest $payment, string $reference): void
    {
        $payment->refresh();
        $register = DB::table(GatewayConfirmations::TABLE)->where('payment_request_id', $payment->id)->get(['gateway', 'reference']);

        $this->assertSame(1, (int) $payment->is_paid, 'a payment the gateway took is not settled');
        $this->assertSame($reference, $payment->transaction_id, 'the payment does not carry the reference of the transaction that settled it');
        $this->assertSame(static::GATEWAY, $payment->payment_method);
        $this->assertEquals(
            [(object) ['gateway' => static::GATEWAY, 'reference' => $reference]],
            $register->all(),
            'the register does not hold the transaction for this payment, once',
        );
        $this->assertEqualsWithDelta(self::OPENING_BALANCE + (float) $payment->payment_amount, $this->walletBalanceOf($this->customer), 0.00001);
        $this->assertSame(1, DB::table('wallet_transactions')->count(), 'the wallet was not credited exactly once');
        $this->assertSame([], self::$failed, 'a payment that was settled was failed as well');
    }

    /** Neither settled nor failed, as after an answer that says nothing certain of this payment. */
    protected function assertStillWaiting(PaymentRequest $payment): void
    {
        $payment->refresh();

        $this->assertSame(0, (int) $payment->is_paid, 'a payment was settled by an answer that is not its own');
        $this->assertNull($payment->transaction_id);
        $this->assertSame(0, DB::table(GatewayConfirmations::TABLE)->where('payment_request_id', $payment->id)->count());
        $this->assertNotContains($payment->id, self::$failed, 'a payment was failed by an answer that does not say so');
    }

    protected function assertRefusedOnce(PaymentRequest $payment): void
    {
        $this->assertSame([$payment->id], self::$failed, 'a refusal in the gateway\'s own word did not run the failure hook once');
        $this->assertSame(0, (int) $payment->refresh()->is_paid);
        $this->assertNothingWasCredited();
    }

    protected function assertNothingWasCredited(): void
    {
        $this->assertSame(self::OPENING_BALANCE, $this->walletBalanceOf($this->customer));
        $this->assertSame(0, DB::table('wallet_transactions')->count());
    }

    /** A person can look the payment up at the gateway, by what the gateway calls it and by its last word on it. Asks for a log that is spied on. */
    protected function assertLeftOpenInTheLog(PaymentRequest $payment, string $reference, string $status): void
    {
        Log::shouldHaveReceived('warning')->with('gateway.outcome_is_not_known', [
            'gateway' => static::GATEWAY, 'payment' => $payment->id, 'reference' => $reference, 'status' => $status,
        ])->once();
    }

    /** An operator can tell a signature that never holds from a customer who did not pay, by one line and no other. Asks for a log that is spied on. */
    protected function assertSaidNotToHoldInTheLog(PaymentRequest $payment, string $reference): void
    {
        $said = static::GATEWAY . '.return_does_not_hold';

        Log::shouldHaveReceived('warning')->with($said, ['payment' => $payment->id, 'reference' => $reference])->once();
        Log::shouldHaveReceived('warning')->withArgs(static fn (string $line): bool => $line === $said)->once();
        $this->assertNothingIsLeftOpenInTheLog();
    }

    protected function assertNothingIsLeftOpenInTheLog(): void
    {
        Log::shouldNotHaveReceived('warning', static fn (string $line): bool => $line === 'gateway.outcome_is_not_known');
    }

    /** The one request that was sent to an address of the provider. */
    protected function whatWasSentTo(string $address): SentRequest
    {
        $sent = Http::recorded(static fn (SentRequest $request): bool => str_starts_with($request->url(), $address));

        $this->assertCount(1, $sent, "{$address} was not asked exactly once");

        return $sent->first()[0];
    }
}
