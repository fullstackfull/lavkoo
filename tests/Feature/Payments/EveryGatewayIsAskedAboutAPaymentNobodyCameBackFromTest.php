<?php

namespace Tests\Feature\Payments;

use App\Models\PaymentFollowUp;
use App\Models\PaymentRequest;
use App\Services\Payments\FollowsUpPayments;
use App\Services\Payments\GatewayReferencesOfAPayment;
use App\Services\Payments\GatewaysThatCanBeAsked;
use App\Services\Payments\SaysWhatBecameOfAPayment;
use Closure;
use Illuminate\Http\Client\Request as SentRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The customer opens a gateway's page, pays, and never comes back. What the gateway knows the attempt by was kept when it was started, so the shop asks
 * with it, and settles the payment on the gateway's own word for it. The gateways that speak through a library of their own, and MTN Cash, are asked in
 * the tests of each.
 */
class EveryGatewayIsAskedAboutAPaymentNobodyCameBackFromTest extends GatewayTopUpTestCase
{
    protected const CURRENCY = 'SAR';

    /** @var list<string> every address that was asked */
    private array $asked = [];

    protected function setUp(): void
    {
        parent::setUp();

        (require database_path('migrations/2027_04_02_100000_create_payment_follow_ups_table.php'))->up();
    }

    /** @return array<string, array{string, string, array<string, string>, string, Closure, string}> gateway, currency, settings, start, what it answers to whom, its own reference */
    public static function gateways(): array
    {
        $at = static fn (SentRequest $request, string $part): bool => str_contains($request->url(), $part);

        return [
            'paypal' => ['paypal', 'SAR', ['client_id' => 'c', 'client_secret' => 's'], 'paypal/pay', static function (SentRequest $request, string $payment, string $reference, string $taken) use ($at): array {
                $order = ['id' => 'ORDER1', 'status' => 'COMPLETED', 'purchase_units' => [[
                    'reference_id' => $payment, 'payments' => ['captures' => [['status' => $taken === '' ? 'PENDING' : 'COMPLETED', 'amount' => ['value' => '100.00', 'currency_code' => 'SAR']]]],
                ]]];

                return match (true) {
                    $at($request, '/v1/oauth2/token') => ['access_token' => 'key'],
                    $request->method() === 'GET' && $at($request, '/v2/checkout/orders/ORDER1') => $order,
                    default => ['id' => 'ORDER1', 'links' => [['rel' => 'approve', 'href' => 'https://gateway.example.test/page']]],
                };
            }, 'ORDER1'],
            'paystack' => ['paystack', 'NGN', ['public_key' => 'p', 'secret_key' => 's', 'merchant_email' => 'm@example.test', 'callback_url' => ''], 'paystack/pay', static fn (SentRequest $request, string $payment, string $reference, string $taken): array => $at($request, '/transaction/verify/' . $reference)
                ? ['data' => ['id' => 'TX1', 'status' => $taken === '' ? 'abandoned' : 'success', 'reference' => $reference, 'amount' => 10000, 'requested_amount' => 10000, 'currency' => 'NGN']]
                : ['data' => ['authorization_url' => 'https://gateway.example.test/page']], 'TX1'],
            'flutterwave' => ['flutterwave', 'NGN', ['secret_key' => 's', 'public_key' => 'p', 'hash' => 'h'], 'flutterwave-v3/pay', static fn (SentRequest $request, string $payment, string $reference, string $taken): array => $at($request, '/v3/transactions/verify_by_reference?tx_ref=' . $reference)
                ? ['data' => ['id' => 'TX1', 'status' => $taken === '' ? 'pending' : 'successful', 'tx_ref' => $reference, 'amount' => 100, 'charged_amount' => 100, 'currency' => 'NGN']]
                : ['data' => ['link' => 'https://gateway.example.test/page']], 'TX1'],
            'paytabs' => ['paytabs', 'SAR', ['profile_id' => '1', 'server_key' => 's', 'base_url' => 'https://secure.paytabs.test'], 'paytabs/pay', static fn (SentRequest $request, string $payment, string $reference, string $taken): array => $at($request, '/payment/query')
                ? ['tran_ref' => $request['tran_ref'], 'tran_type' => 'Sale', 'cart_id' => $payment, 'cart_currency' => 'SAR', 'cart_amount' => '100.00', 'tran_currency' => 'SAR', 'tran_total' => '100.00', 'payment_result' => ['response_status' => $taken === '' ? 'P' : 'A']]
                : ['tran_ref' => 'TST1', 'redirect_url' => 'https://gateway.example.test/page'], 'TST1'],
            'ssl_commerz' => ['ssl_commerz', 'BDT', ['store_id' => 'i', 'store_password' => 'p'], 'sslcommerz/pay', static fn (SentRequest $request, string $payment, string $reference, string $taken): array => match (true) {
                $at($request, 'merchantTransIDvalidationAPI.php?tran_id=' . $reference) => ['APIConnect' => 'DONE', 'element' => $taken === '' ? [['status' => 'PENDING', 'val_id' => '']] : [['status' => 'FAILED', 'val_id' => 'V0'], ['status' => 'VALID', 'val_id' => 'V1']]],
                $at($request, 'validationserverAPI.php?val_id=V1') => ['status' => 'VALID', 'tran_id' => $reference, 'currency_amount' => '100.00', 'currency_type' => 'BDT', 'value_a' => $payment],
                default => ['GatewayPageURL' => 'https://gateway.example.test/page'],
            }, 'the kept one'],
            'bkash' => ['bkash', 'BDT', ['app_key' => 'k', 'app_secret' => 's', 'username' => 'u', 'password' => 'p'], 'bkash/make-payment', static fn (SentRequest $request, string $payment, string $reference, string $taken): array => match (true) {
                $at($request, '/token/grant') => ['id_token' => 'key'],
                $at($request, '/payment/status') => ['statusCode' => '0000', 'transactionStatus' => $taken === '' ? 'Initiated' : 'Completed', 'paymentID' => $request['paymentID'], 'trxID' => 'BLM1', 'amount' => '100', 'currency' => 'BDT', 'merchantInvoice' => $payment . '-abcdefgh'],
                default => ['paymentID' => 'TR1', 'bkashURL' => 'https://gateway.example.test/page'],
            }, 'BLM1'],
            'paytm' => ['paytm', 'INR', ['merchant_key' => '0123456789abcdef', 'merchant_id' => 'M', 'merchant_website_link' => 'W', 'refund_url' => ''], 'paytm/pay', static fn (SentRequest $request, string $payment, string $reference, string $taken): array => [
                'body' => ['orderId' => json_decode($request->body(), true)['body']['orderId'], 'txnId' => 'TX1', 'txnAmount' => '100.00', 'resultInfo' => ['resultStatus' => $taken === '' ? 'PENDING' : 'TXN_SUCCESS']],
            ], 'TX1'],
            'liqpay' => ['liqpay', 'UAH', ['public_key' => 'p', 'private_key' => 's'], 'liqpay/pay', static fn (SentRequest $request, string $payment, string $reference, string $taken): array => [
                'status' => $taken === '' ? 'wait_accept' : 'success', 'order_id' => $payment, 'payment_id' => 77, 'amount' => 100, 'currency' => 'UAH',
            ], '77'],
            'mercadopago' => ['mercadopago', 'BRL', ['public_key' => 'p', 'access_token' => 't', 'supported_country' => 'brasil'], 'mercadopago/pay', static fn (SentRequest $request, string $payment, string $reference, string $taken): array => [
                'results' => [
                    ['id' => 1, 'status' => 'rejected', 'external_reference' => $payment],
                    ['id' => 2, 'status' => $taken === '' ? 'in_process' : 'approved', 'external_reference' => $payment, 'transaction_amount' => 100, 'currency_id' => 'BRL'],
                ],
            ], '2'],
            'paymera' => ['paymera', 'SYP', ['terminal_id' => 'T', 'username' => 'u', 'token' => 't'], 'paymera/pay', static fn (SentRequest $request, string $payment, string $reference, string $taken): array => $at($request, '/api/get-payment-status/PM1')
                ? ['ErrorCode' => 0, 'Data' => ['status' => $taken === '' ? 'P' : 'A', 'rrn' => 'RRN1', 'amount' => 100]]
                : ['ErrorCode' => 0, 'Data' => ['paymentId' => 'PM1', 'url' => 'https://gateway.example.test/page']], 'RRN1'],
            'paymob_accept' => ['paymob_accept', 'SAR', ['api_key' => 'a', 'secret_key' => 's', 'public_key' => 'p', 'integration_id' => '1', 'iframe_id' => '1', 'hmac' => 'h', 'supported_country' => 'KSA'], '', static fn (SentRequest $request, string $payment, string $reference, string $taken): array => [
                'id' => 9, 'success' => $taken !== '', 'pending' => $taken === '', 'amount_cents' => 10000, 'currency' => 'SAR', 'merchant_order_id' => $payment,
            ], '9'],
        ];
    }

    /** @param array<string, string> $settings */
    #[DataProvider('gateways')]
    public function test_a_payment_its_gateway_took_is_settled_without_the_customer(string $gateway, string $currency, array $settings, string $start, Closure $says, string $reference): void
    {
        $payment = $this->aPaymentThatWasStarted($gateway, $currency, $settings, $start, $says, taken: 'yes');

        $this->artisan(FollowsUpPayments::COMMAND)->assertSuccessful();

        $payment->refresh();
        $this->assertSame(1, (int) $payment->is_paid, 'it is settled');
        $this->assertSame($reference === 'the kept one' ? GatewayReferencesOfAPayment::of($payment)[0] : $reference, $payment->transaction_id);
        $this->assertSame(self::OPENING_BALANCE + 100, $this->walletBalanceOf($this->customer));
        $asked = count($this->asked);

        $this->travel(1)->days();
        $this->artisan(FollowsUpPayments::COMMAND)->assertSuccessful();
        $this->assertCount($asked, $this->asked, 'a settled payment is not asked about again');
        $this->assertSame(1, DB::table('wallet_transactions')->count());
    }

    /** @param array<string, string> $settings */
    #[DataProvider('gateways')]
    public function test_a_payment_its_gateway_has_not_taken_is_neither_settled_nor_failed_and_is_asked_about_later(string $gateway, string $currency, array $settings, string $start, Closure $says): void
    {
        $payment = $this->aPaymentThatWasStarted($gateway, $currency, $settings, $start, $says, taken: '');

        $this->artisan(FollowsUpPayments::COMMAND)->assertSuccessful();

        $this->assertSame([0, []], [(int) $payment->refresh()->is_paid, self::$failed]);
        $case = PaymentFollowUp::sole();
        $this->assertSame([PaymentFollowUp::ASKING, 1], [$case->state, $case->times_asked]);
        $this->assertTrue($case->next_ask_at->isFuture());
        $this->assertNotEmpty($this->asked);
    }

    public function test_whoever_answers_for_a_gateway_can_be_asked(): void
    {
        foreach (GatewaysThatCanBeAsked::ALL as $gateway => $class) {
            $this->assertInstanceOf(SaysWhatBecameOfAPayment::class, GatewaysThatCanBeAsked::named($gateway), $class);
        }
        $this->assertNull(GatewaysThatCanBeAsked::named('senang_pay'));
    }

    public function test_every_attempt_of_a_payment_is_kept_and_the_paid_one_is_found_among_them(): void
    {
        [$gateway, $currency, $settings, $start] = self::gateways()['paystack'];
        $first = null;
        $payment = $this->aPaymentThatWasStarted($gateway, $currency, $settings, $start, static function (SentRequest $request) use (&$first): array {
            $isTheFirst = str_contains($request->url(), '/transaction/verify/' . $first);

            return str_contains($request->url(), '/transaction/verify/')
                ? ['data' => ['id' => $isTheFirst ? 'TX1' : 'TX2', 'status' => $isTheFirst ? 'success' : 'abandoned', 'reference' => basename($request->url()), 'amount' => 10000, 'currency' => 'NGN']]
                : ['data' => ['authorization_url' => 'https://gateway.example.test/page']];
        }, taken: 'yes');
        $first = GatewayReferencesOfAPayment::of($payment)[0];
        for ($again = 0; $again < 3; $again++) {
            $this->get('/payment/' . $start . '?payment_id=' . $payment->id);
        }
        $this->assertCount(4, GatewayReferencesOfAPayment::of($payment->refresh()));

        $this->artisan(FollowsUpPayments::COMMAND)->assertSuccessful();

        $this->assertSame('TX1', $payment->refresh()->transaction_id);
    }

    /** @param array<string, string> $settings */
    private function aPaymentThatWasStarted(string $gateway, string $currency, array $settings, string $start, Closure $says, string $taken): PaymentRequest
    {
        $this->theShopSellsIn(currency: $currency);
        DB::table('addon_settings')->insert([
            'id' => 'of-the-test', 'key_name' => $gateway, 'settings_type' => 'payment_config', 'mode' => 'test', 'is_active' => 1, 'test_values' => json_encode($settings),
        ]);
        $payment = $this->aWaitingTopUp(currency: $currency);
        DB::table('payment_requests')->where('id', $payment->id)->update(['payment_method' => $gateway, 'created_at' => now()]);
        Http::fake(function (SentRequest $request) use ($says, $payment, $taken): mixed {
            $this->asked[] = $request->url();

            return Http::response($says($request, $payment->id, GatewayReferencesOfAPayment::of($payment->refresh())[0] ?? '', $taken));
        });
        if ($start !== '') {
            $this->get('/payment/' . $start . '?payment_id=' . $payment->id);
        }
        $this->asked = [];
        $this->travel(16)->minutes();

        return $payment->refresh();
    }
}
