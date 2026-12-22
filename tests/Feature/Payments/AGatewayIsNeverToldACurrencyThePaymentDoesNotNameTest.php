<?php

namespace Tests\Feature\Payments;

use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Models\PaymentRequest;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Tests\Support\BuildsWalletTopUpWorld;
use Tests\TestCase;

/**
 * A gateway is asked for a payment in the currency the payment names, or it is not asked (axis-d:811: "No payment path falls back to USD or to the
 * first active currency").
 *
 * Four gateways filled a gap with a currency of their own choosing: Stripe and PayPal with the dollar and Paystack with the CFA franc where a payment
 * named none, Flutterwave with the naira where a payment named one it does not take. Every payment this platform starts names its currency, so nobody
 * met any of the four. They are gone all the same, because what they would have done is take one country's amount in another country's money.
 */
class AGatewayIsNeverToldACurrencyThePaymentDoesNotNameTest extends TestCase
{
    use BuildsWalletTopUpWorld;

    private const START = [
        'stripe' => '/payment/stripe/token',
        'paypal' => '/payment/paypal/pay',
        'paystack' => '/payment/paystack/pay',
        'flutterwave' => '/payment/flutterwave-v3/pay',
    ];

    /** @var list<array{url: string, body: array<string, mixed>}> what a gateway was asked, by any road */
    private array $asked = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildWalletTopUpWorld();
        $this->withoutMiddleware([
            Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);
        foreach (array_keys(self::START) as $gateway) {
            DB::table('addon_settings')->insert([
                'id' => (string) Str::uuid(), 'key_name' => $gateway, 'settings_type' => 'payment_config', 'mode' => 'test', 'is_active' => 1,
                'test_values' => json_encode(['api_key' => 'a', 'published_key' => 'b', 'client_id' => 'c', 'client_secret' => 'd', 'public_key' => 'e', 'secret_key' => 'f', 'merchant_email' => 'shop@example.test']),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        Http::preventStrayRequests();
        Http::fake(function (Request $request): mixed {
            $this->asked[] = ['url' => $request->url(), 'body' => $request->data()];

            return Http::response(['access_token' => 'a-token', 'data' => ['link' => 'https://gateway.example.test/page'], 'links' => [['rel' => 'approve', 'href' => 'https://gateway.example.test/page']]]);
        });
        ApiRequestor::setHttpClient($this->stripeAnswersHere());
    }

    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(null);

        parent::tearDown();
    }

    /** @return array<string, array{string, string}> a gateway, and a currency its list has */
    public static function aCurrencyItTakes(): array
    {
        return ['Stripe' => ['stripe', 'EUR'], 'PayPal' => ['paypal', 'EUR'], 'Paystack' => ['paystack', 'GHS'], 'Flutterwave' => ['flutterwave', 'EGP']];
    }

    #[DataProvider('aCurrencyItTakes')]
    public function test_a_payment_is_asked_for_in_the_currency_it_names(string $gateway, string $currency): void
    {
        $this->get($this->startOf(gateway: $gateway, currency: $currency));

        $this->assertSame([$currency], $this->currenciesAskedFor(), "{$gateway} is told the payment's own currency");
    }

    /** @return array<string, array{string, ?string}> a gateway, and what a payment has where its currency belongs */
    public static function aPaymentWithoutACurrencyItCanBeAskedIn(): array
    {
        return [
            'Stripe, none' => ['stripe', null],
            'Stripe, an empty one' => ['stripe', ''],
            'PayPal, none' => ['paypal', null],
            'PayPal, an empty one' => ['paypal', ''],
            'Paystack, none' => ['paystack', null],
            'Paystack, an empty one' => ['paystack', ''],
            'Flutterwave, none' => ['flutterwave', null],
            'Flutterwave, an empty one' => ['flutterwave', ''],
            'Flutterwave, one it does not take' => ['flutterwave', 'SAR'],
            'Flutterwave, a dinar' => ['flutterwave', 'KWD'],
        ];
    }

    #[DataProvider('aPaymentWithoutACurrencyItCanBeAskedIn')]
    public function test_a_payment_that_names_no_currency_the_gateway_takes_is_not_asked_for(string $gateway, ?string $currency): void
    {
        $this->get($this->startOf(gateway: $gateway, currency: $currency));

        $this->assertSame([], $this->currenciesAskedFor(), "{$gateway} is asked for no money");
        $this->assertSame(0, (int) DB::table('payment_requests')->value('is_paid'));
    }

    /** The page Stripe's card form opens on is not shown either: its button could only fail. */
    public function test_the_page_of_a_payment_without_a_currency_is_not_shown(): void
    {
        $payment = $this->startOf(gateway: 'stripe', currency: null);

        $this->get(str_replace('/token', '/pay', $payment))->assertOk()->assertJsonPath('response_code', GATEWAYS_DEFAULT_204['response_code']);
    }

    /** A customer whose currency Flutterwave does not take reads that the payment did not go through, as with every gateway that takes few of them. */
    public function test_a_customer_in_a_currency_flutterwave_does_not_take_lands_on_the_page_of_a_payment_that_failed(): void
    {
        $this->get($this->startOf(gateway: 'flutterwave', currency: 'SAR'))->assertRedirectContains('payment-fail');
    }

    private function startOf(string $gateway, ?string $currency): string
    {
        $payment = $this->aPaidTopUp(customer: 1, amount: 49.95);
        DB::table('payment_requests')->where('id', $payment->id)->update([
            'is_paid' => 0, 'payment_method' => $gateway, 'currency_code' => $currency,
            'payer_information' => json_encode(['name' => 'Noura Customer', 'email' => 'noura@example.test']),
        ]);

        return self::START[$gateway] . '?payment_id=' . PaymentRequest::query()->findOrFail($payment->id)->id;
    }

    /** @return list<string> the currency of every request for money, whichever of the four wrote it */
    private function currenciesAskedFor(): array
    {
        $currencies = [];
        foreach ($this->asked as ['body' => $body]) {
            $currencies[] = data_get($body, 'line_items.0.price_data.currency') ?? data_get($body, 'purchase_units.0.amount.currency_code') ?? data_get($body, 'currency');
        }

        return array_values(array_filter($currencies, static fn (?string $currency): bool => $currency !== null));
    }

    /** Stripe's own library does not ask through Laravel's client, so its calls end here. */
    private function stripeAnswersHere(): ClientInterface
    {
        return new class (function (string $url, array $body): void {
            $this->asked[] = ['url' => $url, 'body' => $body];
        }) implements ClientInterface {
            public function __construct(private readonly \Closure $note)
            {
            }

            public function request($method, $absUrl, $headers, $params, $hasFile): array
            {
                ($this->note)($absUrl, $params);

                return ['{"id": "cs_test_1", "object": "checkout.session"}', 200, []];
            }
        };
    }
}
