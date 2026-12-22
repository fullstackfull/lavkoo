<?php

namespace Tests\Feature\MyFatoorah;

use App\Models\PaymentGatewayAccount;
use App\Services\MyFatoorah\CompanyConnection;
use App\Services\MyFatoorah\ConnectionFacts;
use App\Services\MyFatoorah\GatewayConfig;
use App\Services\MyFatoorah\PaymentMethodCatalog;
use App\Services\Payments\GatewayAccountSecrets;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\PendingCommand;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

/**
 * D2-07: WHAT IS LEARNED FROM ONE MERCHANT ACCOUNT IS TRUE OF THAT ACCOUNT AND OF NO OTHER.
 *
 * Three things are learned by calling: which payment methods a merchant has enabled, how its last connection test went, and that an invoice lookup
 * answers on it at all. The third is the one money rests on. MyFatoorah answers 404 to a lookup an account may not use and to an invoice that was never
 * made alike, so a 404 is believed only where that lookup has answered before, and only then is a second invoice made for one order.
 *
 * Each fact is learned here by the production caller of it -- the panel's button, `myfatoorah:test-account`, a payment pressed again -- and read back
 * the way a payment reads it.
 */
class WhatIsLearnedOfOneAccountSaysNothingOfAnotherTest extends SeveralMerchantsTestCase
{
    private const METHODS = [
        self::PLATFORM => ['ApiName' => 'md', 'Name' => 'MADA', 'CurrencyIso' => 'SAR'],
        self::SAUDI => ['ApiName' => 'stc', 'Name' => 'STC Pay', 'CurrencyIso' => 'SAR'],
        self::KUWAITI => ['ApiName' => 'kn', 'Name' => 'KNET', 'CurrencyIso' => 'KWD'],
    ];

    /** The panel's button tests the platform's account and the command one company's, each on its own host with its own key, and each keeps its own. */
    public function test_a_method_list_and_a_test_result_are_kept_beside_the_account_they_came_from(): void
    {
        $accounts = $this->openTheCompanysAccounts();

        foreach (self::METHODS as $merchant => $method) {
            $this->myFatoorah->open(host: self::MERCHANTS[$merchant]['host'], key: self::MERCHANTS[$merchant]['key'], methods: [$method]);
        }

        $this->testTheAccountOf('KW')->expectsOutputToContain('KNET')->assertSuccessful()->run();
        $this->post(route('admin.third-party.payment-method.myfatoorah.test-connection'), ['mode' => 'live'])->assertRedirect();
        $this->testTheAccountOf('SA')->expectsOutputToContain('STC Pay')->assertSuccessful()->run();
        $this->assertSent([
            $this->aRead(self::KUWAITI, '/v3/payment-methods'),
            $this->aRead(self::PLATFORM, '/v3/payment-methods'),
            $this->aRead(self::SAUDI, '/v3/payment-methods'),
        ]);

        // The Kuwaiti merchant revokes its key, and only its own result says so.
        ['host' => $host, 'key' => $key] = self::MERCHANTS[self::KUWAITI];
        $this->myFatoorah->replaceTheKey(host: $host, old: $key, new: 'somebody-elses-key');
        $this->testTheAccountOf('KW')->assertFailed()->run();

        foreach ([self::PLATFORM => 'ok', self::SAUDI => 'ok', self::KUWAITI => 'failed'] as $merchant => $result) {
            $connection = $merchant === self::PLATFORM ? $this->configRepo()->get() : $this->connectionOf($accounts[$merchant]);

            $this->assertSame([self::METHODS[$merchant]['Name']], array_column($connection->accountMethods, 'name'), "the methods of {$merchant}");
            $this->assertSame($connection->accountMethods, app(PaymentMethodCatalog::class)->cached(connection: $connection), "the list kept of {$merchant}");
            $this->assertSame($result, $connection->lastTestResult, "the last test of {$merchant}");
        }
    }

    /** The test asks whether a merchant takes the money of its OWN market, so the same list is good news for one account and not for the other. */
    public function test_an_account_is_asked_for_the_money_of_its_own_market(): void
    {
        $this->openTheCompanysAccounts();

        foreach ([self::SAUDI, self::KUWAITI] as $merchant) {
            ['host' => $host, 'key' => $key] = self::MERCHANTS[$merchant];
            $this->myFatoorah->open(host: $host, key: $key, methods: [self::METHODS[self::SAUDI]]);
        }

        $this->testTheAccountOf('SA')->assertSuccessful()->run();
        $this->testTheAccountOf('KW')->expectsOutputToContain('this account reports no KWD payment methods')->assertFailed()->run();
    }

    /** @return array<string, array{string}> the merchant whose lookup has answered before */
    public static function everyMerchant(): array
    {
        return ['the platform\'s' => [self::PLATFORM], 'the Saudi' => [self::SAUDI], 'the Kuwaiti' => [self::KUWAITI]];
    }

    /**
     * THE ONE MONEY RESTS ON. One merchant's lookup has answered before; the other two are not given that lookup by the provider.
     *
     * A payment of each is pressed again after its create call was never answered. Where the lookup is proven, "not found" means no invoice was made and
     * one is made now. At the other two it means nothing: their invoices exist, the lookup cannot see them, and a second one is not made.
     */
    #[DataProvider('everyMerchant')]
    public function test_a_lookup_proven_on_one_account_lets_no_other_account_make_a_second_invoice(string $proven): void
    {
        $placed[self::PLATFORM] = $this->placedIn('SA', ['proof' => 10, 'pressed again' => 150.75]);
        $this->openTheCompanysAccounts();
        $placed[self::SAUDI] = $this->placedIn('SA', ['proof' => 10, 'pressed again' => 45.10]);
        $placed[self::KUWAITI] = $this->placedIn('KW', ['proof' => 10, 'pressed again' => 12.345]);
        $others = array_diff(array_keys(self::MERCHANTS), [$proven]);

        foreach ($others as $merchant) {
            ['host' => $host, 'key' => $key] = self::MERCHANTS[$merchant];
            $this->myFatoorah->doNotAllow(host: $host, key: $key, path: '/v3/invoices/external/');
        }

        $this->myFatoorah->loseTheNextAnswer();
        $this->start($placed[$proven]['proof']);
        $this->myFatoorah->loseTheNextCall();
        $this->start($placed[$proven]['pressed again']);
        foreach ($others as $merchant) {
            $this->myFatoorah->loseTheNextAnswer();
            $this->start($placed[$merchant]['pressed again']);
        }

        $this->travel(5)->minutes();
        $this->start($placed[$proven]['proof']);
        $this->myFatoorah->calls();

        foreach ([...$others, $proven] as $merchant) {
            $payment = $placed[$merchant]['pressed again'];
            $lookup = $this->aRead($merchant, '/v3/invoices/external/' . $this->referenceOf($payment));
            $answer = $this->start($payment);
            $sent = $this->myFatoorah->calls();

            $this->assertSame([$merchant === $proven ? 'POST' : 'GET'], [end($sent)['method']], "the {$merchant} merchant");
            $this->assertCount($merchant === $proven ? 2 : 1, $sent);
            $this->assertStringContainsString($lookup, "GET {$sent[0]['url']} as {$sent[0]['key']}");
            $answer->assertRedirect($merchant === $proven ? $this->thePageOf($payment) : route('payment-fail'));
        }

        foreach ($others as $merchant) {
            $book = $this->myFatoorah->bookOf(host: self::MERCHANTS[$merchant]['host'], key: self::MERCHANTS[$merchant]['key']);
            $this->assertCount(1, $book, "the {$merchant} merchant holds one invoice for the one order");
        }
    }

    /** A key replaced in place may be another merchant's, so nothing learned under the old one is claimed under the new. */
    public function test_nothing_learned_under_a_replaced_key_is_believed(): void
    {
        $kuwaiti = $this->openTheCompanysAccounts()[self::KUWAITI];
        $this->testTheAccountOf('KW')->assertSuccessful()->run();
        app(ConnectionFacts::class)->invoiceLookupAnswered(connection: $this->connectionOf($kuwaiti), endpointKey: 'invoice_by_reference');

        $before = $this->connectionOf($kuwaiti);
        $this->assertSame(['ok', ['KNET'], true], $this->whatIsClaimed($before));

        app(GatewayAccountSecrets::class)->put(account: $kuwaiti->refresh(), secrets: ['api_key' => 'another-kw-merchant-key']);
        $this->assertSame([null, [], false], $this->whatIsClaimed($this->connectionOf($kuwaiti)));

        app(GatewayAccountSecrets::class)->put(account: $kuwaiti->refresh(), secrets: ['api_key' => $this->theKeyOf('KW')]);
        config(['myfatoorah.account_hosts.KW.live' => 'https://another-host.myfatoorah.com']);
        $this->assertSame([null, [], false], $this->whatIsClaimed($this->connectionOf($kuwaiti)), 'nor what was learned on another host');
    }

    /** What is learned is not an edit of the account: `updated_at` is read as the day somebody last changed it, and the panel is not handed what it is. */
    public function test_learning_changes_nothing_an_operator_entered_and_shows_nothing_new(): void
    {
        $kuwaiti = $this->openTheCompanysAccounts()[self::KUWAITI];
        $entered = $this->rowOf($kuwaiti);
        $this->travel(1)->days();

        $this->testTheAccountOf('KW')->assertSuccessful()->run();

        $learned = $this->rowOf($kuwaiti);
        $this->assertNotNull($learned[ConnectionFacts::COLUMN]);
        $this->assertSame([ConnectionFacts::COLUMN => null] + $entered, [ConnectionFacts::COLUMN => null] + $learned);
        $this->assertStringNotContainsString($this->theKeyOf('KW'), $learned[ConnectionFacts::COLUMN], 'no key is written beside the facts');
        $this->assertArrayNotHasKey(ConnectionFacts::COLUMN, PaymentGatewayAccount::findOrFail($kuwaiti->id)->toArray());
    }

    /**
     * On a server this change's migration has not reached there is nowhere to keep a company's facts, so none is kept and none is claimed: its payments
     * are taken and confirmed all the same, and a lookup that answers "not found" leaves the payment in doubt.
     */
    public function test_before_the_migration_has_run_nothing_is_kept_and_nothing_is_claimed(): void
    {
        $kuwaiti = $this->openTheCompanysAccounts()[self::KUWAITI];
        $this->theMigration()->down();
        $this->flushTheAccountRegistries();
        ['confirmed' => $confirmed, 'never made' => $neverMade] = $this->placedIn('KW', ['confirmed' => 12.345, 'never made' => 3.005]);

        $this->testTheAccountOf('KW')->expectsOutputToContain('KNET')->assertSuccessful()->run();
        $this->start($confirmed)->assertRedirect($this->thePageOf($confirmed));
        $this->theCustomerPays($confirmed);
        $this->myFatoorah->loseTheNextCall();
        $this->start($neverMade)->assertRedirect(route('payment-fail'));
        $this->travel(5)->minutes();
        $this->artisan('myfatoorah:reconcile')->assertSuccessful();
        $this->assertSame([$confirmed], $GLOBALS['myfatoorah_success_calls']);

        $this->myFatoorah->calls();
        $this->start($neverMade)->assertRedirect(route('payment-fail'));
        $this->assertSent([$this->aRead(self::KUWAITI, '/v3/invoices/external/' . $this->referenceOf($neverMade))], 'asked and not believed');
        $this->assertSame([null, [], false], $this->whatIsClaimed($this->connectionOf($kuwaiti)));
    }

    /** The migration adds one empty column, does nothing where it is there already or the table is not, and does not take a learned fact away. */
    public function test_the_migration_adds_an_empty_column_and_is_not_rolled_back_over_what_was_learned(): void
    {
        $this->openTheCompanysAccounts();
        $this->assertSame(0, DB::table('payment_gateway_accounts')->whereNotNull(ConnectionFacts::COLUMN)->count());
        $this->theMigration()->up();

        $this->testTheAccountOf('KW')->assertSuccessful()->run();
        $refused = null;

        try {
            $this->theMigration()->down();
        } catch (RuntimeException $exception) {
            $refused = $exception->getMessage();
        }

        $this->assertNotNull($refused, 'an account holds what was learned on it');
        $this->assertTrue(Schema::hasColumn('payment_gateway_accounts', ConnectionFacts::COLUMN));

        DB::table('payment_gateway_accounts')->update([ConnectionFacts::COLUMN => null]);
        $this->theMigration()->down();
        $this->assertFalse(Schema::hasColumn('payment_gateway_accounts', ConnectionFacts::COLUMN));
        $this->theMigration()->down();

        Schema::drop('payment_gateway_accounts');
        $this->theMigration()->up();
        $this->assertFalse(Schema::hasTable('payment_gateway_accounts'));
    }

    /** What the command answers where there is no account to ask, or none that can be asked: a reason, and nothing sent. */
    public function test_an_account_that_cannot_be_asked_is_answered_with_the_reason_and_nothing_is_sent(): void
    {
        ['SA' => $saudi] = $this->openTheCompanysAccounts();
        app(GatewayAccountSecrets::class)->put(account: $saudi, secrets: [], clear: ['api_key']);
        config(['myfatoorah.account_hosts.KW.live' => null]);

        $this->testTheAccountOf('AE')
            ->expectsOutputToContain('No MyFatoorah account is registered for AE in the "live" environment.')
            ->assertFailed()
            ->run();
        $this->testTheAccountOf('SA')->expectsOutputToContain("Gateway account {$saudi->id} holds no key.")->assertFailed()->run();
        $this->testTheAccountOf('KW')->expectsOutputToContain('has no host listed for its country and environment')->assertFailed()->run();

        config(['myfatoorah.account_hosts.KW.live' => 'https://' . self::MERCHANTS[self::KUWAITI]['host'], 'myfatoorah.enabled' => false]);
        $this->testTheAccountOf('KW')->expectsOutputToContain('switched off for this deployment')->assertFailed()->run();

        Schema::drop('payment_gateway_accounts');
        $this->flushTheAccountRegistries();
        $this->testTheAccountOf('KW')->expectsOutputToContain('Run the migrations first.')->assertFailed()->run();

        $this->assertSent([]);
    }

    private function testTheAccountOf(string $country): PendingCommand
    {
        return $this->artisan('myfatoorah:test-account', ['country' => $country, 'environment' => 'live']);
    }

    /** One company's account as a payment would be sent through it now. */
    private function connectionOf(PaymentGatewayAccount $account): GatewayConfig
    {
        $connection = app(CompanyConnection::class)->of(account: PaymentGatewayAccount::findOrFail($account->id));
        $this->assertInstanceOf(GatewayConfig::class, $connection);

        return $connection;
    }

    /** @return array{?string, list<string>, bool} how its last test went, its methods, and whether its lookup by reference is proven */
    private function whatIsClaimed(GatewayConfig $connection): array
    {
        return [
            $connection->lastTestResult,
            array_column($connection->accountMethods, 'name'),
            $connection->invoiceLookupIsProven('invoice_by_reference'),
        ];
    }

    private function thePageOf(string $payment): string
    {
        return 'https://portal.myfatoorah.com/pay/' . $this->attemptOf($payment)->newQuery()
            ->where('payment_request_id', $payment)->orderByDesc('attempt_number')->value('external_identifier');
    }

    /** @return array<string, mixed> */
    private function rowOf(PaymentGatewayAccount $account): array
    {
        return (array) DB::table('payment_gateway_accounts')->where('id', $account->id)->first();
    }

    private function theMigration(): object
    {
        return require database_path('migrations/2027_02_21_143700_add_connection_facts_to_payment_gateway_accounts_table.php');
    }
}
