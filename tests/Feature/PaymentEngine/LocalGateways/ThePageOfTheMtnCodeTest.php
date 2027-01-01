<?php

namespace Tests\Feature\PaymentEngine\LocalGateways;

use App\Enums\Payments\PaymentState;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Services\Payments\Engine\Contracts\PaymentAttempts;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\PaymentContext;
use App\Services\Payments\Engine\Data\ProviderAnswer;
use App\Services\Payments\Local\MtnCash\MtnCashConnector;
use App\Services\Payments\Local\OpensTheAccountOfAnAttempt;
use App\Services\Payments\Local\Paymera\PaymeraConnector;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\BuildsWalletTopUpWorld;
use Tests\Support\Payments\PaysLocally;
use Tests\Support\Payments\SimulatedMtnCash;
use Tests\TestCase;

/** The page a customer writes the number of the wallet and the code on, with the engine played by this test until its own stands. */
class ThePageOfTheMtnCodeTest extends TestCase
{
    use BuildsWalletTopUpWorld;
    use PaysLocally;

    private SimulatedMtnCash $mtn;

    private AccountInUse $account;

    private string $payment;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildWalletTopUpWorld();
        $this->withoutMiddleware([
            Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);
        openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048]), $key);
        $this->mtn = SimulatedMtnCash::open($key, 'TERM-1');
        $this->account = $this->accountOf(MtnCashConnector::KEY, ['terminal_id' => 'TERM-1', 'api_url' => SimulatedMtnCash::ADDRESS, 'private_key' => $key, 'currency_fractional' => '100']);
        $this->payment = (string) Str::uuid();
        DB::table('payment_requests')->insert(['id' => $this->payment, 'payment_amount' => 1500, 'currency_code' => 'SYP', 'payment_method' => 'mtn_cash', 'is_paid' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_there_is_no_page_while_no_engine_stands_behind_it(): void
    {
        $this->get($this->address())->assertNotFound();
        $this->postJson($this->address('/send'), ['phone' => '0944123456'])->assertNotFound();
        $this->assertSame([], $this->mtn->asked);
    }

    public function test_there_is_no_page_for_an_attempt_of_another_gateway(): void
    {
        $this->anEngineHolding($this->attemptThrough($this->accountOf(PaymeraConnector::KEY, []), '1500', 'SYP', 'SY', $this->payment));

        $this->get($this->address())->assertNotFound();
    }

    public function test_the_number_then_the_code_then_back_to_the_shop(): void
    {
        $engine = $this->anEngineHolding($this->startedAttempt());

        $this->get($this->address())->assertOk()->assertSee('mtn-cash-code\/' . $this->payment . '\/send', false);
        $this->postJson($this->address('/send'), ['phone' => '123'])->assertStatus(422)->assertJson(['status' => false]);
        $this->postJson($this->address('/send'), ['phone' => '0944123456'])->assertOk()->assertJson(['status' => true])->assertJsonMissingPath('redirect_url');
        $this->postJson($this->address('/confirm'), ['otp' => '000000'])->assertStatus(422)->assertJson(['status' => false, 'message' => 'The code is not right. Try again.']);
        $this->postJson($this->address('/confirm'), ['otp' => SimulatedMtnCash::CODE])->assertOk()->assertJson(['status' => true, 'redirect_url' => 'https://shop.example/back']);

        $this->assertSame(PaymentState::COLLECTED, $engine->attempt->state);
        $this->assertStringNotContainsString('944123456', json_encode($engine->attempt->kept));
    }

    private function startedAttempt(): Attempt
    {
        $attempt = $this->attemptThrough($this->account, '1500', 'SYP', 'SY', $this->payment);
        $answer = app(MtnCashConnector::class)->start($this->account, $attempt, 'https://shop.example/back', 'https://shop.example/told');
        $this->assertSame(route('mtn-cash.code', ['payment' => $this->payment]), $answer->redirectTo);

        return $this->after($attempt, $answer);
    }

    private function anEngineHolding(Attempt $attempt): object
    {
        $keep = fn (Attempt $before, ProviderAnswer $answer): Attempt => $this->after($before, $answer);
        $engine = new class($attempt, $keep, $this->account) implements OpensTheAccountOfAnAttempt, PaymentAttempts {
            public function __construct(public Attempt $attempt, private readonly \Closure $keep, private readonly AccountInUse $account)
            {
            }

            public function open(PaymentContext $context, string $gateway, string $paymentRequestId): Attempt
            {
                return $this->attempt;
            }

            public function ofPayment(string $paymentRequestId): ?Attempt
            {
                return $paymentRequestId === $this->attempt->paymentRequestId ? $this->attempt : null;
            }

            public function ofOrder(int $orderId): array
            {
                return [$this->attempt];
            }

            public function hear(Attempt $attempt, ProviderAnswer $answer): Attempt
            {
                return $this->attempt = ($this->keep)($attempt, $answer);
            }

            public function of(Attempt $attempt): ?AccountInUse
            {
                return $this->account;
            }
        };
        $this->app->instance(PaymentAttempts::class, $engine);
        $this->app->instance(OpensTheAccountOfAnAttempt::class, $engine);

        return $engine;
    }

    private function address(string $step = ''): string
    {
        return '/payment/mtn-cash-code/' . $this->payment . $step;
    }
}
