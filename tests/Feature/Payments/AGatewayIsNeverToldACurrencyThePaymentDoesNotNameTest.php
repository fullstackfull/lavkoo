<?php

namespace Tests\Feature\Payments;

use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\EnsureGatewayTakesThisPayment;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Services\Payments\PaymentGatewayCatalog;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Razorpay\Api\Api;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Tests\Support\BuildsWalletTopUpWorld;
use Tests\Support\RazorPayOfTheTest;
use Tests\TestCase;

/**
 * A gateway is asked for a payment in the currency the payment is stored with, or it is not asked (axis-d:811: "No payment path falls back to USD or to
 * the first active currency").
 *
 * Every address a payment can be started at is driven here over its real route, and what is read is what the provider was told: over the server's own
 * connection, through the provider's library, or in the form the customer's browser would carry to it. The rule has two halves:
 *
 *   - a payment that names no currency asks nothing of any provider, at any address;
 *   - a payment in a currency the gateway's list does not have either asks nothing, or, at the gateways that leave that question to their provider, is
 *     asked for in exactly the currency it is stored with. Whether those gateways should refuse it as well is a setting of the shop's
 *     (`gateway_currency_refusal`), asked where a payment is made and not here.
 *
 * What this does not say: which currency the checkout stores when a customer's own is not taken. That is chosen before there is a payment, by the
 * resolver in App\Traits\PaymentGatewayTrait, and the same setting decides about it.
 */
class AGatewayIsNeverToldACurrencyThePaymentDoesNotNameTest extends TestCase
{
    use BuildsWalletTopUpWorld;

    /**
     * Every address that asks a provider for money, or shows the page the customer's browser would ask it from.
     *
     * The gateway, how the address is called, what it calls the payment, a currency the gateway takes, and what else the address needs.
     */
    private const STARTS = [
        'payment/sslcommerz/pay' => ['ssl_commerz', 'GET', 'payment_id', 'BDT', []],
        'payment/stripe/pay' => ['stripe', 'GET', 'payment_id', 'EUR', []],
        'payment/stripe/token' => ['stripe', 'GET', 'payment_id', 'EUR', []],
        'payment/razor-pay/pay' => ['razor_pay', 'GET', 'payment_id', 'INR', []],
        'payment/razor-pay/create-order' => ['razor_pay', 'POST', 'payment_request_id', 'INR', []],
        'payment/paypal/pay' => ['paypal', 'GET', 'payment_id', 'EUR', []],
        'payment/senang-pay/pay' => ['senang_pay', 'GET', 'payment_id', 'MYR', []],
        'payment/paytm/pay' => ['paytm', 'GET', 'payment_id', 'INR', []],
        'payment/flutterwave-v3/pay' => ['flutterwave', 'GET', 'payment_id', 'EGP', []],
        'payment/paystack/pay' => ['paystack', 'GET', 'payment_id', 'GHS', []],
        'payment/bkash/make-payment' => ['bkash', 'GET', 'payment_id', 'BDT', []],
        'payment/liqpay/pay' => ['liqpay', 'GET', 'payment_id', 'USD', []],
        'payment/liqpay/payment' => ['liqpay', 'GET', 'payment_id', 'USD', []],
        'payment/mercadopago/pay' => ['mercadopago', 'GET', 'payment_id', 'BRL', []],
        'payment/mercadopago/make-payment' => ['mercadopago', 'POST', 'payment_id', 'BRL', ['token' => 'a-card']],
        'payment/paymob/pay' => ['paymob_accept', 'GET', 'payment_id', 'SAR', []],
        'payment/paytabs/pay' => ['paytabs', 'GET', 'payment_id', 'SAR', []],
        'payment/myfatoorah/pay' => ['fatoorah', 'GET', 'payment_id', null, []],
        'payment/fatoorah/pay' => ['fatoorah', 'GET', 'payment_id', null, []],
        'payment/mtn-cash/pay' => ['mtn_cash', 'GET', 'payment_id', 'SYP', []],
        'payment/mtn-cash/initiate' => ['mtn_cash', 'POST', 'payment_id', 'SYP', ['phone' => '0944123456']],
        'payment/paymera/pay' => ['paymera', 'GET', 'payment_id', 'SYP', []],
    ];

    /** The addresses that leave a currency their gateway's list does not have to the provider, and tell it exactly that one. */
    private const LEAVES_IT_TO_THE_PROVIDER = [
        'payment/sslcommerz/pay', 'payment/stripe/pay', 'payment/stripe/token', 'payment/razor-pay/pay', 'payment/razor-pay/create-order',
        'payment/paypal/pay', 'payment/paystack/pay', 'payment/paymob/pay', 'payment/paytabs/pay',
    ];

    /** The addresses a page of the shop's calls, and is answered in words. Every other start is where the customer's own browser is. */
    private const IS_CALLED_BY_A_PAGE = [
        'payment/stripe/token', 'payment/razor-pay/create-order', 'payment/mercadopago/make-payment', 'payment/mtn-cash/initiate',
    ];

    /** The addresses that show a page before they ask for anything. A page that names no currency is still a page the money is asked for from. */
    private const SHOWS_A_PAGE = [
        'payment/stripe/pay', 'payment/razor-pay/pay', 'payment/senang-pay/pay', 'payment/paytm/pay', 'payment/liqpay/pay', 'payment/liqpay/payment',
        'payment/mercadopago/pay', 'payment/mtn-cash/pay',
    ];

    /** Every other address under /payment: where a provider, its server or the customer comes back, and the shop's own reading of a terminal. */
    private const NOT_A_START = [
        'payment/bnpl/return', 'payment/sslcommerz/success', 'payment/sslcommerz/failed', 'payment/sslcommerz/canceled', 'payment/stripe/success',
        'payment/razor-pay/payment', 'payment/razor-pay/callback', 'payment/razor-pay/cancel', 'payment/razor-pay/verify-payment', 'payment/paypal/success',
        'payment/paypal/cancel', 'payment/senang-pay/callback', 'payment/paytm/response', 'payment/flutterwave-v3/callback', 'payment/paystack/callback',
        'payment/paystack/cancel', 'payment/bkash/callback', 'payment/liqpay/callback', 'payment/mercadopago/callback', 'payment/paymob/callback',
        'payment/paytabs/callback', 'payment/paytabs/response', 'payment/myfatoorah/callback', 'payment/myfatoorah/pending', 'payment/fatoorah/callback',
        'payment/fatoorah/pending', 'payment/mtn-cash/check-invoice', 'payment/mtn-cash/confirm', 'payment/paymera/callback',
    ];

    /** Paying later asks its own eligibility about the stored currency before it names a provider, and is a 404 while it is off, as it ships. */
    private const ASKS_ITS_OWN_ELIGIBILITY = 'payment/bnpl/pay';

    /** Currencies a payment may be stored with that no list here has all of: the first a gateway does not declare is the one it is driven with. */
    private const SOME_CURRENCIES = ['SAR', 'KWD', 'JPY', 'MAD'];

    /** @var list<mixed> what a provider was told, by any road */
    private array $told = [];

    private RazorPayOfTheTest $razorPay;

    /** Made once: it is a key to sign with, and not one test here is about what it says. */
    private static ?string $keyOfTheTerminal = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildWalletTopUpWorld();
        $this->buildATerminalOfMtn();
        $this->withoutMiddleware([
            Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);
        config(['services.paymera.secret_key' => 'a-secret-of-the-test']);
        foreach (array_unique(array_column(self::STARTS, 0)) as $gateway) {
            $this->switchOn(gateway: $gateway);
        }

        Http::preventStrayRequests();
        Http::fake(function (Request $request): mixed {
            $this->told[] = $request->data() ?: json_decode($request->body(), true);

            return Http::response(['access_token' => 'a-token', 'id_token' => 'a-token', 'client_secret' => 'a-secret', 'status' => 'rejected']);
        });
        ApiRequestor::setHttpClient($this->stripeAnswersHere());
        $this->razorPay = new RazorPayOfTheTest(answers: ['POST orders/' => ['id' => 'order_1', 'amount' => 4995, 'currency' => 'INR']]);
        $this->app->bind(Api::class, fn (): Api => $this->razorPay);
    }

    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(null);

        parent::tearDown();
    }

    /** An address that is added has to be placed on one side or the other before anybody can pay at it, and the guard in front reads the same list. */
    public function test_every_address_under_payment_is_a_start_or_is_named_as_none(): void
    {
        $registered = [];
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'payment/') && in_array(EnsureGatewayTakesThisPayment::class, $route->gatherMiddleware(), true)) {
                $registered[$route->uri()] = true;
            }
        }
        $registered = array_keys($registered);
        $known = [...array_keys(self::STARTS), ...self::NOT_A_START, self::ASKS_ITS_OWN_ELIGIBILITY];
        sort($registered);
        sort($known);

        $this->assertSame($registered, $known, 'say of every address whether it asks for money, in App\Http\Middleware\EnsureGatewayTakesThisPayment as well');
        $this->assertSame([], array_diff(array_intersect(PaymentGatewayCatalog::startRoutes(), $registered), array_keys(self::STARTS)), 'the catalogue sends a customer to a start');
    }

    /** @return iterable<string, array{string}> */
    public static function everyStart(): iterable
    {
        foreach (array_keys(self::STARTS) as $address) {
            yield $address => [$address];
        }
    }

    /** The other half of this class proves nothing unless the same request, with a currency, does reach the provider. */
    #[DataProvider('everyStart')]
    public function test_a_payment_is_asked_for_in_the_currency_it_is_stored_with(string $address): void
    {
        $currency = self::STARTS[$address][3];
        if ($currency === null) {
            $this->assertSame('fatoorah', self::STARTS[$address][0], 'MyFatoorah is asked over its own tables, in tests/Feature/MyFatoorah/PaymentFlowTest');

            return;
        }

        $this->assertTrue($this->isAskedFor(address: $address, response: $this->start(address: $address, currency: $currency)), 'the provider is asked');
        $this->assertSame([], array_values(array_diff($this->currenciesTold(), [$currency])), 'and in no other currency');
    }

    #[DataProvider('everyStart')]
    public function test_a_payment_that_names_no_currency_asks_nothing_of_any_provider(string $address): void
    {
        foreach ([null, '', '  '] as $currency) {
            $response = $this->start(address: $address, currency: $currency);

            $this->assertFalse($this->isAskedFor(address: $address, response: $response), 'nobody can say what the figure is a figure of');
            $this->assertSame([], $this->told);
            $this->assertSame(0, DB::table('payment_requests')->where('is_paid', 1)->count());
            in_array($address, self::IS_CALLED_BY_A_PAGE, true)
                ? $response->assertStatus(422)->assertJsonPath('status', false)
                : $response->assertRedirectContains('payment-fail');
        }
    }

    #[DataProvider('everyStart')]
    public function test_a_payment_in_a_currency_the_gateway_does_not_declare_is_never_asked_for_in_another(string $address): void
    {
        foreach (['XYZ', $this->aCurrencyNotDeclaredBy(gateway: self::STARTS[$address][0])] as $currency) {
            $this->told = $this->razorPay->asked = [];
            $response = $this->start(address: $address, currency: $currency);
            $isAskedFor = $this->isAskedFor(address: $address, response: $response);

            $this->assertSame([], array_values(array_diff($this->currenciesTold(), [$currency])), 'no currency but the one of the payment is named to anybody');
            $this->assertSame(
                in_array($address, self::LEAVES_IT_TO_THE_PROVIDER, true),
                $isAskedFor,
                "a gateway that takes such a payment today still does, and one that refuses it still does ({$currency})",
            );
        }
    }

    /** A return is about money that may have been taken already, so it reaches its gateway whatever the payment is missing. */
    public function test_a_return_of_a_payment_without_a_currency_is_still_heard(): void
    {
        $id = $this->aPaymentStartedWith(gateway: 'paytabs', currency: '');

        $this->post('/payment/paytabs/callback', ['payment_id' => $id])->assertOk()->assertJsonPath('response_code', GATEWAYS_DEFAULT_204['response_code']);
        $this->get('/payment/paystack/pay?payment_id=' . $id)->assertNotFound();
        $this->get('/payment/paytabs/pay?payment_id=' . $id)->assertRedirectContains('payment-fail');
    }

    /** A payment that is paid is not started again, and what its gateway says of it is not changed by a currency that is missing. */
    public function test_a_payment_that_is_paid_is_left_to_its_gateway(): void
    {
        $id = $this->aPaymentStartedWith(gateway: 'mtn_cash', currency: null);
        DB::table('payment_requests')->where('id', $id)->update(['is_paid' => 1]);

        $this->get('/payment/mtn-cash/pay?payment_id=' . $id)->assertRedirectContains('payment-success');
    }

    private function start(string $address, ?string $currency): TestResponse
    {
        [$gateway, $method, $nameOfThePayment, , $else] = self::STARTS[$address];

        return $this->call($method, '/' . $address, [$nameOfThePayment => $this->aPaymentStartedWith(gateway: $gateway, currency: $currency)] + $else);
    }

    private function aPaymentStartedWith(string $gateway, ?string $currency): string
    {
        $payment = $this->aPaidTopUp(customer: 1, amount: 49.95);
        DB::table('payment_requests')->where('id', $payment->id)->update([
            'is_paid' => 0, 'payment_method' => $gateway, 'currency_code' => $currency,
            'payer_information' => json_encode(['name' => 'Noura Customer', 'email' => 'noura@example.test', 'phone' => '0500000000']),
        ]);

        return $payment->id;
    }

    /** Whether a provider was asked, or the customer was shown the page it is asked from. The words of a page are kept with what was told. */
    private function isAskedFor(string $address, TestResponse $response): bool
    {
        array_push($this->told, ...array_column($this->razorPay->asked, 1));
        if (!in_array($address, self::SHOWS_A_PAGE, true) || $response->status() !== 200 || str_contains((string) $response->headers->get('content-type'), 'json')) {
            return $this->told !== [];
        }

        $page = (string) $response->getContent();
        preg_match('/name="data" value="([^"]+)"/', $page, $signed);
        $this->told[] = [$page, isset($signed[1]) ? json_decode((string) base64_decode($signed[1]), true) : null];

        return true;
    }

    /** @return list<string> every currency that was named to a provider, whichever field it stood in and whatever case it was written in */
    private function currenciesTold(): array
    {
        $known = ['XYZ', ...array_unique(array_merge(...array_values(array_map('array_keys', app(PaymentGatewayCatalog::class)->declaredCurrencies()))))];
        $named = [];
        array_walk_recursive($this->told, static function (mixed $value) use (&$named): void {
            if (is_string($value)) {
                preg_match_all('/(?<![\w-])[A-Za-z]{3}(?![\w-])/', preg_match('/^[a-z]{3}$/', $value) === 1 ? strtoupper($value) : $value, $words);
                array_push($named, ...$words[0]);
            }
        });

        return array_values(array_unique(array_intersect($named, $known)));
    }

    private function aCurrencyNotDeclaredBy(string $gateway): string
    {
        foreach (self::SOME_CURRENCIES as $currency) {
            if (!app(PaymentGatewayCatalog::class)->declaresCurrency(gateway: $gateway, currencyCode: $currency)) {
                return $currency;
            }
        }

        $this->fail("{$gateway} declares every currency this test knows: name one it does not");
    }

    private function switchOn(string $gateway): void
    {
        $settings = json_encode([
            'api_key' => 'a', 'published_key' => 'b', 'client_id' => 'c', 'client_secret' => 'd', 'public_key' => 'e', 'secret_key' => 'f', 'api_secret' => 'g',
            'merchant_email' => 'shop@example.test', 'store_id' => 'h', 'store_password' => 'i', 'merchant_id' => 'j', 'merchant_key' => 'k', 'token' => 'l',
            'merchant_website_link' => 'WEB', 'app_key' => 'm', 'app_secret' => 'n', 'username' => 'o', 'password' => 'p', 'private_key' => 'q',
            'access_token' => 'r', 'integration_id' => '7', 'supported_country' => 'KSA', 'hmac' => 's', 'profile_id' => 't', 'server_key' => 'u',
            'base_url' => 'https://gateway.example.test', 'terminal_id' => 'TERM-1', 'api_url' => 'https://gateway.example.test/mtn',
        ]);
        DB::table('addon_settings')->insert([
            'id' => (string) Str::uuid(), 'key_name' => $gateway, 'settings_type' => 'payment_config', 'mode' => 'test', 'is_active' => 1,
            'live_values' => $settings, 'test_values' => $settings, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** MTN Cash keeps its terminal and its invoices in two tables of its own, which came with the installation and not with a migration. */
    private function buildATerminalOfMtn(): void
    {
        Schema::dropIfExists('mtn_cash_terminals');
        Schema::create('mtn_cash_terminals', function (Blueprint $table): void {
            $table->id();
            $table->string('terminal_id');
            $table->text('private_key')->nullable();
            $table->text('public_key')->nullable();
            $table->boolean('is_activated')->default(false);
            $table->timestamp('activated_at')->nullable();
            $table->text('terminal_settings')->nullable();
            $table->timestamps();
        });
        Schema::dropIfExists('mtn_cash_transactions');
        Schema::create('mtn_cash_transactions', function (Blueprint $table): void {
            $table->id();
            $table->string('payment_id', 36);
            $table->unsignedBigInteger('invoice')->nullable();
            $table->string('guid')->nullable();
            $table->string('phone')->nullable();
            $table->string('operation_number')->nullable();
            $table->string('transaction_number')->nullable();
            $table->string('status')->nullable();
            $table->text('mtn_response')->nullable();
            $table->timestamps();
        });
        if (self::$keyOfTheTerminal === null) {
            openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048]), self::$keyOfTheTerminal);
        }
        DB::table('mtn_cash_terminals')->insert(['terminal_id' => 'TERM-1', 'private_key' => Crypt::encryptString(self::$keyOfTheTerminal), 'is_activated' => 1]);
    }

    /** Stripe's own library does not ask through Laravel's client, so its calls end here. */
    private function stripeAnswersHere(): ClientInterface
    {
        return new class (function (array $body): void {
            $this->told[] = $body;
        }) implements ClientInterface {
            public function __construct(private readonly \Closure $note)
            {
            }

            public function request($method, $absUrl, $headers, $params, $hasFile): array
            {
                ($this->note)($params);

                return ['{"id": "cs_test_1", "object": "checkout.session"}', 200, []];
            }
        };
    }
}
