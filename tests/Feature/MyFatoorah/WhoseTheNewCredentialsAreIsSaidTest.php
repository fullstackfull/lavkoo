<?php

namespace Tests\Feature\MyFatoorah;

use App\Models\MyFatoorahPaymentAttempt;
use App\Models\MyFatoorahRefund;
use App\Models\PaymentGatewayAccount;
use App\Services\MyFatoorah\GatewayAvailability;
use App\Services\Payments\GatewayAccountRegistry;
use App\Services\Payments\GatewayAccountSecrets;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\MyFatoorahMerchants;
use Tests\Support\ReplacesTheMerchantOfAnAccount;

/**
 * D2-07: no key of an account is written over while a payment still needs it, unless somebody has said that the new one is of the same merchant.
 *
 * A payment needs the credentials of the merchant that took it until it is settled, and after that for as long as money of it can be given back. So the
 * operator is asked whose the new ones are; until they say, and until the table has room for two accounts of one market, the change is refused with the
 * reason and nothing is written. Every case is taken to the one writer through the panel's page and through the command.
 */
class WhoseTheNewCredentialsAreIsSaidTest extends SeveralMerchantsTestCase
{
    use ReplacesTheMerchantOfAnAccount;

    private const NEW = ['api_key' => 'kw-the-key-that-was-typed', 'webhook_secret' => 'kuwaiti-the-secret-that-was-typed'];

    private const MIGRATION = 'migrations/2027_03_12_100000_keep_the_account_of_a_replaced_merchant.php';

    private PaymentGatewayAccount $account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->account = $this->openTheCompanysAccounts()[self::KUWAITI];
    }

    #[DataProvider('eachDoor')]
    public function test_while_a_payment_is_not_settled_nobody_replaces_a_credential_without_saying_whose_the_new_one_is(string $door): void
    {
        $this->placedIn(self::KUWAITI, ['not settled' => 12.345]);

        $this->assertRefused(
            $this->theOperatorTypes($door, $this->account, self::NEW, refusedAtThePrompt: 'Say whether the new credentials are of the same merchant or of another.'),
            $door === self::THE_PANEL ? translate('this_account_has_payments_its_merchant_must_finish_so_say_whose_the_new_credentials_are') : '',
        );
    }

    /** Settled is not finished: what a customer paid can still be given back, and only by the merchant that has it. */
    #[DataProvider('eachDoor')]
    public function test_a_settled_payment_needs_its_merchant_until_all_of_it_has_gone_back(string $door): void
    {
        ['settled' => $payment] = $this->placedIn(self::KUWAITI, ['settled' => 12.345]);
        $this->start($payment);
        $this->theCustomerReturns($payment, $this->theCustomerPays($payment))->assertRedirectContains('payment-success');

        $silence = fn (): array => $this->theOperatorTypes($door, $this->account, self::NEW, refusedAtThePrompt: 'Say whether');
        $this->assertRefused($silence());

        $this->refund($payment, '12.344');
        $this->assertRefused($silence(), message: 'a thousandth of a dinar is still the customer\'s');

        // What the gateway holds under its review has not gone back yet, and may never go.
        $this->refund($payment, '0.001');
        MyFatoorahRefund::query()->latest('id')->first()->update(['status' => MyFatoorahRefund::STATUS_PENDING]);
        $this->assertRefused($silence());

        MyFatoorahRefund::query()->update(['status' => MyFatoorahRefund::STATUS_EXECUTED]);
        $answer = $this->theOperatorTypes($door, $this->account, self::NEW);

        $this->assertTrue($answer['changed'], $answer['told']);
        $this->assertHolds(self::NEW, $this->account);
        $this->assertSame(2, PaymentGatewayAccount::query()->count(), 'and it is written where it always was');
    }

    /**
     * A payment can have more than one invoice. Giving up one of them here does not close it at the merchant: its customer can still pay it, and what
     * they paid by mistake is money only that merchant can say anything of or give back. So the refund of one invoice does not finish the other.
     */
    #[DataProvider('eachDoor')]
    public function test_a_payment_needs_its_merchant_while_another_of_its_invoices_may_be_paid_or_was(string $door): void
    {
        ['changed' => $payment] = $this->placedIn(self::KUWAITI, ['changed' => 12.345]);
        $this->start($payment)->assertRedirectContains('portal.myfatoorah.com');
        DB::table('payment_requests')->where('id', $payment)->update(['payment_amount' => 10]);
        $this->start($payment)->assertRedirectContains('portal.myfatoorah.com');
        [$givenUp, $paid] = $this->attemptsOf($payment);
        $this->assertSame(['cancelled', 'amount_changed'], [$givenUp->status, $givenUp->last_error_code]);

        $this->isPaidAndGivenBackWhole($paid);
        $silence = fn (): array => $this->theOperatorTypes($door, $this->account, self::NEW, refusedAtThePrompt: 'Say whether');
        $this->assertRefused($silence(), message: 'the invoice that was given up can still be paid');

        $this->comesBackFrom($givenUp, $this->myFatoorah->customerPays($givenUp->external_identifier));
        $this->assertSame(['mismatch', 'paid_after_abandonment'], [$givenUp->refresh()->status, $givenUp->last_error_code]);
        $this->assertRefused($silence(), message: 'and now it is money that has to go back');
    }

    /** An invoice that was never issued is nothing a merchant could be asked about, so it does not keep the question open. */
    #[DataProvider('eachDoor')]
    public function test_an_attempt_the_merchant_refused_keeps_no_payment_open(string $door): void
    {
        ['refused at first' => $payment] = $this->placedIn(self::KUWAITI, ['refused at first' => 10]);
        $key = self::MERCHANTS[self::KUWAITI]['key'];
        $this->myFatoorah->replaceTheKey(host: MyFatoorahMerchants::KUWAIT, old: $key, new: 'not-this-key');
        $this->start($payment);
        $this->myFatoorah->replaceTheKey(host: MyFatoorahMerchants::KUWAIT, old: 'not-this-key', new: $key);
        $this->start($payment)->assertRedirectContains('portal.myfatoorah.com');
        [$refused, $paid] = $this->attemptsOf($payment);
        $this->assertSame(['failed', null], [$refused->status, $refused->invoice_id]);
        $this->isPaidAndGivenBackWhole($paid);

        $answer = $this->theOperatorTypes($door, $this->account, self::NEW);

        $this->assertTrue($answer['changed'], $answer['told']);
        $this->assertHolds(self::NEW, $this->account);
    }

    #[DataProvider('eachDoor')]
    public function test_an_account_with_no_payment_is_written_as_it_was_before_anybody_was_asked(string $door): void
    {
        $this->placedIn(self::SAUDI, ['of the other company' => 45.10]);

        $answer = $this->theOperatorTypes($door, $this->account, self::NEW);

        $this->assertTrue($answer['changed'], $answer['told']);
        $this->assertHolds(self::NEW, $this->account);
        $this->assertSame(2, PaymentGatewayAccount::query()->count());
    }

    /** Neither the stored value typed once more nor the first value of a credential takes anything from a payment, so nobody is asked about them. */
    public function test_what_replaces_nothing_is_written_without_a_question(): void
    {
        app(GatewayAccountSecrets::class)->put(account: $this->account, secrets: [], clear: ['webhook_secret']);
        $this->placedIn(self::KUWAITI, ['not settled' => 12.345]);
        $typed = ['api_key' => self::MERCHANTS[self::KUWAITI]['key'], 'webhook_secret' => self::NEW['webhook_secret']];

        $answer = $this->theOperatorTypes(self::THE_PANEL, $this->account, $typed);

        $this->assertTrue($answer['changed'], $answer['told']);
        $this->assertHolds($typed, $this->account);
    }

    #[DataProvider('eachDoor')]
    public function test_new_credentials_of_the_same_merchant_are_written_over_the_old_ones(string $door): void
    {
        ['started' => $payment] = $this->placedIn(self::KUWAITI, ['started' => 12.345]);
        $this->start($payment);
        $paid = $this->theCustomerPays($payment);
        $this->myFatoorah->replaceTheKey(host: MyFatoorahMerchants::KUWAIT, old: self::MERCHANTS[self::KUWAITI]['key'], new: self::NEW['api_key']);

        $answer = $this->theOperatorTypes($door, $this->account, self::NEW, merchant: 'same');

        $this->assertTrue($answer['changed'], $answer['told']);
        $this->assertHolds(self::NEW, $this->account);
        $this->assertTrue($this->account->status);
        $this->assertSame(2, PaymentGatewayAccount::query()->count());
        $this->theCustomerReturns($payment, $paid)->assertRedirectContains('payment-success');
    }

    /** Without its column the table keeps one account for a market and gateway, so there is nowhere for another merchant's to go. */
    #[DataProvider('eachDoor')]
    public function test_before_its_migration_another_merchant_is_refused_while_a_payment_needs_the_old_one(string $door): void
    {
        app(GatewayAccountSecrets::class)->put(account: $this->account, secrets: ['merchant_id' => 'the-old-merchants-number']);
        $this->beforeTheMigration();
        ['open' => $payment] = $this->placedIn(self::KUWAITI, ['open' => 12.345]);

        $this->assertRefused(
            $this->theOperatorTypes($door, $this->account, self::NEW, merchant: 'another', refusedAtThePrompt: 'Run the migrations first.'),
            $door === self::THE_PANEL ? translate('this_account_has_payments_its_merchant_must_finish_and_a_second_account_waits_for_the_migration') : '',
        );
        $this->assertRefused($this->theOperatorTypes($door, $this->account, self::NEW, refusedAtThePrompt: 'Say whether'), message: 'and so is silence');

        DB::table('payment_requests')->where('id', $payment)->delete();
        $answer = $this->theOperatorTypes($door, $this->account, self::NEW, merchant: 'another');

        $this->assertTrue($answer['changed'], $answer['told']);
        $this->assertHolds(self::NEW, $this->account);
        $this->assertSame(array_keys(self::NEW), app(GatewayAccountSecrets::class)->namesStored(account: $this->account), 'something of the old merchant\'s was left beside them');
        $this->assertSame(2, PaymentGatewayAccount::query()->count());
    }

    /** The new account holds what was typed and nothing of the old one's, so it has to be typed whole before it can take the payments. */
    public function test_another_merchant_brings_all_of_its_own_credentials(): void
    {
        $this->placedIn(self::KUWAITI, ['open' => 12.345]);
        $itsOwn = ['api_key' => self::MERCHANTS[self::KUWAITI]['key'], 'webhook_secret' => self::MERCHANTS[self::KUWAITI]['secret']];

        foreach ([$itsOwn, [], ['public_key' => 'the-first-one-of-its-kind']] as $nothingOfAnother) {
            $this->assertRefused(
                $this->theOperatorTypes(self::THE_PANEL, $this->account, $nothingOfAnother, merchant: 'another'),
                translate('another_merchant_takes_over_with_all_of_its_own_credentials'),
            );
        }

        $this->assertRefused(
            $this->theOperatorTypes(self::THE_PANEL, $this->account, ['webhook_secret' => self::NEW['webhook_secret']], merchant: 'another'),
            translate('this_account_was_not_turned_on_because_a_payment_needs_credentials_it_does_not_hold'),
        );
    }

    /**
     * The country goes on paying through the change. The checkout offers this gateway only where the account can check the notifications it is sent, so
     * a merchant that takes over an account that is on brings the secret as well as the key.
     */
    #[DataProvider('eachDoor')]
    public function test_another_merchant_takes_over_with_all_that_the_checkout_asks_of_an_account(string $door): void
    {
        $this->myFatoorah->open(host: MyFatoorahMerchants::KUWAIT, key: self::NEW['api_key']);
        $this->placedIn(self::KUWAITI, ['open' => 12.345]);
        $before = $this->rows();
        $this->assertTrue($this->theCheckoutOffersIt());

        $answer = $this->theOperatorTypes($door, $this->account, ['api_key' => self::NEW['api_key']], merchant: 'another', refusedAtThePrompt: 'Missing: webhook_secret.');

        $this->assertRefused($answer, $door === self::THE_PANEL
            ? translate('this_account_was_not_turned_on_because_a_payment_needs_credentials_it_does_not_hold') . ': ' . translate('webhook_secret')
            : '');
        $this->assertSame($before, $this->rows(), 'the account that works kept its place');
        $this->assertANewPaymentIsTakenAs(self::MERCHANTS[self::KUWAITI]['key']);

        $this->assertTrue($this->theOperatorTypes($door, $this->account, self::NEW, merchant: 'another')['changed']);
        $this->assertANewPaymentIsTakenAs(self::NEW['api_key']);
    }

    /** One rule says what an account needs to be on, whoever switches it on: what the checkout asks of it, and no more than that. */
    public function test_the_secret_is_asked_for_only_while_the_checkout_asks_for_it(): void
    {
        app(GatewayAccountSecrets::class)->put(account: $this->account, secrets: [], clear: ['webhook_secret']);
        $this->account->update(['status' => false]);
        $switchOn = fn () => $this->put(route('admin.third-party.payment-method.accounts.status', ['account' => $this->account->id]), ['status' => 1])->assertRedirect();
        $switchOn();
        $this->assertFalse($this->account->refresh()->status, 'the checkout would not offer it');

        config(['myfatoorah.webhook.require_signature' => false]);
        $switchOn();
        $this->assertTrue($this->account->refresh()->status);
        $this->myFatoorah->open(host: MyFatoorahMerchants::KUWAIT, key: self::NEW['api_key']);

        $answer = $this->theOperatorTypes(self::THE_PANEL, $this->account, ['api_key' => self::NEW['api_key']], merchant: 'another');

        $this->assertTrue($answer['changed'], $answer['told']);
        $this->assertANewPaymentIsTakenAs(self::NEW['api_key']);
    }

    /** An account that takes no payment is replaced by one that takes none, until somebody switches that one on. */
    public function test_a_merchant_that_replaces_one_that_was_switched_off_is_switched_off_too(): void
    {
        $this->account->update(['status' => false]);
        $this->placedIn(self::KUWAITI, ['open' => 12.345]);

        $answer = $this->theOperatorTypes(self::THE_PANEL, $this->account, ['webhook_secret' => self::NEW['webhook_secret']], merchant: 'another');

        $this->assertTrue($answer['changed'], $answer['told']);
        $new = $this->accountsOfKuwait()[1];
        $this->assertSame([false, true], [$new->status, $new->in_use]);
        $this->assertSame(['webhook_secret'], app(GatewayAccountSecrets::class)->namesStored(account: $new));
        $this->assertSame((int) $this->account->legal_entity_id, (int) $new->legal_entity_id);
        $this->assertNotSame($this->account->webhook_path_token, $new->webhook_path_token, 'each is notified at an address of its own');
    }

    /** The replaced account goes on being its merchant's: it is not switched on beside the one in use, and takes no keys but that merchant's. */
    #[DataProvider('eachDoor')]
    public function test_a_replaced_account_stays_the_old_merchants_and_out_of_use(string $door): void
    {
        ['open' => $payment] = $this->placedIn(self::KUWAITI, ['open' => 12.345]);
        $this->assertTrue($this->theOperatorTypes($door, $this->account, self::NEW, merchant: 'another')['changed']);
        [$old, $new] = $this->accountsOfKuwait();
        $issuedAnew = ['api_key' => 'kw-old-merchant-key-issued-anew', 'webhook_secret' => 'kuwaiti-old-secret-issued-anew'];

        foreach ([null, 'another'] as $merchant) {
            $this->assertRefused($this->theOperatorTypes($door, $old, $issuedAnew, merchant: $merchant, refusedAtThePrompt: 'It only finishes the payments it took'), account: $old);
        }

        $this->put(route('admin.third-party.payment-method.accounts.status', ['account' => $old->id]), ['status' => 1])->assertRedirect();
        $this->artisan('gcc:payment-account:upsert', ['country' => 'KW', 'gateway' => 'fatoorah', 'environment' => 'live', '--account' => (string) $old->id, '--activate' => true])
            ->assertFailed()->run();
        $this->assertSame([[false, null], [true, true]], array_map(static fn ($account): array => [$account->status, $account->in_use], $this->accountsOfKuwait()));

        // Not even a status somebody sets on the row itself puts it back in the way of a new payment.
        DB::table('payment_gateway_accounts')->where('id', $old->id)->update(['status' => 1]);
        $this->flushTheAccountRegistries();
        $this->assertTrue($new->is(app(GatewayAccountRegistry::class)->forStorefront(country: self::KUWAITI, gateway: 'fatoorah', environment: 'live')));
        DB::table('payment_gateway_accounts')->where('id', $old->id)->update(['status' => 0]);
        $this->flushTheAccountRegistries();

        $answer = $this->theOperatorTypes($door, $old, $issuedAnew, merchant: 'same');
        $this->assertTrue($answer['changed'], $answer['told']);
        $this->assertHolds($issuedAnew, $old);
        $this->assertHolds(self::NEW, $new);

        // And its payment is finished with them.
        $this->myFatoorah->replaceTheKey(host: MyFatoorahMerchants::KUWAIT, old: self::MERCHANTS[self::KUWAITI]['key'], new: $issuedAnew['api_key']);
        $this->start($payment)->assertRedirectContains('portal.myfatoorah.com');
        $this->theCustomerReturns($payment, $this->theCustomerPays($payment))->assertRedirectContains('payment-success');
    }

    /**
     * Two accounts of one market lie beside each other, and the replaced one shows what it lacks. The first value of a credential replaces nothing there,
     * and it is still the old merchant's or it does not belong there, so it is taken when that is said and not before.
     */
    #[DataProvider('eachDoor')]
    public function test_a_replaced_account_takes_no_credential_at_all_until_it_is_said_to_be_its_own_merchants(string $door): void
    {
        $secrets = app(GatewayAccountSecrets::class);
        $secrets->put(account: $this->account, secrets: [], clear: ['webhook_secret']);
        $this->assertTrue($this->theOperatorTypes($door, $this->account, self::NEW, merchant: 'another')['changed']);
        [$old] = $this->accountsOfKuwait();
        $before = $this->rows();

        foreach ([['webhook_secret' => 'whose-is-this'], ['api_key' => self::MERCHANTS[self::KUWAITI]['key']]] as $typed) {
            foreach ([null, 'another'] as $merchant) {
                $answer = $this->theOperatorTypes($door, $old, $typed, merchant: $merchant, refusedAtThePrompt: 'It only finishes the payments it took');

                $this->assertFalse($answer['changed']);
                $this->assertSame($door === self::THE_PANEL ? translate('this_account_only_finishes_the_payments_it_took_because_another_merchant_replaced_it') : '', $answer['told']);
                $this->assertSame($before, $this->rows());
            }
        }

        $itsOwn = ['webhook_secret' => 'the-old-merchants-own'];
        $this->assertTrue($this->theOperatorTypes($door, $old, $itsOwn, merchant: 'same')['changed']);
        $this->assertHolds($itsOwn, $old);
    }

    /** What the operator types after --merchant and --account is one of the answers there are, and anything else changes nothing. */
    public function test_the_command_refuses_an_answer_it_does_not_know(): void
    {
        $before = $this->rows();
        $whose = ['country' => 'KW', 'gateway' => 'fatoorah', 'environment' => 'live'];
        $theSaudis = (string) PaymentGatewayAccount::query()->where('storefront_country', 'SA')->value('id');

        $this->artisan('gcc:payment-account:upsert', $whose + ['--secrets' => 'api_key', '--merchant' => 'new'])->expectsOutputToContain('--merchant is same or another.')->assertFailed()->run();
        foreach ([$theSaudis, '999', 'the old one'] as $number) {
            $this->artisan('gcc:payment-account:upsert', $whose + ['--label' => 'x', '--account' => $number])->expectsOutputToContain('KW has no live account')->assertFailed()->run();
        }

        $this->put(route('admin.third-party.payment-method.accounts.update', ['account' => $this->account->id]), ['label' => 'x', 'merchant' => 'new'])
            ->assertSessionHasErrors('merchant');
        $this->assertSame($before, $this->rows());
    }

    // ---------------------------------------------------------------- helpers

    private function beforeTheMigration(): void
    {
        (require database_path(self::MIGRATION))->down();
        $this->flushTheAccountRegistries();
        $this->account->refresh();
        $this->account->setRawAttributes((array) DB::table('payment_gateway_accounts')->where('id', $this->account->id)->first(), sync: true);
    }

    /** @return list<MyFatoorahPaymentAttempt> in the order they were made */
    private function attemptsOf(string $payment): array
    {
        return MyFatoorahPaymentAttempt::query()->where('payment_request_id', $payment)->orderBy('attempt_number')->get()->all();
    }

    private function comesBackFrom(MyFatoorahPaymentAttempt $attempt, string $paid): TestResponse
    {
        return $this->get(route('myfatoorah.callback', ['reference' => $attempt->external_identifier, 'paymentId' => $paid]));
    }

    private function isPaidAndGivenBackWhole(MyFatoorahPaymentAttempt $attempt): void
    {
        $this->comesBackFrom($attempt, $this->myFatoorah->customerPays($attempt->external_identifier))->assertRedirectContains('payment-success');
        $this->post(
            route('admin.third-party.payment-method.myfatoorah.attempts.refund', ['attempt' => $attempt->id]),
            ['amount' => (string) $attempt->refresh()->captured_amount],
        )->assertRedirect();
        $this->assertSame(1, MyFatoorahRefund::query()->where('payment_attempt_id', $attempt->id)->update(['status' => MyFatoorahRefund::STATUS_EXECUTED]));
    }

    private function theCheckoutOffersIt(): bool
    {
        return StorefrontResolver::fromConfig()->context(explicitChoice: self::KUWAITI)->serve(static fn (): bool => app(GatewayAvailability::class)->isReady());
    }

    private function assertANewPaymentIsTakenAs(string $key): void
    {
        $this->myFatoorah->calls();
        $this->assertTrue($this->theCheckoutOffersIt());
        ['new' => $payment] = $this->placedIn(self::KUWAITI, ['new' => 4.75]);

        $this->start($payment)->assertRedirectContains('portal.myfatoorah.com');

        $this->assertSame([self::digest($key)], array_map(static fn (array $call): string => self::digest($call['key']), $this->myFatoorah->calls()));
    }

    /** @return list<PaymentGatewayAccount> */
    private function accountsOfKuwait(): array
    {
        return PaymentGatewayAccount::query()->where('storefront_country', self::KUWAITI)->orderBy('id')->get()->all();
    }

    /** @return list<array<string, mixed>> */
    private function rows(): array
    {
        return DB::table('payment_gateway_accounts')->orderBy('id')->get()->map(static fn (object $row): array => (array) $row)->all();
    }

    /** @param array{changed: bool, told: string} $answer */
    private function assertRefused(array $answer, string $because = '', string $message = '', ?PaymentGatewayAccount $account = null): void
    {
        $this->assertFalse($answer['changed'], $message);
        $this->assertStringContainsString($because, $answer['told'], $message);
        $this->assertHolds(
            ['api_key' => self::MERCHANTS[self::KUWAITI]['key'], 'webhook_secret' => self::MERCHANTS[self::KUWAITI]['secret']],
            $account ?? $this->account,
        );
    }

    /** @param array<string, string> $credentials compared as digests, so that a failure prints none */
    private function assertHolds(array $credentials, PaymentGatewayAccount $account): void
    {
        $secrets = app(GatewayAccountSecrets::class);
        $account->refresh();
        $held = array_map(
            static fn (string $name): ?string => $name === GatewayAccountSecrets::WEBHOOK_SECRET
                ? $secrets->webhookSecret(account: $account)
                : $secrets->read(account: $account, name: $name),
            array_combine(array_keys($credentials), array_keys($credentials)),
        );

        $this->assertSame(array_map(self::digest(...), $credentials), array_map(self::digest(...), $held));
    }

    private static function digest(?string $credential): string
    {
        return hash('sha256', (string) $credential);
    }
}
