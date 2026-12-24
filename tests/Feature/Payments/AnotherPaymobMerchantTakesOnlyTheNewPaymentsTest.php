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
use App\Models\PaymentGatewayAccount;
use App\Services\Payments\GatewayAccountRegistry;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsCompanyGatewayAccounts;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\Support\ReplacesTheMerchantOfAnAccount;
use Tests\TestCase;

/**
 * D2-07, for Paymob: 'An attempt keeps its account after the account is edited or disabled; verification, settlement and refund use that account', when
 * the edit is that the company goes over to ANOTHER MERCHANT.
 *
 * Two customers are at Paymob with payments of the Kuwaiti company's old merchant. An operator types the keys of a new merchant over the stored ones and
 * says that it is another one, on the panel's page or at the server's prompt. One of the two customers comes back and the other does not. Paymob at the
 * other end is two merchants: each knows the payments that were started with its own key and says of any other that there is none, as Paymob does.
 *
 * REFUND is a verb Paymob does not have here, so there is no call to draw on a wrong account: the shop pays such a refund itself and writes down which
 * account the money was taken through. That half is Tests\Feature\Storefront\ARefundNamesTheMerchantThatWasReplacedTest.
 *
 * Which merchant was asked is read off the wire and compared as a digest of the key, so that a failure prints no key.
 */
class AnotherPaymobMerchantTakesOnlyTheNewPaymentsTest extends TestCase
{
    use BuildsCompanyGatewayAccounts;
    use BuildsStaffScopeWorld;
    use ReplacesTheMerchantOfAnAccount;

    private const OLD = ['secret_key' => 'kuwait-old-merchant-key', 'hmac' => 'kuwait-old-merchant-signs', 'public_key' => 'kuwait-old-public', 'integration_id' => '2222'];

    private const NEW = ['secret_key' => 'kuwait-new-merchant-key', 'hmac' => 'kuwait-new-merchant-signs', 'public_key' => 'kuwait-new-public', 'integration_id' => '3333'];

    private const AMOUNT = 12.5;

    private PaymentGatewayAccount $old;

    private int $customer;

    /** @var array<string, array<string, string>> by the key of a merchant, the transaction each payment started with that key was paid in */
    private array $paidAt = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildWalletTopUpWorld();
        $this->installTheTopUpRegister();
        $this->installTheConfirmationRegister();
        $this->installTheCompanyAndAccountTables();
        $this->buildStaffAdminTables();
        $this->thePlatformPaymobRow();
        $this->aCurrency(code: 'KWD', rate: 0.307);
        $this->turnCompanyAccountsOn();
        config(['gcc.storefronts.payment_accounts.confirm_returns' => true, 'gcc.payments.recovery_sweep.enabled' => true]);
        $this->customer = $this->aCustomer(balance: 0);
        $this->withoutMiddleware([
            Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);
        Event::fake([AddFundToWalletEvent::class]);
        Http::fake($this->paymob(...));

        $this->old = $this->anAccountFor(country: 'KW', secrets: self::OLD, company: (int) $this->aCompanyIn('KW')->id);
    }

    protected function tearDown(): void
    {
        $this->dropTheCompanyAndAccountTables();

        parent::tearDown();
    }

    #[DataProvider('eachDoor')]
    public function test_the_old_merchant_finishes_its_payments_and_the_new_one_takes_the_new(string $door): void
    {
        $returned = $this->aPaymentPaidAt(merchant: self::OLD, transaction: '4455667');
        $swept = $this->aPaymentPaidAt(merchant: self::OLD, transaction: '4455668');

        $answer = $this->theOperatorTypes($door, $this->old, self::NEW, merchant: 'another');

        $this->assertTrue($answer['changed'], $answer['told']);
        $new = app(GatewayAccountRegistry::class)->forStorefront(country: 'KW', gateway: self::PAYMOB, environment: 'test');
        $this->assertNotSame((int) $this->old->id, (int) $new->id);
        $this->assertSame([false, null], [$this->old->refresh()->status, $this->old->in_use], 'the old account takes no new payment');
        $this->assertSame((int) $this->old->id, $this->theRecordOf($returned)?->accountId, 'what a payment was stamped with was rewritten');

        // ---- A payment that starts now is the new merchant's.
        $startedSince = $this->aPaymentPaidAt(merchant: self::NEW, transaction: '9900112');
        $this->assertSame((int) $new->id, $this->theRecordOf($startedSince)?->accountId);

        // ---- The return: a signature of the new merchant opens nothing of the old one's, and the old one's is confirmed with the old key.
        $this->openTheReturn(transaction: '4455667', signedBy: self::NEW)->assertRedirectContains(route('payment-fail'));
        $this->assertSame([], $this->whoAskedAbout('/api/acceptance/transactions/4455667'));
        $this->assertSame([], $this->settled());
        $this->openTheReturn(transaction: '4455667', signedBy: self::OLD)->assertRedirectContains(route('payment-success'));
        $this->assertSame([$this->digestOf(self::OLD)], $this->whoAskedAbout('/api/acceptance/transactions/4455667'));
        $this->assertSame([$returned->id => '4455667'], $this->settled());

        // ---- The sweep: the customer who never came back, and the new merchant's payment beside it, each asked about with its own key.
        $this->travel(20)->minutes();
        $this->artisan('payments:sweep-unsettled')->assertSuccessful();
        $this->assertSame([$this->digestOf(self::OLD)], $this->whoAskedAbout($swept->id));
        $this->assertSame([$this->digestOf(self::NEW)], $this->whoAskedAbout($startedSince->id));
        $this->assertEquals([$returned->id => '4455667', $swept->id => '4455668', $startedSince->id => '9900112'], $this->settled());
        $this->assertSame(3 * self::AMOUNT, $this->walletBalanceOf($this->customer), 'each payment is credited once');
        $this->assertSame(3, DB::table('wallet_transactions')->count());
    }

    // ---------------------------------------------------------------- the payment, and Paymob

    /** @param array<string, string> $merchant whose key it is started with, which is asserted on the wire */
    private function aPaymentPaidAt(array $merchant, string $transaction): object
    {
        $payment = $this->aPaymentStartedIn(country: 'KW', currency: 'KWD', amount: self::AMOUNT);
        DB::table('payment_requests')->where('id', $payment->id)->update(['payer_id' => (string) $this->customer, 'attribute' => 'add_fund']);
        $before = count($this->whoAskedAbout('/v1/intention/'));

        $this->get('/payment/paymob/pay?payment_id=' . $payment->id)->assertRedirectContains('unifiedcheckout');

        $this->assertSame([$this->digestOf($merchant)], array_slice($this->whoAskedAbout('/v1/intention/'), $before));
        $this->paidAt[$merchant['secret_key']][$payment->id] = $transaction;

        return $payment;
    }

    /** @param array<string, string> $signedBy */
    private function openTheReturn(string $transaction, array $signedBy): TestResponse
    {
        $payment = array_search($transaction, array_merge(...array_values($this->paidAt)), true);

        return $this->withSession(['payment_id' => $payment])
            ->get($this->aSignedReturn(transaction: $transaction, amount: self::AMOUNT, secret: $signedBy['hmac'], currency: 'KWD'));
    }

    private function paymob(Request $request): ?PromiseInterface
    {
        $path = (string) parse_url($request->url(), PHP_URL_PATH);

        if ($path === '/v1/intention/') {
            return Http::response(['client_secret' => 'a-client-secret']);
        }

        $itsPayments = $this->paidAt[substr($request->header('Authorization')[0] ?? '', strlen('Token '))] ?? [];
        $payment = match (true) {
            str_starts_with($path, '/api/acceptance/transactions/') => (string) array_search(basename($path), $itsPayments, true),
            str_ends_with($path, '/transaction_inquiry') => (string) $request->data()['merchant_order_id'],
            default => null,
        };

        if ($payment === null) {
            return null;
        }

        return isset($itsPayments[$payment]) ? Http::response([
            'id' => $itsPayments[$payment],
            'success' => true,
            'pending' => false,
            'amount_cents' => (int) (self::AMOUNT * 100),
            'currency' => 'KWD',
            'order' => ['id' => 998877, 'merchant_order_id' => $payment],
        ]) : Http::response(status: 404);
    }

    /** @return list<string> the digest of what each call about this transaction, payment or address was authorised with */
    private function whoAskedAbout(string $subject): array
    {
        return Http::recorded(static fn (Request $request): bool => str_contains($request->url() . ' ' . ($request->data()['merchant_order_id'] ?? ''), $subject))
            ->map(static fn (array $pair): string => hash('sha256', $pair[0]->header('Authorization')[0] ?? ''))
            ->values()->all();
    }

    /** @param array<string, string> $merchant */
    private function digestOf(array $merchant): string
    {
        return hash('sha256', 'Token ' . $merchant['secret_key']);
    }

    /** @return array<string, string> the transaction of every payment that is settled, by the payment */
    private function settled(): array
    {
        return DB::table('payment_requests')->where('is_paid', 1)->pluck('transaction_id', 'id')->all();
    }
}
