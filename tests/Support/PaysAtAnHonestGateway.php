<?php

namespace Tests\Support;

use App\Models\User;
use App\Services\MyFatoorah\GatewayConfigRepository;
use Brick\Math\BigDecimal;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * A payment of a storefront's cart, lived through the real doors: the customer's app starts it, their browser opens the gateway's page, and the gateway sends
 * the browser back. Only the gateway's HTTP is faked.
 *
 * THE GATEWAY IS HONEST AND KNOWS NOTHING ELSE. It takes exactly the figure that the request it received names, in the currency that request names, and whenever
 * it speaks of the payment afterwards -- in the return it signs, in what it answers when it is asked, on a refund it accepts -- it says that same figure. No
 * amount is written here, so a platform that asks for less than it sells, or that reads another figure back than the one it asked for, is seen by whoever reads
 * what it kept.
 *
 * Paymob is asked in the currency's smallest coin and answers in it; PayTabs and MyFatoorah are asked and answer in whole units of the currency.
 *
 * For a test case that extends ApiAddressTestCase and has built a checkout world. The rows, the return and the tables are those of the fixtures it uses.
 */
trait PaysAtAnHonestGateway
{
    use BuildsCompanyGatewayAccounts;
    use BuildsMyFatoorahSchema;

    protected const PAYTABS = 'paytabs';

    protected const MYFATOORAH = 'fatoorah';

    private const PAYMOB_SECRET = 'the-signing-secret-of-the-shop';

    private const PAYTABS_KEY = 'the-server-key-of-the-shop';

    /** The page each gateway takes the money on, which is where the platform has to send the browser. */
    private const HOSTED_PAGES = [
        self::PAYMOB => 'https://ksa.paymob.com/unifiedcheckout/',
        self::PAYTABS => 'https://secure.paytabs.test/payment/page/of-this-payment',
        self::MYFATOORAH => 'https://demo.myfatoorah.com/SAU/ie/of-this-payment',
    ];

    /** @var array<string, list<array<string, mixed>>> the body of every request a gateway received, by what it was asked for, in the order they came */
    private array $askedOfTheGateways = [];

    /** By how much a gateway takes less than it was asked for, in the unit it is asked in. Nothing, unless a test says so. */
    private string $takesLessBy = '0';

    /** The three gateways, set up as an operator sets them up; MyFatoorah's one configured currency is the currency of the storefront that pays through it. */
    protected function openTheGateways(string $currencyOfMyFatoorah = 'SAR'): void
    {
        $this->createTheGatewaySettingsTable();
        $this->thePlatformPaymobRow(hmac: self::PAYMOB_SECRET);
        DB::table('addon_settings')->insert([
            'id' => (string) Str::uuid(), 'key_name' => self::PAYTABS, 'settings_type' => 'payment_config', 'mode' => 'test', 'is_active' => 1,
            'test_values' => json_encode(['profile_id' => '70518', 'server_key' => self::PAYTABS_KEY, 'base_url' => 'https://secure.paytabs.test']),
        ]);

        $this->runMyFatoorahMigrations();
        config([
            'myfatoorah.enabled' => true, 'myfatoorah.currency' => $currencyOfMyFatoorah, 'myfatoorah.http.max_retries' => 0, 'myfatoorah.http.retry_base_ms' => 1,
        ]);
        $keys = ['api_key' => 'the-api-key-of-the-shop', 'webhook_secret' => 'the-webhook-secret-of-the-shop'];
        app(GatewayConfigRepository::class)->save(active: true, mode: 'test', secrets: $keys, secretsMode: 'test');

        $this->digitalPaymentOn();
        Cache::flush();
        Http::fake(fn (Request $request) => $this->whatTheGatewayAnswers($request));
    }

    /** The customer's app starts a payment of what is in the cart, and the answer is the one the app gets. */
    protected function theAppStartsAPayment(User $customer, string $country, string $gateway): TestResponse
    {
        return $this->asCustomer($customer)->withHeader('X-Storefront', $country)->postJson('/api/v1/digital-payment', [
            'payment_method' => $gateway, 'payment_platform' => 'app', 'payment_request_from' => 'app', 'customer_id' => $customer->id, 'is_guest' => 0,
        ]);
    }

    /** The customer pays, and is told so. */
    protected function theCustomerPaysAt(string $gateway, TestResponse $start): void
    {
        $this->theBrowserGoesToTheGatewayAndBack($gateway, $start)->assertRedirectContains('payment-success');
    }

    /** The browser opens the page the app was given, the gateway takes the money, and the browser comes back with the gateway's word for it. */
    protected function theBrowserGoesToTheGatewayAndBack(string $gateway, TestResponse $start): TestResponse
    {
        $page = (string) $start->assertOk()->json('redirect_link');

        $this->flushHeaders();
        auth()->forgetGuards();
        $this->get($page)->assertRedirectContains(self::HOSTED_PAGES[$gateway]);

        return $this->theBrowserComesBackFrom($gateway);
    }

    /** The one lie a gateway can be made to tell: it took less than it was asked for, and says so. */
    protected function theGatewayTakesLessBy(string $amount): void
    {
        $this->takesLessBy = $amount;
    }

    /**
     * The figure and the currency the gateway was asked to take, as they stand in the body of the request.
     *
     * @return array{amount: int|float, currency: string}
     */
    protected function whatTheGatewayWasAskedToTake(string $gateway): array
    {
        $asked = $this->theOneRequest($gateway);

        return match ($gateway) {
            self::PAYMOB => ['amount' => $asked['amount'], 'currency' => $asked['currency']],
            self::PAYTABS => ['amount' => $asked['cart_amount'], 'currency' => $asked['cart_currency']],
            self::MYFATOORAH => ['amount' => $asked['Order']['Amount'], 'currency' => $asked['Order']['Currency']],
        };
    }

    /** @return list<int|float> the figures MyFatoorah was asked to give back: a refund names the payment and no currency, because the payment has one */
    protected function everyAmountTheGatewayWasAskedToGiveBack(): array
    {
        return array_column($this->askedOfTheGateways['refund'] ?? [], 'Amount');
    }

    protected function assertNoGatewayWasAsked(string $why = ''): void
    {
        $this->assertSame([], $this->askedOfTheGateways, $why);
    }

    /** What the gateway says it took, in the unit it was asked in and to the digits it was asked with. */
    private function whatTheGatewayTook(string $gateway): string
    {
        return (string) BigDecimal::of((string) $this->whatTheGatewayWasAskedToTake($gateway)['amount'])->minus($this->takesLessBy);
    }

    /** @return array<string, mixed> */
    private function theOneRequest(string $of): array
    {
        $this->assertCount(1, $this->askedOfTheGateways[$of] ?? [], "the gateway was asked once ($of)");

        return $this->askedOfTheGateways[$of][0];
    }

    private function whatTheGatewayAnswers(Request $request): mixed
    {
        $path = (string) parse_url($request->url(), PHP_URL_PATH);

        return match (true) {
            str_ends_with($path, '/v1/intention/') => $this->asked(self::PAYMOB, $request, ['id' => 'pi_1', 'client_secret' => 'the-secret-of-this-payment']),
            str_ends_with($path, '/payment/request') => $this->asked(self::PAYTABS, $request, ['tran_ref' => 'TST1', 'redirect_url' => self::HOSTED_PAGES[self::PAYTABS]]),
            str_ends_with($path, '/payment/query') => Http::response($this->whatPaytabsSaysOfThePayment()),
            str_ends_with($path, '/v3/payments') => $this->asked(self::MYFATOORAH, $request, [
                'IsSuccess' => true, 'Data' => ['InvoiceId' => 'INV-1', 'PaymentId' => null, 'PaymentURL' => self::HOSTED_PAGES[self::MYFATOORAH]],
            ], status: 201),
            str_ends_with($path, '/v3/refunds') => $this->asked('refund', $request, [
                'IsSuccess' => true, 'Message' => '', 'Data' => ['Refund' => ['Id' => 'RFN-1', 'Reference' => '2026000009', 'Status' => 'Pending', 'InvoiceId' => 'INV-1']],
            ], status: 201),
            str_contains($path, '/v3/payments/') => Http::response($this->whatMyFatoorahSaysOfThePayment()),
            default => null,
        };
    }

    /** Keeps the request as its body was written, so a figure is read from the wire and not from the code that wrote it. */
    private function asked(string $for, Request $request, array $answer, int $status = 200): mixed
    {
        $this->askedOfTheGateways[$for][] = json_decode($request->body(), true, flags: JSON_THROW_ON_ERROR);

        return Http::response(body: $answer, status: $status);
    }

    private function theBrowserComesBackFrom(string $gateway): TestResponse
    {
        return match ($gateway) {
            self::PAYMOB => $this->get($this->whatPaymobSigns()),
            self::PAYTABS => $this->theBrowserPostsPaytabsForm(),
            self::MYFATOORAH => $this->get('/payment/myfatoorah/callback?' . http_build_query([
                'reference' => $this->theOneRequest(self::MYFATOORAH)['Order']['ExternalIdentifier'], 'paymentId' => 'PAY-1',
            ])),
        };
    }

    /** Paymob's return carries the coins it took, and is signed over them. */
    private function whatPaymobSigns(): string
    {
        $result = [
            'amount_cents' => $this->whatTheGatewayTook(self::PAYMOB), 'currency' => $this->whatTheGatewayWasAskedToTake(self::PAYMOB)['currency'],
            'id' => 'TXN-1', 'order' => '998877', 'pending' => 'false', 'success' => 'true',
        ];

        return '/payment/paymob/callback?' . http_build_query($result + ['hmac' => hash_hmac('sha512', implode('', $result), self::PAYMOB_SECRET)]);
    }

    /** PayTabs' return names the transaction and no amount; the platform asks for that. It signs the fields that are filled, in the order of their names. */
    private function theBrowserPostsPaytabsForm(): TestResponse
    {
        $form = ['cartId' => $this->theOneRequest(self::PAYTABS)['cart_id'], 'respMessage' => 'Authorised', 'respStatus' => 'A', 'tranRef' => 'TST1'];
        $form['signature'] = hash_hmac('sha256', http_build_query($form), self::PAYTABS_KEY);

        return $this->call('POST', $this->theOneRequest(self::PAYTABS)['return'], $form, [], [], ['CONTENT_TYPE' => 'application/x-www-form-urlencoded'], http_build_query($form));
    }

    /** @return array<string, mixed> what PayTabs answers to payment/query, printed as its documentation prints it: amounts are strings */
    private function whatPaytabsSaysOfThePayment(): array
    {
        $asked = $this->theOneRequest(self::PAYTABS);
        $took = $this->whatTheGatewayTook(self::PAYTABS);

        return [
            'tran_ref' => 'TST1', 'tran_type' => 'Sale', 'cart_id' => $asked['cart_id'], 'cart_description' => 'products',
            'cart_currency' => $asked['cart_currency'], 'cart_amount' => $took, 'tran_currency' => $asked['cart_currency'], 'tran_total' => $took,
            'payment_result' => ['response_status' => 'A', 'response_code' => '831000', 'response_message' => 'Authorised'],
        ];
    }

    /** @return array<string, mixed> what MyFatoorah answers when it is asked for the payment, printed as its documentation prints it: amounts are strings */
    private function whatMyFatoorahSaysOfThePayment(): array
    {
        $order = $this->theOneRequest(self::MYFATOORAH)['Order'];
        $took = $this->whatTheGatewayTook(self::MYFATOORAH);

        return ['IsSuccess' => true, 'Message' => '', 'ValidationErrors' => null, 'Data' => [
            'Invoice' => ['Id' => 'INV-1', 'Status' => 'PAID', 'Reference' => '2026000001', 'ExternalIdentifier' => $order['ExternalIdentifier'], 'UserDefinedField' => null],
            'Transaction' => [
                'Id' => 'TXN-1', 'Status' => 'SUCCESS', 'PaymentMethod' => 'KNET', 'PaymentId' => 'PAY-1', 'ReferenceId' => 'REF-1', 'TrackId' => 'TRK-1',
                'AuthorizationId' => 'AUTH-1', 'Error' => ['Code' => '', 'Message' => '', 'ResponseCode' => '00'],
            ],
            'Amount' => [
                'BaseCurrency' => $order['Currency'], 'ValueInBaseCurrency' => $took, 'DisplayCurrency' => $order['Currency'], 'ValueInDisplayCurrency' => $took,
                'PayCurrency' => $order['Currency'], 'ValueInPayCurrency' => $took, 'ServiceCharge' => '0.00', 'ReceivableAmount' => $took,
            ],
        ]];
    }
}
