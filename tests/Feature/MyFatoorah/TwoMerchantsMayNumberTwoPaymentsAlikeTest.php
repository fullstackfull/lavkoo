<?php

namespace Tests\Feature\MyFatoorah;

use App\Enums\MyFatoorah\AttemptStatus;
use App\Models\MyFatoorahPaymentAttempt;
use App\Models\PaymentGatewayAccount;
use App\Services\MyFatoorah\GatewayAvailability;
use App\Services\MyFatoorah\ReconciliationService;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Database\QueryException;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route as Router;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\MyFatoorahMerchants;

/**
 * A PAYMENT ID AND AN INVOICE ID ARE NUMBERS ONE MERCHANT ACCOUNT GIVES ITS OWN PAYMENTS, AND ANOTHER MAY GIVE THE SAME.
 *
 * So "one payment, one attempt" is asked of one merchant account in one environment, and two payments two merchants numbered alike are two: each
 * keeps its number, is confirmed however its confirmation comes, becomes an order of its own and is refunded at the merchant that took it.
 *
 * Every payment here meets its double: the stand-in numbers each merchant's payments, like its invoices, from one.
 */
class TwoMerchantsMayNumberTwoPaymentsAlikeTest extends SeveralMerchantsTestCase
{
    private const MIGRATION = 'migrations/2027_02_21_143800_number_myfatoorah_payments_per_merchant_account.php';

    /** @return array<string, array{list<string>}> the order the merchants' payments are confirmed in, so that each of them comes second to another */
    public static function whoseComesFirst(): array
    {
        return [
            'the platform\'s, the Saudi company\'s, the Kuwaiti company\'s' => [[self::PLATFORM, self::SAUDI, self::KUWAITI]],
            'the Kuwaiti company\'s, the Saudi company\'s, the platform\'s' => [[self::KUWAITI, self::SAUDI, self::PLATFORM]],
        ];
    }

    #[DataProvider('whoseComesFirst')]
    public function test_each_of_them_is_confirmed_becomes_an_order_of_its_own_and_is_refunded_at_its_own_merchant(array $inThisOrder): void
    {
        $placed = $this->theSamePaymentsAtEveryMerchant(['returned' => 12.25, 'notified' => 3.75, 'swept' => 7.5]);
        $paid = array_map(fn (array $payments): array => array_map($this->theCustomerPays(...), $payments), $placed);
        $this->assertCount(1, array_unique(array_map(json_encode(...), $paid)), 'the three merchants numbered their payments alike');
        $this->myFatoorah->calls();

        foreach ($inThisOrder as $merchant) {
            $this->theCustomerReturns($placed[$merchant]['returned'], $paid[$merchant]['returned'])->assertRedirectContains('payment-success');
        }

        foreach ($inThisOrder as $merchant) {
            $this->notify($merchant, $placed[$merchant]['notified'], $paid[$merchant]['notified'])->assertOk()->assertJsonPath('status', 'settled');
        }

        // The customer who paid and closed the tab: nobody told us the number, so the sweep has to find it and to keep it.
        $this->artisan('myfatoorah:reconcile')->assertSuccessful();
        $this->myFatoorah->calls();

        foreach ($inThisOrder as $merchant) {
            foreach ($placed[$merchant] as $how => $payment) {
                $what = "{$merchant}, {$how}";
                $attempt = $this->attemptOf($payment);
                $this->assertSame(AttemptStatus::Paid, $attempt->statusEnum(), $what);
                $this->assertSame($paid[$merchant][$how], $attempt->payment_id, $what);

                $this->refund($payment, '1.25');
                $this->assertSent([$this->aRefund($merchant, $paid[$merchant][$how], '1.25')], $what);

                // The refund finds its order through the payment's reference, which is of this payment and of no other.
                $this->assertSame([$this->orderOf($payment)], $attempt->refunds()->pluck('order_id')->all(), $what);
            }
        }

        $this->assertSame(9, $this->successHookCalls(), 'each payment was applied once');
        $this->assertCount(9, array_unique(DB::table('orders')->pluck('transaction_ref')->all()), 'and each order carries a reference of its own');
        $this->assertSame([0], array_values(array_unique(app(ReconciliationService::class)->needsAttention())), 'nothing was left for a person');
    }

    /** @return array<string, array{string, string}> whose payment, and the address its notification arrives at */
    public static function whereADeliveryArrives(): array
    {
        return [
            'the platform\'s own' => [self::PLATFORM, self::PLATFORM],
            'the Kuwaiti company\'s at its own address' => [self::KUWAITI, self::KUWAITI],
            'the Kuwaiti company\'s at the platform\'s address' => [self::KUWAITI, self::PLATFORM],
            'the Saudi company\'s at its own address' => [self::SAUDI, self::SAUDI],
        ];
    }

    /**
     * A delivery that does not carry our reference names a payment by its numbers alone, and they are the numbers of the merchant that signed it.
     *
     * Another merchant's payment is settled already, so its attempt holds the very number and this one's does not hold it yet.
     */
    #[DataProvider('whereADeliveryArrives')]
    public function test_a_delivery_without_our_reference_is_about_the_payment_of_the_merchant_that_signed_it(string $merchant, string $address): void
    {
        $placed = $this->theSamePaymentsAtEveryMerchant(['one' => 12.25]);
        $paid = array_map(fn (array $payments): string => $this->theCustomerPays($payments['one']), $placed);

        $another = $merchant === self::PLATFORM ? self::KUWAITI : self::PLATFORM;
        $this->theCustomerReturns($placed[$another]['one'], $paid[$another])->assertRedirectContains('payment-success');
        $this->myFatoorah->calls();

        $answer = $this->notify($merchant, $placed[$merchant]['one'], $paid[$merchant], address: $address, withOurReference: false);

        $answer->assertOk()->assertJsonPath('status', 'settled');
        $this->assertSent([$this->aRead($merchant, '/v3/payments/' . $paid[$merchant])]);
        $this->assertSame([$placed[$another]['one'], $placed[$merchant]['one']], $GLOBALS['myfatoorah_success_calls']);
    }

    /** The sandbox is another merchant than production: a number it gave while the shop was being tried out is no customer's payment. */
    public function test_a_payment_in_production_keeps_a_number_the_sandbox_gave_out_before_it(): void
    {
        $this->myFatoorah->open(host: MyFatoorahMerchants::SANDBOX, key: 'sandbox-key');
        $this->configureGateway(mode: 'test', apiKey: 'sandbox-key', webhookSecret: self::MERCHANTS[self::PLATFORM]['secret']);
        $tried = $this->makePaymentRequest();
        $this->start($tried)->assertRedirectContains('portal.myfatoorah.com');
        $this->theCustomerReturns($tried, $this->theCustomerPays($tried))->assertRedirectContains('payment-success');

        $this->configureGateway(mode: 'live', apiKey: self::MERCHANTS[self::PLATFORM]['key'], webhookSecret: self::MERCHANTS[self::PLATFORM]['secret']);
        // A request of its own builds its controller anew, and with it the settings it reads.
        array_map(static fn (Route $route) => $route->flushController(), Router::getRoutes()->getRoutes());
        $real = $this->makePaymentRequest();
        $this->start($real)->assertRedirectContains('portal.myfatoorah.com');
        $paid = $this->theCustomerPays($real);
        $this->artisan('myfatoorah:reconcile')->assertSuccessful();

        $this->assertSame(['test', 'live'], [$this->attemptOf($tried)->mode, $this->attemptOf($real)->mode]);
        $this->assertSame([$paid, $paid], [$this->attemptOf($tried)->payment_id, $this->attemptOf($real)->payment_id]);
        $this->assertSame([$tried, $real], $GLOBALS['myfatoorah_success_calls']);
        $this->assertNotSame($this->orderOf($tried), $this->orderOf($real));
        $this->assertSame($paid, DB::table('payment_requests')->where('id', $tried)->value('transaction_id'), 'the first is filed under the number itself');
    }

    /** An order is joined to its payment by a text alone, so the text is a number no other payment or invoice has, or a reference of our own. */
    public function test_an_order_is_filed_under_a_number_no_other_payment_or_invoice_has(): void
    {
        $filedUnder = function (): string {
            $payment = $this->makePaymentRequest();
            $this->start($payment)->assertRedirectContains('portal.myfatoorah.com');
            $this->theCustomerReturns($payment, $this->theCustomerPays($payment))->assertRedirectContains('payment-success');
            $reference = $this->referenceOf($payment);

            return str_replace($reference, 'our own reference', DB::table('orders')->where('id', $this->orderOf($payment))->value('transaction_ref'));
        };
        $another = fn (string $invoice): MyFatoorahPaymentAttempt => MyFatoorahPaymentAttempt::create(
            ['invoice_id' => $invoice] + $this->anAttempt(null, mode: 'live'),
        );

        $this->assertSame('PAY-1', $filedUnder());

        $another('PAY-2');
        $this->assertSame('INV-2', $filedUnder());

        $another('PAY-3');
        $another('INV-3');
        $this->assertSame('our own reference', $filedUnder());
    }

    /** One merchant's payment is still one attempt's: the database refuses the second, and takes the number from another merchant or the sandbox. */
    public function test_one_payment_of_one_merchant_is_claimed_by_one_attempt(): void
    {
        $this->anAttemptHolding('PAY-1', account: 0, mode: 'live');
        $this->anAttemptHolding('PAY-1', account: 7, mode: 'live');
        $this->anAttemptHolding('PAY-1', account: 8, mode: 'live');
        $this->anAttemptHolding('PAY-1', account: 0, mode: 'test');
        $this->anAttemptHolding(null, account: 0, mode: 'live');
        $this->anAttemptHolding(null, account: 0, mode: 'live');

        // The last names no account, as the code that is still answering while a deployment runs does not: it is the platform's.
        foreach ([0, 7, null] as $account) {
            try {
                $this->anAttemptHolding('PAY-1', account: $account, mode: 'live');
                $this->fail('one payment was claimed twice of account ' . json_encode($account));
            } catch (QueryException) {
                $this->assertDatabaseCount('myfatoorah_payment_attempts', 6);
            }
        }
    }

    /**
     * On a server the migration has not reached, two merchants' numbers cannot be told apart, so a company's account is not offered and takes no
     * payment. The platform's, whose numbers are then the only ones, goes on as before.
     */
    public function test_before_the_migration_has_run_a_company_takes_no_payment_and_the_platform_takes_its_own(): void
    {
        $this->openTheCompanysAccounts();
        $isOffered = fn (): bool => StorefrontResolver::fromConfig()->context(explicitChoice: 'KW')
            ->serve(static fn (): bool => app(GatewayAvailability::class)->isReady());
        $this->assertTrue($isOffered());

        $this->theMigration()->down();

        $this->assertFalse($isOffered());
        ['one' => $companys] = $this->placedIn('KW', ['one' => 12.25]);
        $this->start($companys)
            ->assertRedirect(route('payment-fail'))
            ->assertSessionHas('error', translate('this_payment_method_is_not_available_for_this_order'));
        $this->assertDatabaseCount('myfatoorah_payment_attempts', 0);
        $this->assertSent([]);

        $platforms = ['returned' => $this->makePaymentRequest(), 'notified' => $this->makePaymentRequest(), 'swept' => $this->makePaymentRequest()];
        foreach ($platforms as $how => $payment) {
            $this->start($payment)->assertRedirectContains('portal.myfatoorah.com');
            $paid[$how] = $this->theCustomerPays($payment);
        }
        $this->theCustomerReturns($platforms['returned'], $paid['returned'])->assertRedirectContains('payment-success');
        $this->notify(self::PLATFORM, $platforms['notified'], $paid['notified'], withOurReference: false)->assertOk()->assertJsonPath('status', 'settled');
        $this->artisan('myfatoorah:reconcile')->assertSuccessful();
        $this->myFatoorah->calls();
        $this->refund($platforms['swept'], '20.50');
        $this->assertSent([$this->aRefund(self::PLATFORM, $paid['swept'], '20.5')]);
        $this->assertSame(array_values($platforms), $GLOBALS['myfatoorah_success_calls']);
    }

    /** It may be run twice, and a run that stopped half way is finished by the next; no attempt loses its number or the key over it. */
    public function test_the_migration_is_finished_by_running_it_again(): void
    {
        $this->theMigration()->down();
        $this->assertFalse(Schema::hasColumn('myfatoorah_payment_attempts', 'gateway_account_id'));
        DB::table('myfatoorah_payment_attempts')->insert($this->anAttempt('PAY-1', mode: 'live'));
        $before = Schema::getIndexListing('myfatoorah_payment_attempts');

        Schema::table('myfatoorah_payment_attempts', static fn ($table) => $table->unsignedBigInteger('gateway_account_id')->default(0));
        $this->theMigration()->up();
        $after = Schema::getIndexListing('myfatoorah_payment_attempts');
        $this->theMigration()->up();

        $this->assertSame($after, Schema::getIndexListing('myfatoorah_payment_attempts'));
        $this->assertSame(['myfatoorah_payment_attempts_payment_id_unique'], array_values(array_diff($before, $after)));
        $this->assertSame(['mf_attempts_one_payment_per_account'], array_values(array_diff($after, $before)));
        $this->assertSame(['PAY-1', 0], array_values((array) DB::table('myfatoorah_payment_attempts')->first(['payment_id', 'gateway_account_id'])));

        $this->theMigration()->down();
        $this->assertEqualsCanonicalizing($before, Schema::getIndexListing('myfatoorah_payment_attempts'));
    }

    /** @return array<string, array{list<array{int, string}>}> the account and the mode of attempts that hold one number */
    public static function whatARollbackWouldLose(): array
    {
        return [
            'an attempt made through a company\'s account' => [[[7, 'live']]],
            'one number held in production and in the sandbox' => [[[0, 'live'], [0, 'test']]],
        ];
    }

    #[DataProvider('whatARollbackWouldLose')]
    public function test_the_migration_is_not_rolled_back_over_what_it_keeps_apart(array $attempts): void
    {
        foreach ($attempts as [$account, $mode]) {
            $this->anAttemptHolding('PAY-1', account: $account, mode: $mode);
        }
        $indexes = Schema::getIndexListing('myfatoorah_payment_attempts');

        try {
            $this->theMigration()->down();
            $this->fail('it was rolled back');
        } catch (RuntimeException $refusal) {
            $this->assertSame(RuntimeException::class, $refusal::class, 'it said no itself, before the database had to');
            $this->assertTrue(Schema::hasColumn('myfatoorah_payment_attempts', 'gateway_account_id'));
            $this->assertSame($indexes, Schema::getIndexListing('myfatoorah_payment_attempts'));
        }
    }

    /**
     * The same payments placed and started at each merchant: the platform's before the companies' accounts are opened, which is how a Saudi payment
     * comes to name none.
     *
     * @param array<string, float> $amounts
     *
     * @return array<string, array<string, string>> by merchant
     */
    private function theSamePaymentsAtEveryMerchant(array $amounts): array
    {
        $placed[self::PLATFORM] = $this->placedIn('SA', $amounts);
        $this->openTheCompanysAccounts();
        $placed[self::SAUDI] = $this->placedIn('SA', $amounts);
        $placed[self::KUWAITI] = $this->placedIn('KW', $amounts);

        foreach (array_merge(...array_map(array_values(...), array_values($placed))) as $payment) {
            $this->start($payment)->assertRedirectContains('portal.myfatoorah.com');
        }

        $accounts = PaymentGatewayAccount::query()->pluck('id', 'storefront_country');
        foreach ([self::PLATFORM => 0, self::SAUDI => $accounts['SA'], self::KUWAITI => $accounts['KW']] as $merchant => $account) {
            foreach ($placed[$merchant] as $payment) {
                $this->assertSame((int) $account, $this->attemptOf($payment)->gateway_account_id, 'an attempt says whose account it was made through');
            }
        }

        return $placed;
    }

    /** A notification signed by the merchant that took this payment, at its own address unless another is named. */
    private function notify(string $merchant, string $payment, string $paid, ?string $address = null, bool $withOurReference = true): TestResponse
    {
        $payload = $this->webhookPayload(
            externalIdentifier: $withOurReference ? $this->referenceOf($payment) : '',
            paymentId: $paid,
            invoiceId: (string) $this->attemptOf($payment)->invoice_id,
            eventReference: "EV-{$merchant}-{$paid}",
        );

        return $this->postJson(
            self::MERCHANTS[$address ?? $merchant]['notify'],
            $payload,
            ['MyFatoorah-Signature' => $this->signatureFor($payload, self::MERCHANTS[$merchant]['secret'])],
        );
    }

    /** The one order this payment became, found the way the platform finds it. */
    private function orderOf(string $payment): int
    {
        $orders = DB::table('orders')
            ->where('transaction_ref', DB::table('payment_requests')->where('id', $payment)->value('transaction_id'))
            ->pluck('id');
        $this->assertCount(1, $orders);

        return (int) $orders->first();
    }

    private function anAttemptHolding(?string $paymentId, ?int $account, string $mode): void
    {
        MyFatoorahPaymentAttempt::create($this->anAttempt($paymentId, mode: $mode) + ($account === null ? [] : ['gateway_account_id' => $account]));
    }

    /** @return array<string, mixed> */
    private function anAttempt(?string $paymentId, string $mode): array
    {
        $payment = $this->makePaymentRequest();

        return [
            'payment_request_id' => $payment,
            'external_identifier' => 'pk-' . $payment,
            'expected_amount' => '10.00',
            'expected_currency' => 'SAR',
            'status' => AttemptStatus::Paid->value,
            'mode' => $mode,
            'payment_id' => $paymentId,
        ];
    }

    private function theMigration(): object
    {
        return require database_path(self::MIGRATION);
    }
}
