<?php

namespace Tests\Feature\MyFatoorah;

use App\Enums\MyFatoorah\AccountRefusal;
use App\Models\MyFatoorahRefund;
use App\Models\PaymentGatewayAccount;
use App\Services\MyFatoorah\ConnectionTester;
use App\Services\MyFatoorah\RefundService;
use App\Services\Payments\GatewayAccountSecrets;
use Carbon\Carbon;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\MyFatoorahMerchants;

/**
 * GCC-21, D2-07, D2-15: A PAYMENT IS STARTED, VERIFIED, LOOKED UP, RECONCILED AND REFUNDED THROUGH THE MERCHANT ACCOUNT OF ITS OWN COMPANY.
 *
 * The platform's merchant, the Saudi company's and the Kuwaiti company's, served by one application (SeveralMerchantsTestCase). Every payment is placed
 * by the production writer inside its own market's storefront (App\Traits\Payment::generate_link) and followed from the link that writer answered: the
 * start route, the customer's return, the notification addresses, `myfatoorah:reconcile` and the operator's refund route.
 *
 * What is asserted is what was on the wire: the host, the key, the currency and the amount of every call, in the order they left, and that no other
 * call left.
 */
class EveryCallOfAPaymentIsMadeAsTheAccountItIsStampedWithTest extends SeveralMerchantsTestCase
{
    /**
     * THE CRITERION. Twelve payments, four of each merchant, interleaved in one worker: every call of each is made on its merchant's host, with its
     * merchant's key, in its merchant's currency and to its last decimal.
     *
     * The four differ in what tells the shop that the customer has paid: their return, a notification, the reconciliation sweep, and the sweep again
     * for the one whose create call was never answered, which is found by the reference it was sent with.
     */
    public function test_every_call_of_payments_interleaved_in_one_worker_is_made_as_the_merchant_that_sold(): void
    {
        // Placed while company accounts are off, so they name no account. They are the platform's, whatever is switched on before they are started.
        $placed[self::PLATFORM] = $this->placedIn('SA', ['returned' => 150.75, 'notified' => 99.90, 'swept' => 20.05, 'unanswered' => 75]);
        $this->openTheCompanysAccounts();
        $placed[self::SAUDI] = $this->placedIn('SA', ['returned' => 45.10, 'notified' => 60.25, 'swept' => 10.01, 'unanswered' => 80]);
        $placed[self::KUWAITI] = $this->placedIn('KW', ['returned' => 12.345, 'notified' => 3.005, 'swept' => 0.750, 'unanswered' => 7.125]);
        $money = [
            self::PLATFORM => ['returned' => '150.75 SAR', 'notified' => '99.9 SAR', 'swept' => '20.05 SAR', 'unanswered' => '75 SAR'],
            self::SAUDI => ['returned' => '45.1 SAR', 'notified' => '60.25 SAR', 'swept' => '10.01 SAR', 'unanswered' => '80 SAR'],
            self::KUWAITI => ['returned' => '12.345 KWD', 'notified' => '3.005 KWD', 'swept' => '0.75 KWD', 'unanswered' => '7.125 KWD'],
        ];

        // ---- Started, each through the link its customer was sent to, no two of one merchant in a row.
        foreach (['returned', 'notified', 'swept'] as $which) {
            foreach ([self::KUWAITI, self::PLATFORM, self::SAUDI] as $merchant) {
                $this->start($placed[$merchant][$which])->assertRedirectContains('portal.myfatoorah.com');
                $this->assertSent([$this->aStart($merchant, $money[$merchant][$which])]);
            }
        }

        foreach ([self::SAUDI, self::KUWAITI, self::PLATFORM] as $merchant) {
            $this->myFatoorah->loseTheNextAnswer();
            $this->start($placed[$merchant]['unanswered'])->assertRedirect(route('payment-fail'));
            $this->assertSent([$this->aStart($merchant, $money[$merchant]['unanswered'])]);
        }

        // ---- "Pay" pressed again on those: the merchant is asked for the invoice by its reference, and a second one is not made.
        $this->travel(5)->minutes();

        foreach ([self::PLATFORM, self::KUWAITI, self::SAUDI] as $merchant) {
            $this->start($placed[$merchant]['unanswered'])->assertRedirect(route('payment-fail'));
            $byReference = $this->aRead($merchant, '/v3/invoices/external/' . $this->referenceOf($placed[$merchant]['unanswered']));
            $this->assertSent([$byReference, $byReference]);
        }

        // ---- Paid, and each payment confirmed its own way.
        foreach ($placed as $merchant => $payments) {
            $paid[$merchant] = array_map($this->theCustomerPays(...), $payments);
        }

        foreach ([self::KUWAITI, self::SAUDI, self::PLATFORM] as $merchant) {
            $this->theCustomerReturns($placed[$merchant]['returned'], $paid[$merchant]['returned'])->assertRedirectContains('payment-success');
            $this->assertSent([$this->aRead($merchant, '/v3/payments/' . $paid[$merchant]['returned'])]);
        }

        foreach ([self::SAUDI, self::PLATFORM, self::KUWAITI] as $merchant) {
            $this->notify(address: $merchant, payment: $placed[$merchant]['notified'], paid: $paid[$merchant]['notified'], signedBy: $merchant)
                ->assertOk()
                ->assertJsonPath('status', 'settled');
            $this->assertSent([$this->aRead($merchant, '/v3/payments/' . $paid[$merchant]['notified'])]);
        }

        $this->artisan('myfatoorah:reconcile')->assertSuccessful();
        foreach (array_keys(self::MERCHANTS) as $merchant) {
            $swept[] = $this->aRead($merchant, '/v3/invoices/INV-3');
            $swept[] = $this->aRead($merchant, '/v3/payments/' . $paid[$merchant]['swept']);
            $swept[] = $this->aRead($merchant, '/v3/invoices/external/' . $this->referenceOf($placed[$merchant]['unanswered']));
            $swept[] = $this->aRead($merchant, '/v3/payments/' . $paid[$merchant]['unanswered']);
        }
        $this->assertSentInAnyOrder($swept, 'one sweep over six payments of three merchants, each of which numbers its own invoices');

        // ---- Refunded by an operator, out of the account that took the money and never by more than it took.
        foreach ([[self::KUWAITI, '4.005'], [self::PLATFORM, '50.25'], [self::SAUDI, '5.1'], [self::KUWAITI, '8.34']] as [$merchant, $amount]) {
            $this->refund($placed[$merchant]['returned'], $amount);
            $this->assertSent([$this->aRefund($merchant, $paid[$merchant]['returned'], $amount)]);
        }

        $this->refund($placed[self::KUWAITI]['returned'], '0.001');
        $this->refund($placed[self::SAUDI]['returned'], '40.01');
        $this->assertSent([], 'one fils, and one halala, more than the account took is refused before anything is sent');

        // ---- And every payment is applied to its own order, once, at the figure its merchant reported.
        $this->assertEqualsCanonicalizing(array_merge(...array_map(array_values(...), array_values($placed))), $GLOBALS['myfatoorah_success_calls']);
        $this->assertSame(12.345, (float) $this->attemptOf($placed[self::KUWAITI]['returned'])->getRawOriginal('captured_amount'));

        foreach (self::MERCHANTS as $merchant => ['host' => $host, 'key' => $key]) {
            $this->assertEqualsCanonicalizing(
                array_map($this->referenceOf(...), array_values($placed[$merchant])),
                array_column($this->myFatoorah->bookOf(host: $host, key: $key), 'reference'),
                "the {$merchant} merchant holds the invoices of its own four payments and of no others",
            );
        }
    }

    /** @return array<string, array{string}> what an operator does between a payment's start and its confirmation, none of which moves the payment */
    public static function whatAnOperatorDoesMeanwhile(): array
    {
        return [
            'its account is deactivated' => ['deactivated'],
            'its account is given a new key' => ['new key'],
            'its account is moved to the sandbox' => ['moved to the sandbox'],
            'its account is filed under another country' => ['another country'],
            'company accounts are switched off' => ['accounts off'],
            'the gateway is taken off the list of company accounts' => ['unlisted'],
            'storefronts are switched off' => ['storefronts off'],
            'the platform is moved to its sandbox' => ['platform in the sandbox'],
            'the platform is given a new key' => ['new platform key'],
            'the platform settles in another currency' => ['another platform currency'],
            'the gateway is switched off in the panel' => ['gateway off'],
            'CONTROL: nothing' => ['nothing'],
        ];
    }

    /**
     * d:553. An attempt keeps its account after the account is edited or disabled: its VERIFICATION, its SETTLEMENT and its REFUND use that account.
     *
     * Asked of both companies at once, and of each of the three things that can confirm a payment. The notification arrives at the platform's address,
     * which is where it arrives once the account's own address no longer answers, and carries the signature of the account that took the payment.
     */
    #[DataProvider('whatAnOperatorDoesMeanwhile')]
    public function test_an_account_edited_or_disabled_after_the_start_is_still_the_one_that_verifies_settles_and_refunds(string $act): void
    {
        $accounts = $this->openTheCompanysAccounts();
        $amounts = [
            self::KUWAITI => ['returned' => 12.345, 'notified' => 3.005, 'swept' => 7.125],
            self::SAUDI => ['returned' => 45.10, 'notified' => 60.25, 'swept' => 10.01],
        ];

        foreach ($amounts as $merchant => $figures) {
            $placed[$merchant] = $this->placedIn($merchant, $figures);
            $paid[$merchant] = array_map(function (string $payment): string {
                $this->start($payment)->assertRedirectContains('portal.myfatoorah.com');

                return $this->theCustomerPays($payment);
            }, $placed[$merchant]);
        }
        $this->myFatoorah->calls();

        $keys = $this->theOperatorActs($act, $accounts);

        foreach ($placed as $merchant => $payments) {
            $this->theCustomerReturns($payments['returned'], $paid[$merchant]['returned'])->assertRedirectContains('payment-success');
            $this->assertSent([$this->aRead($merchant, '/v3/payments/' . $paid[$merchant]['returned'], $keys[$merchant])]);

            $this->notify(address: self::PLATFORM, payment: $payments['notified'], paid: $paid[$merchant]['notified'], signedBy: $merchant)->assertOk();
            $this->assertSent([$this->aRead($merchant, '/v3/payments/' . $paid[$merchant]['notified'], $keys[$merchant])]);
        }

        $this->artisan('myfatoorah:reconcile')->assertSuccessful();
        $this->assertSentInAnyOrder([
            $this->aRead(self::KUWAITI, '/v3/invoices/INV-3', $keys[self::KUWAITI]),
            $this->aRead(self::KUWAITI, '/v3/payments/' . $paid[self::KUWAITI]['swept'], $keys[self::KUWAITI]),
            $this->aRead(self::SAUDI, '/v3/invoices/INV-3', $keys[self::SAUDI]),
            $this->aRead(self::SAUDI, '/v3/payments/' . $paid[self::SAUDI]['swept'], $keys[self::SAUDI]),
        ]);

        foreach ([self::SAUDI => '10.01', self::KUWAITI => '7.125'] as $merchant => $amount) {
            $this->refund($placed[$merchant]['swept'], $amount);
            $this->assertSent([$this->aRefund($merchant, $paid[$merchant]['swept'], $amount, $keys[$merchant])]);
        }

        foreach (array_merge(...array_map(array_values(...), array_values($placed))) as $payment) {
            $this->assertNotNull($this->attemptOf($payment)->settled_at);
            $this->assertNotNull($this->attemptOf($payment)->hook_completed_at);
        }
        $this->assertSame(6, $this->successHookCalls(), 'each settled once');
    }

    /** @return array<string, array{string, AccountRefusal}> what is wrong with the account, and the reason given */
    public static function whatMakesAnAccountUnusable(): array
    {
        return [
            'its row is gone' => ['gone', AccountRefusal::AccountGone],
            'it holds no key' => ['no key', AccountRefusal::NoApiKey],
            'no host is listed for its country' => ['no host', AccountRefusal::HostNotListed],
        ];
    }

    /**
     * An account that cannot be used is a refusal with a reason, and never a call made as somebody else.
     *
     * The platform's own account is configured, reachable and in the same mode throughout. Not one call is made, whichever of the ways a payment is
     * touched; the operator is told what is wrong and the customer only that the method is not available. Once the account is put right the payment it
     * took is confirmed by it.
     */
    #[DataProvider('whatMakesAnAccountUnusable')]
    public function test_a_payment_whose_account_cannot_be_used_is_refused_with_the_reason_and_sent_nowhere(string $what, AccountRefusal $reason): void
    {
        $kuwaiti = $this->openTheCompanysAccounts()[self::KUWAITI];
        $placed = $this->placedIn('KW', ['paid' => 12.345, 'confirmed' => 3.005, 'not started' => 5.5]);

        foreach (['paid', 'confirmed'] as $which) {
            $this->start($placed[$which])->assertRedirectContains('portal.myfatoorah.com');
            $paid[$which] = $this->theCustomerPays($placed[$which]);
        }
        $this->theCustomerReturns($placed['confirmed'], $paid['confirmed'])->assertRedirectContains('payment-success');
        $this->myFatoorah->calls();

        $putItRight = $this->makeUnusable($kuwaiti, $what);

        $this->start($placed['not started'])
            ->assertRedirect(route('payment-fail'))
            ->assertSessionHas('error', translate('this_payment_method_is_not_available_for_this_order'));
        $this->assertDatabaseMissing('myfatoorah_payment_attempts', ['payment_request_id' => $placed['not started']]);
        $this->theCustomerReturns($placed['paid'], $paid['paid'])->assertRedirectContains('/pending');
        $this->artisan('myfatoorah:reconcile')->assertSuccessful();
        $theOperatorIsTold = $this->refund($placed['confirmed'], '1.005');

        $this->assertSent([], 'not one call was made about a payment of that account, as anybody');
        $this->assertSame($reason->inTheOperatorsLanguage() . " (#{$kuwaiti->id})", $theOperatorIsTold);
        $this->assertSame($reason->value, $this->attemptOf($placed['paid'])->last_error_code);
        $this->assertTrue($this->attemptOf($placed['paid'])->statusEnum()->isInFlight(), 'an account that cannot be asked is no answer');
        $this->assertNotNull($this->attemptOf($placed['paid'])->last_verified_at, 'it was looked at, so the next sweep begins with another payment');
        $this->assertDatabaseCount('myfatoorah_refunds', 0);
        $this->assertSame([$placed['confirmed']], $GLOBALS['myfatoorah_success_calls']);

        $putItRight();
        $this->flushTheAccountRegistries();

        $this->artisan('myfatoorah:reconcile')->assertSuccessful();
        $this->assertSent([$this->aRead(self::KUWAITI, '/v3/invoices/INV-1'), $this->aRead(self::KUWAITI, '/v3/payments/' . $paid['paid'])]);
        $this->assertSame([$placed['confirmed'], $placed['paid']], $GLOBALS['myfatoorah_success_calls'], 'it waited, and its own account confirmed it');
    }

    /**
     * A NOTIFICATION SIGNED WITH ONE ACCOUNT'S SECRET SETTLES NOTHING OF ANOTHER'S.
     *
     * Every signer, at every address, about a payment of every merchant: twenty-seven deliveries. A payment moves only for the signature of the
     * account that took it, at that account's own address or at the platform's. Every other delivery is refused, changes nothing and has nobody asked
     * anything.
     */
    public function test_a_notification_signed_with_one_accounts_secret_settles_nothing_of_anothers(): void
    {
        $everyMerchant = array_keys(self::MERCHANTS);
        $placed[self::PLATFORM] = $this->placedIn('SA', [self::PLATFORM => 150.75, self::SAUDI => 99.90, self::KUWAITI => 20.05]);
        $this->openTheCompanysAccounts();
        $placed[self::SAUDI] = $this->placedIn('SA', [self::PLATFORM => 45.10, self::SAUDI => 60.25, self::KUWAITI => 10.01]);
        $placed[self::KUWAITI] = $this->placedIn('KW', [self::PLATFORM => 12.345, self::SAUDI => 3.005, self::KUWAITI => 0.750]);
        $settled = [];

        foreach ($everyMerchant as $owner) {
            foreach ($everyMerchant as $address) {
                $payment = $placed[$owner][$address];
                $this->start($payment)->assertRedirectContains('portal.myfatoorah.com');
                $paid = $this->theCustomerPays($payment);
                $this->myFatoorah->calls();

                // The payment's own signature last, so that every other one is refused while the payment is still open to be settled.
                foreach ([...array_diff($everyMerchant, [$owner]), $owner] as $signer) {
                    $before = $this->everythingRecorded();
                    $answer = $this->notify(address: $address, payment: $payment, paid: $paid, signedBy: $signer);

                    if ($signer === $owner && in_array($address, [$owner, self::PLATFORM], true)) {
                        $answer->assertOk()->assertJsonPath('status', 'settled');
                        $this->assertSent([$this->aRead($owner, '/v3/payments/' . $paid)]);
                        $settled[] = $payment;

                        continue;
                    }

                    $what = "a payment of {$owner}, signed by {$signer}, at the address of {$address}";
                    $answer->assertStatus(401);
                    $this->assertSent([], $what);
                    $this->assertSame($before, $this->everythingRecorded(), $what);
                }
            }
        }

        $this->assertCount(5, $settled, 'each merchant\'s at its own address, and the two companies\' at the platform\'s as well');
        $this->assertSame($settled, $GLOBALS['myfatoorah_success_calls']);
    }

    /** @return array<string, array{string, bool}> the mode of the platform's account, and whether the companies' own are switched on beside it */
    public static function thePlatformsAccount(): array
    {
        return [
            'in production, as the repository ships' => ['live', false],
            'in production, with the companies\' accounts on' => ['live', true],
            'in the sandbox, as the repository ships' => ['test', false],
            'in the sandbox, with the companies\' accounts on' => ['test', true],
        ];
    }

    /**
     * A PAYMENT THAT NAMES NO ACCOUNT, which is every payment of today, sends BYTE FOR BYTE what it sent before any of this existed.
     *
     * The bytes were recorded at the base commit over these same routes, this command and these services, the clock stopped at the same instants. With
     * the companies' accounts switched on beside it, the Saudi one on the same host included, not a byte of it changes either.
     *
     * Two started here, the first confirmed by its customer's return and refunded in part, the second by the sweep; then the connection is tested.
     */
    #[DataProvider('thePlatformsAccount')]
    public function test_a_payment_that_names_no_account_sends_byte_for_byte_what_it_always_sent(string $mode, bool $companyAccountsAreOn): void
    {
        $this->theRecordedPlatformIn($mode, $companyAccountsAreOn);
        $this->theClockIsStoppedAt('2026-12-24T04:00:00Z');
        $first = $this->makePaymentRequest(['id' => '11111111-2222-4333-8444-555555555555', 'payment_amount' => 150.75]);
        $second = $this->makePaymentRequest([
            'id' => '99999999-8888-4777-8666-555555555555',
            'payment_amount' => 99.90,
            'payer_information' => json_encode(['name' => 'Second', 'email' => 'bad', 'phone' => '+966 55 765 4321']),
        ]);
        $this->start($first)->assertRedirectContains('portal.myfatoorah.com');
        $this->start($second)->assertRedirectContains('portal.myfatoorah.com');
        $this->theCustomerReturns($first, $this->theCustomerPays($first))->assertRedirectContains('payment-success');
        $this->theCustomerPays($second);
        $this->theClockIsStoppedAt('2026-12-24T04:30:00Z');
        $this->artisan('myfatoorah:reconcile')->assertSuccessful();
        app(RefundService::class)->request(attempt: $this->attemptOf($first), amount: 50.25, comment: 'returned', idempotencyKey: 'approval-1');
        app(ConnectionTester::class)->test($mode);

        $this->assertSame($this->whatThePlatformSentBefore($mode)['answered'], $this->everyByteSent());
    }

    /** The same of one confirmed by its notification, refunded by an operator and its refund read again; and of one never answered and found again. */
    #[DataProvider('thePlatformsAccount')]
    public function test_so_does_one_that_is_notified_and_one_that_was_never_answered(string $mode, bool $companyAccountsAreOn): void
    {
        $this->theRecordedPlatformIn($mode, $companyAccountsAreOn);
        $this->myFatoorah->numberFrom(3);
        $this->theClockIsStoppedAt('2026-12-24T06:00:00Z');
        $notified = $this->makePaymentRequest(['id' => '33333333-2222-4333-8444-555555555555', 'payment_amount' => 200.10]);
        $unanswered = $this->makePaymentRequest(['id' => '44444444-2222-4333-8444-555555555555', 'payment_amount' => 75]);
        $this->start($notified)->assertRedirectContains('portal.myfatoorah.com');
        $payload = $this->webhookPayload($this->referenceOf($notified), paymentId: $this->theCustomerPays($notified), invoiceId: 'INV-3');
        $signature = $this->signatureFor($payload, "platform-{$mode}-secret");
        $this->postJson('/api/myfatoorah/webhook', $payload, ['MyFatoorah-Signature' => $signature])->assertOk();
        $this->refund($notified, '20.50', comment: 'damaged');
        app(RefundService::class)->refreshStatus(MyFatoorahRefund::query()->firstOrFail());
        $this->myFatoorah->loseTheNextAnswer();
        $this->start($unanswered)->assertRedirect(route('payment-fail'));
        $this->theCustomerPays($unanswered);
        $this->theClockIsStoppedAt('2026-12-24T06:20:00Z');
        $this->start($unanswered)->assertRedirect(route('payment-fail'));
        $this->artisan('myfatoorah:reconcile')->assertSuccessful();

        $this->assertSame($this->whatThePlatformSentBefore($mode)['notified'], $this->everyByteSent());
    }

    private function theRecordedPlatformIn(string $mode, bool $companyAccountsAreOn): void
    {
        $this->configureGateway(mode: $mode, apiKey: "platform-{$mode}-key", webhookSecret: "platform-{$mode}-secret");
        $this->myFatoorah->open(host: MyFatoorahMerchants::SANDBOX, key: 'platform-test-key');

        if ($companyAccountsAreOn) {
            $this->openTheCompanysAccounts(environment: $mode);
        }
    }

    /** @return array{answered: list<array{string, string, string, string}>, notified: list<array{string, string, string, string}>} */
    private function whatThePlatformSentBefore(string $mode): array
    {
        return (require base_path('tests/Fixtures/MyFatoorah/what-a-payment-with-no-account-sent.php'))[$mode];
    }

    /** A notification that this payment was paid, delivered at the address of one merchant and signed with the secret of one, each named separately. */
    private function notify(string $address, string $payment, string $paid, string $signedBy): TestResponse
    {
        $payload = $this->webhookPayload(
            externalIdentifier: $this->referenceOf($payment),
            paymentId: $paid,
            invoiceId: (string) $this->attemptOf($payment)->invoice_id,
            eventReference: 'EV-' . $paid,
        );

        $signature = $this->signatureFor($payload, self::MERCHANTS[$signedBy]['secret']);

        return $this->postJson(self::MERCHANTS[$address]['notify'], $payload, ['MyFatoorah-Signature' => $signature]);
    }

    /**
     * Carries the act out on both companies' accounts, or on the platform's.
     *
     * @param array<string, PaymentGatewayAccount> $accounts
     *
     * @return array<string, string> the key each company's account holds afterwards
     */
    private function theOperatorActs(string $act, array $accounts): array
    {
        $keys = array_map(fn (array $merchant): string => $merchant['key'], self::MERCHANTS);

        foreach ($accounts as $merchant => $account) {
            match ($act) {
                'deactivated' => $account->update(['status' => false]),
                'moved to the sandbox' => $account->update(['environment' => 'test']),
                'another country' => $account->update(['storefront_country' => [self::SAUDI => 'QA', self::KUWAITI => 'BH'][$merchant]]),
                'new key' => $keys[$merchant] = $this->giveANewKeyTo($account, $merchant),
                default => null,
            };
        }

        match ($act) {
            'accounts off' => config(['gcc.storefronts.payment_accounts.enabled' => false]),
            'unlisted' => config(['gcc.storefronts.payment_accounts.gateways' => ['paymob_accept']]),
            'storefronts off' => config(['gcc.storefronts.enabled' => false]),
            'platform in the sandbox' => $this->configureGateway(mode: 'test', apiKey: 'platform-test-key', webhookSecret: 'platform-test-secret'),
            'new platform key' => $this->configureGateway(mode: 'live', apiKey: 'platform-live-key-2', webhookSecret: 'platform-live-secret-2'),
            'another platform currency' => config(['myfatoorah.currency' => 'AED']),
            'gateway off' => $this->configureGateway(mode: 'live', apiKey: null, webhookSecret: null, active: false),
            default => null,
        };
        $this->flushTheAccountRegistries();

        return $keys;
    }

    private function giveANewKeyTo(PaymentGatewayAccount $account, string $merchant): string
    {
        $new = self::MERCHANTS[$merchant]['key'] . '-2';
        app(GatewayAccountSecrets::class)->put(account: $account, secrets: ['api_key' => $new]);
        $this->myFatoorah->replaceTheKey(host: self::MERCHANTS[$merchant]['host'], old: self::MERCHANTS[$merchant]['key'], new: $new);

        return $new;
    }

    /** @return Closure what puts the account right again */
    private function makeUnusable(PaymentGatewayAccount $account, string $what): Closure
    {
        $row = (array) DB::table('payment_gateway_accounts')->where('id', $account->id)->first();
        $listed = config('myfatoorah.account_hosts.KW.live');

        match ($what) {
            'gone' => $account->delete(),
            'no key' => app(GatewayAccountSecrets::class)->put(account: $account, secrets: [], clear: ['api_key']),
            'no host' => config(['myfatoorah.account_hosts.KW.live' => null]),
        };
        $this->flushTheAccountRegistries();

        return match ($what) {
            'gone' => static fn () => DB::table('payment_gateway_accounts')->insert($row),
            'no key' => static fn () => DB::table('payment_gateway_accounts')->where('id', $row['id'])->update($row),
            'no host' => static fn () => config(['myfatoorah.account_hosts.KW.live' => $listed]),
        };
    }

    private function theClockIsStoppedAt(string $instant): void
    {
        $this->travelTo(Carbon::parse($instant)->setTimezone(config('app.timezone')));
    }

    /** @return list<array{string, string, string, string}> every call that left, in the shape the recording holds: method, address, key, body */
    private function everyByteSent(): array
    {
        return array_map(function (array $call): array {
            $this->assertSame([['application/json'], ['application/json']], [$call['headers']['Accept'], $call['headers']['Content-Type']]);

            return [$call['method'], $call['url'], $call['key'], $call['body']];
        }, $this->myFatoorah->calls());
    }

    /** Every row a notification could write, for a delivery that must write none. */
    private function everythingRecorded(): string
    {
        return (string) json_encode(array_map(
            static fn (string $table): array => DB::table($table)->orderBy('id')->get()->all(),
            ['payment_requests', 'myfatoorah_payment_attempts', 'myfatoorah_webhook_events', 'myfatoorah_refunds', 'orders'],
        ));
    }
}
