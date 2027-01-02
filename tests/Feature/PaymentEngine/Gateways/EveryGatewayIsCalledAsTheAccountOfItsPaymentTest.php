<?php

namespace Tests\Feature\PaymentEngine\Gateways;

use App\Http\Controllers\Payment_Methods\PaytmController;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Models\PaymentFollowUp;
use App\Models\PaymentGatewayAccount;
use App\Models\PaymentRequest;
use App\Services\Payments\FollowsUpPayments;
use App\Services\Payments\GatewayAccountRegistry;
use App\Services\Payments\GatewayAccountSecrets;
use App\Services\Payments\GatewayConfirmations;
use App\Services\Payments\GatewayReferencesOfAPayment;
use App\Services\Payments\GatewaysThatCanBeAsked;
use App\Services\Payments\PaymentAccountBinding;
use App\Services\Payments\PaymentFollowUps;
use Illuminate\Http\Client\Request as SentRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Razorpay\Api\Api;
use RuntimeException;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Tests\Support\BuildsCompanyGatewayAccounts;
use Tests\TestCase;

/**
 * Three merchants at one gateway: the shop's own settings, a company in Kuwait and a company in the Emirates. Whatever is sent about a payment carries the
 * credentials of the merchant that payment was started with, and not a letter of another's, from its start to the last question about it.
 *
 * Every credential here begins with the name of its merchant, so what was sent says whose it is.
 */
class EveryGatewayIsCalledAsTheAccountOfItsPaymentTest extends TestCase
{
    use BuildsCompanyGatewayAccounts;

    private const SHOP = 'shop';
    private const KUWAIT = 'kuwait';
    private const EMIRATES = 'emirate';
    private const PAGE = 'https://gateway.example.test/page';
    private const COUNTRY_OF = [self::KUWAIT => 'KW', self::EMIRATES => 'AE'];

    /** @var list<string> everything that left the shop, readable */
    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildWalletTopUpWorld();
        $this->installTheTopUpRegister();
        $this->installTheConfirmationRegister();
        $this->installTheCompanyAndAccountTables();
        $this->turnCompanyAccountsOn();
        config(['gcc.storefronts.payment_accounts.gateways' => [...$this->shippedGatewayList, ...array_keys(self::gateways())]]);
        $this->forgetWhatWasRemembered();
        $this->withoutMiddleware([
            Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);
        $this->everyProviderAnswersHere();
    }

    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(null);
        $this->dropTheCompanyAndAccountTables();

        parent::tearDown();
    }

    /** @return array<string, array{string, string, string}> gateway, a currency it takes, where a payment is started */
    public static function gateways(): array
    {
        return [
            'stripe' => ['stripe', 'SAR', 'stripe/token'],
            'paypal' => ['paypal', 'USD', 'paypal/pay'],
            'paystack' => ['paystack', 'NGN', 'paystack/pay'],
            'flutterwave' => ['flutterwave', 'NGN', 'flutterwave-v3/pay'],
            'razor_pay' => ['razor_pay', 'INR', 'razor-pay/create-order'],
            'paytabs' => ['paytabs', 'SAR', 'paytabs/pay'],
            'ssl_commerz' => ['ssl_commerz', 'BDT', 'sslcommerz/pay'],
            'bkash' => ['bkash', 'BDT', 'bkash/make-payment'],
            'paytm' => ['paytm', 'INR', 'paytm/pay'],
            'liqpay' => ['liqpay', 'UAH', 'liqpay/pay'],
            'mercadopago' => ['mercadopago', 'BRL', 'mercadopago/pay'],
            'senang_pay' => ['senang_pay', 'MYR', 'senang-pay/pay'],
        ];
    }

    #[DataProvider('gateways')]
    public function test_the_gateway_has_accounts_of_the_companies_only_where_the_owner_lists_it(string $gateway): void
    {
        $this->assertTrue(app(GatewayAccountRegistry::class)->covers(gateway: $gateway));

        $this->assertNotContains($gateway, $this->shippedGatewayList);
    }

    #[DataProvider('gateways')]
    public function test_a_payment_is_started_and_asked_about_as_the_merchant_it_was_stamped_with(string $gateway, string $currency, string $start): void
    {
        $this->theMerchantsOf($gateway);

        foreach ([self::KUWAIT, self::SHOP, self::EMIRATES] as $merchant) {
            $payment = $this->aPaymentOf($merchant, $gateway, $currency);
            $this->assertSame($merchant !== self::SHOP, app(PaymentAccountBinding::class)->of($payment)?->accountId !== null);

            $this->sent = [];
            $page = $this->starts($payment, $start);
            $this->assertOnlyThisMerchantSpoke($merchant, [...$this->sent, $this->readable((string) $page->getContent())], "{$gateway} is started");

            if ($gateway !== 'senang_pay') {
                $this->sent = [];
                GatewaysThatCanBeAsked::named($gateway)->whatBecameOf($this->withAReference($payment));
                $this->assertOnlyThisMerchantSpoke($merchant, $this->sent, "{$gateway} is asked");
            }
        }
    }

    /** A worker keeps one copy of what asks, and what it learnt of one merchant is not told to the next. */
    #[DataProvider('gateways')]
    public function test_one_worker_asks_about_the_payments_of_three_merchants_in_turn(string $gateway, string $currency): void
    {
        if ($gateway === 'senang_pay') {
            $this->assertNull(GatewaysThatCanBeAsked::named($gateway), 'senangPay cannot be asked');

            return;
        }
        $this->theMerchantsOf($gateway);
        $worker = GatewaysThatCanBeAsked::named($gateway);
        $payments = [];
        foreach ([self::SHOP, self::KUWAIT, self::EMIRATES] as $merchant) {
            $payments[$merchant] = $this->withAReference($this->aPaymentOf($merchant, $gateway, $currency));
        }

        foreach ([self::KUWAIT, self::EMIRATES, self::SHOP, self::EMIRATES, self::KUWAIT, self::KUWAIT, self::SHOP] as $merchant) {
            $this->sent = [];
            $worker->whatBecameOf($payments[$merchant]);
            $this->assertOnlyThisMerchantSpoke($merchant, $this->sent, "{$gateway} is asked in turn");
        }
    }

    /** The settings of the shop are another merchant's, so they never stand in for an account that lost a key. */
    #[DataProvider('gateways')]
    public function test_nothing_is_sent_for_an_account_that_cannot_be_used(string $gateway, string $currency, string $start): void
    {
        $accounts = $this->theMerchantsOf($gateway);
        $payment = $this->aPaymentOf(self::KUWAIT, $gateway, $currency);
        $this->withAReference($payment);
        app(GatewayAccountSecrets::class)->put(account: $accounts[self::KUWAIT], secrets: [], clear: [GatewayAccountSecrets::neededForAPayment($gateway)[0]]);
        $this->forgetWhatWasRemembered();
        $this->sent = [];

        $page = $this->starts($payment, $start);
        $asked = GatewaysThatCanBeAsked::named($gateway)?->whatBecameOf($payment->refresh());

        $this->assertLessThan(500, $page->getStatusCode());
        $this->assertStringNotContainsString(self::SHOP . '-', $this->readable((string) $page->getContent()));
        $this->assertSame([], $this->sent);
        $this->assertNotFalse($asked?->isUnknown());
        $this->assertSame(0, (int) $payment->refresh()->is_paid);

        $accounts[self::KUWAIT]->delete();
        $this->forgetWhatWasRemembered();
        $this->starts($payment, $start)->assertNotFound();
        GatewaysThatCanBeAsked::named($gateway)?->whatBecameOf($payment);
        $this->assertSame([], $this->sent, 'nor for one that is gone');
    }

    /** A row whose mode is a word nobody knows is an unusable gateway, and still no reason for a page of the shop to break. */
    #[DataProvider('gateways')]
    public function test_the_controller_is_made_whatever_the_settings_of_the_shop_hold(string $gateway): void
    {
        $class = GatewaysThatCanBeAsked::ALL[$gateway] ?? \App\Http\Controllers\Payment_Methods\SenangPayController::class;
        $this->assertInstanceOf($class, app($class), 'with no row at all');

        foreach ([['mode' => 'sideways', 'test_values' => '{}'], ['mode' => 'test', 'test_values' => null], ['mode' => 'test', 'test_values' => '{}']] as $row) {
            DB::table('addon_settings')->updateOrInsert(['id' => 'odd'], $row + ['key_name' => $gateway, 'settings_type' => 'payment_config', 'is_active' => 1]);
            $this->assertInstanceOf($class, app($class));
        }
    }

    /** @return array<string, array{string, string}> the gateways that sign what they send back, and a currency of each */
    public static function gatewaysThatSign(): array
    {
        return array_map(static fn (array $gateway): array => [$gateway[0], $gateway[1]], array_intersect_key(
            self::gateways(),
            array_flip(['senang_pay', 'liqpay', 'paytm', 'ssl_commerz', 'paytabs']),
        ));
    }

    /** Forged by whoever holds a merchant account of their own at the same provider, and true for that account. */
    #[DataProvider('gatewaysThatSign')]
    public function test_a_return_signed_by_another_merchant_settles_nothing_and_one_of_its_own_does(string $gateway, string $currency): void
    {
        $this->theMerchantsOf($gateway);

        foreach ([self::KUWAIT => [self::SHOP, self::EMIRATES], self::SHOP => [self::KUWAIT, self::EMIRATES]] as $merchant => $others) {
            $payment = $this->aPaymentOf($merchant, $gateway, $currency);
            foreach ($others as $forger) {
                $this->sent = [];
                $this->comesBackSigned($payment, $gateway, $currency, as: $forger);
                $this->assertSame([], $this->sent, 'and the gateway is not so much as asked');
                $this->assertSame(0, (int) $payment->refresh()->is_paid, "{$forger} settled a payment of {$merchant}");
            }
            foreach (range(1, 3) as $time) {
                $this->comesBackSigned($payment, $gateway, $currency, as: $merchant);
            }
            $this->assertSame(1, (int) $payment->refresh()->is_paid, "{$merchant} said it took the money");
            $this->assertSame(1, DB::table(GatewayConfirmations::TABLE)->where('payment_request_id', $payment->id)->count(), 'and is heard once');
        }
    }

    public function test_money_that_cannot_be_settled_because_another_merchant_has_its_number_stands_before_a_person(): void
    {
        (require database_path('migrations/2027_04_02_100000_create_payment_follow_ups_table.php'))->up();
        $this->theMerchantsOf('paytabs');
        $first = $this->aPaymentOf(self::KUWAIT, 'paytabs', 'SAR');
        $second = $this->aPaymentOf(self::EMIRATES, 'paytabs', 'SAR');

        foreach ([self::KUWAIT => $first, self::EMIRATES => $second] as $merchant => $payment) {
            $this->withAReference($payment);
            $this->comesBackSigned($payment, 'paytabs', 'SAR', as: $merchant, number: 'TST-OF-BOTH');
        }
        $this->assertSame([1, 0], [(int) $first->refresh()->is_paid, (int) $second->refresh()->is_paid]);

        $this->travel(20)->minutes();
        app(FollowsUpPayments::class)->run();

        $case = PaymentFollowUp::query()->where('payment_id', $second->id)->sole();
        $this->assertSame([PaymentFollowUp::UNBUILT, PaymentFollowUps::TAKEN_AND_NOT_CONFIRMED], [$case->state, $case->reason]);
    }

    public function test_money_at_a_gateway_that_cannot_be_asked_stands_before_a_person_at_its_return(): void
    {
        (require database_path('migrations/2027_04_02_100000_create_payment_follow_ups_table.php'))->up();
        $this->theMerchantsOf('senang_pay');
        $first = $this->aPaymentOf(self::KUWAIT, 'senang_pay', 'MYR');
        $second = $this->aPaymentOf(self::EMIRATES, 'senang_pay', 'MYR');

        foreach ([self::KUWAIT => $first, self::EMIRATES => $second, self::SHOP => $second] as $merchant => $payment) {
            $this->comesBackSigned($payment, 'senang_pay', 'MYR', as: $merchant, number: '4711');
        }

        $this->assertSame([1, 0], [(int) $first->refresh()->is_paid, (int) $second->refresh()->is_paid]);
        $case = PaymentFollowUp::query()->sole();
        $this->assertSame([$second->id, PaymentFollowUp::UNBUILT, PaymentFollowUps::TAKEN_AND_NOT_CONFIRMED], [$case->payment_id, $case->state, $case->reason]);
        app(FollowsUpPayments::class)->tryAgain(case: $case);
        $this->assertSame(PaymentFollowUp::UNBUILT, $case->refresh()->state, 'it stays until a person has closed it');
    }

    /** @return array<string, PaymentGatewayAccount> */
    private function theMerchantsOf(string $gateway): array
    {
        DB::table('addon_settings')->insert([
            'id' => 'the-shops-own', 'key_name' => $gateway, 'settings_type' => 'payment_config', 'mode' => 'test', 'is_active' => 1,
            'test_values' => json_encode($this->credentialsOf(self::SHOP, $gateway)),
        ]);
        $accounts = [];
        foreach (self::COUNTRY_OF as $merchant => $country) {
            $accounts[$merchant] = $this->anAccountFor(
                country: $country,
                secrets: $this->credentialsOf($merchant, $gateway),
                gateway: $gateway,
                company: (int) $this->aCompanyIn($country)->id,
            );
        }

        return $accounts;
    }

    /** @return array<string, string> */
    private function credentialsOf(string $merchant, string $gateway): array
    {
        $credentials = [];
        foreach (GatewayAccountSecrets::fieldsOf($gateway) as $name) {
            $credentials[$name] = match ($name) {
                'base_url' => "https://{$merchant}-host.example.test",
                'supported_country' => 'brasil',
                'merchant_key' => str_pad("{$merchant}-key", 16, 'k'),
                default => "{$merchant}-{$name}",
            };
        }

        return $credentials;
    }

    private function aPaymentOf(string $merchant, string $gateway, string $currency): PaymentRequest
    {
        $this->aCurrency(code: $currency, rate: 1);
        $row = $this->aPaymentStartedIn(country: self::COUNTRY_OF[$merchant] ?? 'SA', currency: $currency, amount: 100, gateway: $gateway);
        DB::table('payment_requests')->where('id', $row->id)->update([
            'payer_information' => json_encode(['name' => 'Noura', 'email' => 'noura@example.test', 'phone' => '+96650000001', 'address' => '']),
            'success_hook' => 'no_hook_of_the_test', 'failure_hook' => 'no_hook_of_the_test',
        ]);

        return PaymentRequest::query()->findOrFail($row->id);
    }

    private function withAReference(PaymentRequest $payment): PaymentRequest
    {
        GatewayReferencesOfAPayment::keep(payment: $payment, reference: 'ORDER1');

        return $payment->refresh();
    }

    private function starts(PaymentRequest $payment, string $start): TestResponse
    {
        return $start === 'razor-pay/create-order'
            ? $this->post('/payment/' . $start, ['payment_request_id' => $payment->id])
            : $this->get('/payment/' . $start . '?payment_id=' . $payment->id);
    }

    /** @param list<string> $said */
    private function assertOnlyThisMerchantSpoke(string $merchant, array $said, string $when): void
    {
        $said = implode("\n", $said);
        $this->assertStringContainsString($merchant . '-', $said, "{$when} without the credentials of {$merchant}");
        foreach (array_diff([self::SHOP, self::KUWAIT, self::EMIRATES], [$merchant]) as $other) {
            $this->assertStringNotContainsString($other . '-', $said, "{$when} for {$merchant} with something of {$other}");
        }
    }

    /** Whatever is written in base64 is read as well, because a name and a password go to a provider like that. */
    private function readable(string $text): string
    {
        preg_match_all('#[A-Za-z0-9+/]{16,}={0,2}#', $text, $coded);

        return $text . "\n" . implode("\n", array_map(static fn (string $one): string => (string) base64_decode($one), $coded[0]));
    }

    private function everyProviderAnswersHere(): void
    {
        Http::fake(function (SentRequest $request): mixed {
            $said = $this->readable($request->url() . "\n" . json_encode($request->headers(), JSON_UNESCAPED_SLASHES) . "\n" . urldecode($request->body()));
            $this->sent[] = $said;
            $speaks = preg_match('/(shop|kuwait|emirate)-/', $said, $who) === 1 ? $who[1] : 'nobody';
            $order = preg_match('/"orderId":"([^"]+)"/', $request->body(), $named) === 1 ? $named[1] : '';

            return Http::response($this->paidAnswers + [
                // What a provider lets a merchant in with is that merchant's.
                'access_token' => "{$speaks}-let-in", 'id_token' => "{$speaks}-let-in",
                'id' => 'ORDER1', 'links' => [['rel' => 'approve', 'href' => self::PAGE]],
                'paymentID' => 'TR1', 'bkashURL' => self::PAGE, 'GatewayPageURL' => self::PAGE, 'redirect_url' => self::PAGE, 'tran_ref' => 'TST1',
                'data' => ['link' => self::PAGE, 'authorization_url' => self::PAGE],
            ] + ['body' => ['orderId' => $order, 'txnId' => 'TX-' . md5($order), 'txnAmount' => '100.00', 'resultInfo' => ['resultStatus' => 'TXN_SUCCESS']]]);
        });
        ApiRequestor::setHttpClient(new class (function (array $headers): void { $this->sent[] = implode("\n", $headers); }) implements ClientInterface {
            public function __construct(private readonly \Closure $hear)
            {
            }

            public function request($method, $absUrl, $headers, $params, $hasFile): array
            {
                ($this->hear)($headers);

                return [json_encode(['id' => 'cs_of_the_test', 'object' => 'checkout.session']), 200, []];
            }
        });
        // RazorPay's own client does its own talking, so what it is made with is what is looked at, and it goes no further.
        $this->app->bind(Api::class, function ($app, array $made): never {
            $this->sent[] = implode("\n", $made);

            throw new RuntimeException('no call leaves a test');
        });
    }

    /** @var array<string, mixed> what a provider says of a payment it took the money of */
    private array $paidAnswers = [];

    private function comesBackSigned(PaymentRequest $payment, string $gateway, string $currency, string $as, ?string $number = null): void
    {
        $keys = $this->credentialsOf($as, $gateway);
        $transaction = $number ?? (string) crc32($payment->id);
        $this->paidAnswers = [
            'tran_type' => 'Sale', 'cart_id' => $payment->id, 'cart_currency' => $currency, 'cart_amount' => '100.00', 'tran_currency' => $currency,
            'tran_total' => '100.00', 'payment_result' => ['response_status' => 'A'],
            'status' => 'VALID', 'tran_id' => $transaction, 'currency_amount' => '100.00', 'currency_type' => $currency, 'value_a' => $payment->id,
        ];

        match ($gateway) {
            'senang_pay' => $this->get('/payment/senang-pay/callback?' . http_build_query($this->signedBySenangPay($payment, $keys['secret_key'], $transaction))),
            'liqpay' => $this->post('/payment/liqpay/callback?payment_id=' . $payment->id, $this->signedByLiqPay($payment, $currency, $keys['private_key'])),
            'paytm' => $this->post('/payment/paytm/response?payment_id=' . $payment->id, $this->signedByPaytm($payment, $keys['merchant_key'])),
            'ssl_commerz' => $this->post('/payment/sslcommerz/success?payment_id=' . $payment->id, $this->signedBySslCommerz($payment, $keys['store_password'], $transaction)),
            'paytabs' => $this->post('/payment/paytabs/callback?payment_id=' . $payment->id, $this->signedByPayTabs($payment, $keys['server_key'], $number)),
        };
    }

    /** @return array<string, string> */
    private function signedBySenangPay(PaymentRequest $payment, string $key, string $transaction): array
    {
        $return = ['status_id' => '1', 'order_id' => $payment->id, 'transaction_id' => $transaction, 'msg' => 'Payment_was_successful'];

        return $return + ['hash' => hash_hmac('sha256', $key . implode('', $return), $key)];
    }

    /** @return array<string, string> */
    private function signedByLiqPay(PaymentRequest $payment, string $currency, string $key): array
    {
        $data = base64_encode((string) json_encode([
            'status' => 'success', 'order_id' => $payment->id, 'payment_id' => crc32($payment->id), 'amount' => 100, 'currency' => $currency,
        ]));

        return ['data' => $data, 'signature' => base64_encode(sha1($key . $data . $key, true))];
    }

    /** @return array<string, string> */
    private function signedByPaytm(PaymentRequest $payment, string $key): array
    {
        $fields = ['ORDERID' => $payment->id . '-abcdefgh', 'TXNID' => 'TX1', 'STATUS' => 'TXN_SUCCESS'];

        return $fields + ['CHECKSUMHASH' => app(PaytmController::class)->getChecksumFromArray($fields, $key)];
    }

    /** @return array<string, string> */
    private function signedBySslCommerz(PaymentRequest $payment, string $password, string $transaction): array
    {
        $fields = ['status' => 'VALID', 'tran_id' => $transaction, 'val_id' => 'V1', 'value_a' => $payment->id];
        $signed = $fields + ['store_passwd' => md5($password)];
        ksort($signed);
        $pairs = array_map(static fn (string $name, string $value): string => "{$name}={$value}", array_keys($signed), $signed);

        return $fields + ['verify_key' => implode(',', array_keys($fields)), 'verify_sign' => md5(implode('&', $pairs))];
    }

    /** @return array<string, string> */
    private function signedByPayTabs(PaymentRequest $payment, string $key, ?string $number): array
    {
        $fields = ['cartId' => $payment->id, 'respStatus' => 'A', 'tranRef' => 'TST1'];
        ksort($fields);
        $this->paidAnswers['tran_ref'] = $number ?? 'T' . crc32($payment->id);

        return $fields + ['signature' => hash_hmac('sha256', http_build_query($fields), $key)];
    }
}
