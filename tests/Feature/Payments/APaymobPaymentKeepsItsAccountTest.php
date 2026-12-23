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
use App\Services\Payments\GatewayConfirmations;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsCompanyGatewayAccounts;
use Tests\TestCase;

/**
 * D2-07: 'An attempt keeps its account after the account is edited or disabled; verification, settlement and refund use that account', for Paymob.
 *
 * A customer is at Paymob with a payment of the Kuwaiti company's account. Meanwhile an operator works on the accounts with the shipped command: the
 * account is renamed, its merchant's keys are issued anew, another account takes the payments that start from now on, and this one is disabled. The
 * payment is still that account's. Paymob signs the return with that merchant's secret, is asked about it with that merchant's key, and it settles.
 *
 * Which account asked is read off the wire: the Authorization header of every call Paymob got, held against the account's key as two digests, so that a
 * failure prints no key.
 *
 * REFUND is a verb Paymob does not have here: no code of this repository asks Paymob to give money back, so there is no such call to draw on a wrong
 * account. An order paid through it is refunded by the shop itself, into the wallet or by hand. The gateway that is asked for refunds is MyFatoorah,
 * which reads the same stamp for them (App\Services\MyFatoorah\AccountThatTookThePayment).
 */
class APaymobPaymentKeepsItsAccountTest extends TestCase
{
    use BuildsCompanyGatewayAccounts;

    private const PLATFORM_HMAC = 'the-platform-signing-secret';

    private const ANOTHER_ACCOUNTS_HMAC = 'kuwait-live-signing-secret';

    private const ANOTHER_ACCOUNTS_KEY = 'kuwait-live-secret-key';

    private const TRANSACTION = '4455667';

    private const OPENING_BALANCE = 10.0;

    /** What the operator does while the customer is at Paymob, as the methods below that do it. */
    private const EVERYTHING = ['theAccountIsRenamed', 'itsMerchantIsIssuedNewKeys', 'anotherAccountTakesNewPayments', 'theAccountIsDisabled'];

    /** The account the payment is started through, and the keys its merchant holds at Paymob now. */
    private PaymentGatewayAccount $account;

    private string $secretKey = 'kuwait-test-secret-key';

    private string $hmac = 'kuwait-test-signing-secret';

    /** The same company's other account, registered and not in use until an operator makes it the active one. */
    private PaymentGatewayAccount $anotherAccount;

    private int $customer;

    /** The payment Paymob took the money for. It knows no transaction of any other. */
    private string $paidFor = '';

    private bool $paymobNamesThePayment = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildWalletTopUpWorld();
        $this->installTheTopUpRegister();
        $this->installTheConfirmationRegister();
        $this->installTheCompanyAndAccountTables();
        $this->thePlatformPaymobRow(hmac: self::PLATFORM_HMAC);
        $this->aCurrency(code: 'KWD', rate: 0.307);
        $this->turnCompanyAccountsOn();
        config(['gcc.storefronts.payment_accounts.confirm_returns' => true]);
        $this->customer = $this->aCustomer(balance: self::OPENING_BALANCE);
        $this->withoutMiddleware([
            Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);
        Event::fake([AddFundToWalletEvent::class]);
        $this->paymobIsAtTheOtherEnd();

        $company = (int) $this->aCompanyIn('KW')->id;
        $theRest = ['public_key' => 'kuwait-public-key', 'integration_id' => '2222'];
        $this->account = $this->anAccountFor(country: 'KW', secrets: ['secret_key' => $this->secretKey, 'hmac' => $this->hmac] + $theRest, company: $company);
        $this->anotherAccount = $this->anAccountFor(
            country: 'KW',
            secrets: ['secret_key' => self::ANOTHER_ACCOUNTS_KEY, 'hmac' => self::ANOTHER_ACCOUNTS_HMAC] + $theRest,
            environment: 'live',
            active: false,
            company: $company,
        );
    }

    protected function tearDown(): void
    {
        $this->dropTheCompanyAndAccountTables();

        parent::tearDown();
    }

    /** @return array<string, array{list<string>}> */
    public static function whatHappensToTheAccount(): array
    {
        return [
            'it is renamed' => [['theAccountIsRenamed']],
            'the keys of its merchant are issued anew' => [['itsMerchantIsIssuedNewKeys']],
            'another account takes the payments that start now' => [['anotherAccountTakesNewPayments']],
            'it is disabled' => [['theAccountIsDisabled']],
            'all of it' => [self::EVERYTHING],
        ];
    }

    /** @param list<string> $steps */
    #[DataProvider('whatHappensToTheAccount')]
    public function test_a_return_is_verified_and_settled_through_the_account_the_payment_was_started_with(array $steps): void
    {
        $payment = $this->aPaymentAtPaymob();
        $stamp = $this->theRecordOf($payment);

        array_map(fn (string $step) => $this->{$step}(), $steps);

        $this->assertEquals($stamp, $this->theRecordOf($payment), 'what the payment was stamped with was rewritten');

        foreach ([self::ANOTHER_ACCOUNTS_HMAC, self::PLATFORM_HMAC] as $theSecretOfAnother) {
            $this->openTheReturn(signedWith: $theSecretOfAnother)->assertRedirectContains(route('payment-fail'));
        }
        $this->assertSame([], $this->whoAskedAbout(self::TRANSACTION), 'a return that is not this account\'s was taken to Paymob');
        $this->assertNothingIsSettled();

        $this->openTheReturn(signedWith: $this->hmac)->assertRedirectContains(route('payment-success'));

        $this->assertSame([$this->digestOf($this->secretKey)], $this->whoAskedAbout(self::TRANSACTION), 'Paymob was not asked with the key of the account that took the payment');
        $this->assertOnlySettled($payment);
    }

    /** Where Paymob's answer names no payment it is asked once more, by our own reference, and that question is the same account's. */
    public function test_the_second_question_about_an_unnamed_payment_is_asked_through_the_same_account(): void
    {
        $this->paymobNamesThePayment = false;
        $payment = $this->aPaymentAtPaymob();

        array_map(fn (string $step) => $this->{$step}(), self::EVERYTHING);
        $this->openTheReturn(signedWith: $this->hmac)->assertRedirectContains(route('payment-success'));

        $this->assertSame([$this->digestOf($this->secretKey)], $this->whoAskedAbout(self::TRANSACTION));
        $this->assertSame([$this->digestOf($this->secretKey)], $this->whoAskedAbout($payment->id));
        $this->assertOnlySettled($payment);
    }

    /** A customer who never comes back leaves the payment to the sweep, which asks about each payment with the key of that payment's own account. */
    public function test_the_sweep_asks_about_each_payment_through_the_account_it_was_started_with(): void
    {
        config(['gcc.payments.recovery_sweep.enabled' => true]);
        $payment = $this->aPaymentAtPaymob();

        array_map(fn (string $step) => $this->{$step}(), self::EVERYTHING);
        $startedSince = $this->aKuwaitiTopUp();
        $this->travel(20)->minutes();
        $this->artisan('payments:sweep-unsettled')->assertSuccessful();

        $this->assertSame([$this->digestOf($this->secretKey)], $this->whoAskedAbout($payment->id));
        $this->assertSame([$this->digestOf(self::ANOTHER_ACCOUNTS_KEY)], $this->whoAskedAbout($startedSince->id));
        $this->assertOnlySettled($payment);
    }

    // ---------------------------------------------------------------- what the operator does

    private function theAccountIsRenamed(): void
    {
        $this->theOperatorChanges(environment: 'test', options: ['--label' => 'Kuwait, the old terminal']);

        $this->assertSame('Kuwait, the old terminal', $this->account->refresh()->label);
    }

    /** Paymob issues the same merchant new keys, and the old ones open nothing there any more. */
    private function itsMerchantIsIssuedNewKeys(): void
    {
        $this->secretKey = 'kuwait-test-secret-key-issued-anew';
        $this->hmac = 'kuwait-test-signing-secret-issued-anew';

        $this->theOperatorChanges(
            environment: 'test',
            options: ['--secrets' => 'secret_key,hmac', '--merchant' => 'same'],
            typed: ['secret_key' => $this->secretKey, 'hmac' => $this->hmac],
        );
    }

    /** The gateway goes live, and with it the company's live account. */
    private function anotherAccountTakesNewPayments(): void
    {
        $this->thePlatformPaymobRow(hmac: self::PLATFORM_HMAC, mode: 'live');
        $this->theOperatorChanges(environment: 'live', options: ['--activate' => true]);

        $this->assertSame((int) $this->anotherAccount->id, $this->theRecordOf($this->aKuwaitiTopUp())?->accountId, 'a payment that starts now is meant to be the other account\'s');
    }

    private function theAccountIsDisabled(): void
    {
        $this->theOperatorChanges(environment: 'test', options: ['--deactivate' => true]);

        $this->assertNotSame((int) $this->account->id, $this->theRecordOf($this->aKuwaitiTopUp())?->accountId, 'a disabled account is meant to take no new payment');
    }

    /**
     * @param array<string, string|bool> $options
     * @param array<string, string> $typed what is typed at the hidden prompts, by the name of the credential
     */
    private function theOperatorChanges(string $environment, array $options, array $typed = []): void
    {
        $command = $this->artisan('gcc:payment-account:upsert', ['country' => 'KW', 'gateway' => self::PAYMOB, 'environment' => $environment] + $options);

        foreach ($typed as $name => $value) {
            $command->expectsQuestion($name . ' (hidden; leave empty to keep the stored one)', $value);
        }

        $command->assertSuccessful()->run();
    }

    // ---------------------------------------------------------------- the payment, and Paymob

    /** A top-up of twelve and a half dinars, taken to Paymob's page through the account that is active while it starts. */
    private function aPaymentAtPaymob(): object
    {
        $payment = $this->aKuwaitiTopUp();
        $this->assertSame((int) $this->account->id, $this->theRecordOf($payment)?->accountId);

        $this->get('/payment/paymob/pay?payment_id=' . $payment->id)->assertRedirectContains('unifiedcheckout')->assertSessionHas('payment_id', $payment->id);
        $this->assertSame([$this->digestOf($this->secretKey)], $this->whoAskedAbout('/v1/intention/'), 'the payment was not taken to Paymob with its account\'s key');
        $this->paidFor = $payment->id;

        return $payment;
    }

    private function aKuwaitiTopUp(): object
    {
        $payment = $this->aPaymentStartedIn(country: 'KW', currency: 'KWD', amount: 12.5);
        DB::table('payment_requests')->where('id', $payment->id)->update(['payer_id' => (string) $this->customer, 'attribute' => 'add_fund']);

        return $payment;
    }

    private function openTheReturn(string $signedWith): TestResponse
    {
        return $this->get($this->aSignedReturn(transaction: self::TRANSACTION, amount: 12.5, secret: $signedWith, currency: 'KWD'));
    }

    private function paymobIsAtTheOtherEnd(): void
    {
        Http::fake(fn (Request $request): ?PromiseInterface => match (true) {
            str_ends_with($request->url(), '/v1/intention/') => Http::response(['client_secret' => 'a-client-secret']),
            str_ends_with($request->url(), '/api/acceptance/transactions/' . self::TRANSACTION) => Http::response($this->whatPaymobHolds()),
            str_ends_with($request->url(), '/transaction_inquiry') => $request->data()['merchant_order_id'] === $this->paidFor ? Http::response($this->whatPaymobHolds()) : Http::response(status: 404),
            default => null,
        });
    }

    /** @return array<string, mixed> */
    private function whatPaymobHolds(): array
    {
        $transaction = ['id' => self::TRANSACTION, 'success' => true, 'pending' => false, 'amount_cents' => 1250, 'currency' => 'KWD'];

        return $this->paymobNamesThePayment ? $transaction + ['order' => ['id' => 998877, 'merchant_order_id' => $this->paidFor]] : $transaction;
    }

    /** @return list<string> the digest of what each call about this transaction, payment or address was authorised with */
    private function whoAskedAbout(string $subject): array
    {
        return Http::recorded(static fn (Request $request): bool => str_contains($request->url() . ' ' . ($request->data()['merchant_order_id'] ?? ''), $subject))
            ->map(static fn (array $pair): string => hash('sha256', $pair[0]->header('Authorization')[0] ?? ''))
            ->values()->all();
    }

    private function digestOf(string $secretKey): string
    {
        return hash('sha256', 'Token ' . $secretKey);
    }

    // ---------------------------------------------------------------- what is asserted

    private function assertNothingIsSettled(): void
    {
        $this->assertSame(0, DB::table('payment_requests')->where('is_paid', 1)->count());
        $this->assertSame(0, DB::table(GatewayConfirmations::TABLE)->count());
        $this->assertSame(self::OPENING_BALANCE, $this->walletBalanceOf($this->customer));
    }

    private function assertOnlySettled(object $payment): void
    {
        $this->assertSame([[$payment->id, self::TRANSACTION]], DB::table('payment_requests')->where('is_paid', 1)->get()->map(static fn (object $row): array => [$row->id, $row->transaction_id])->all());
        $this->assertSame([$payment->id], DB::table(GatewayConfirmations::TABLE)->pluck('payment_request_id')->all());
        $this->assertSame(self::OPENING_BALANCE + 12.5, $this->walletBalanceOf($this->customer), 'the customer is credited what was paid, once');
        $this->assertSame(1, DB::table('wallet_transactions')->count());
    }
}
