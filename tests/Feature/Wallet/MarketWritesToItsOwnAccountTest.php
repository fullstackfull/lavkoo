<?php

namespace Tests\Feature\Wallet;

use App\Http\Controllers\RestAPI\v1\UserWalletController as ApiUserWalletController;
use App\Http\Controllers\Web\UserWalletController;
use App\Enums\Wallet\MarketBalanceKind;
use App\Models\User;
use App\Services\Customer\CustomerWalletWriter;
use App\Services\Storefront\LedgerOrigin;
use App\Services\Storefront\PaymentStorefront;
use App\Services\Storefront\StorefrontResolver;
use App\Services\Wallet\CustomerMarketBalances;
use App\Services\Wallet\MarketBalanceAuthority;
use App\Services\Wallet\ProvenMarketAccounts;
use App\Utils\CustomerManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Support\BuildsMarketAccountSchema;
use Tests\Support\RestoresLanguageFiles;
use Tests\Support\Wallet\ProvesMarketAccounts;
use Tests\TestCase;

/**
 * E-01's third criterion and GCC-15 slice 4: a movement of a switched-over market is WRITTEN to that market's own account, and the one
 * `users` column it used to go to is left alone.
 *
 * Until this slice every movement went to that one column and was MIRRORED into the account of the market it named, so a Kuwaiti top-up
 * added to the very number a Saudi customer spends: the mirror recorded where the money belonged and the balance did not. The criterion
 * says *a gateway top-up of legal entity X credits only entity X's wallet*, and the thing that makes it true is which balance the writer
 * moves.
 *
 * What is measured here:
 *
 *  - **an empty list is the platform of today**, down to the figure on the ledger row and the mirror still running;
 *  - **a listed market's credit, bonus and debit land in its own account**, and the `users` column and every other market's account are
 *    untouched by them -- which is the criterion, stated as money;
 *  - **the ledger row carries the balance the market's own account ends with**, because a statement of that market is read against it;
 *  - **the mirror stands down** for such a market, so the movement is applied exactly once and not twice;
 *  - **a market may not write to an account it does not read from** -- the ordering rule that stops a customer being shown a column the
 *    money no longer goes to;
 *  - **a market is listed only once its accounts are proven**: until then its movements stay on the one column and the log says why;
 *  - **a first credit opens the account, and what an account refuses is written NOWHERE**: not the account, not the column, not the ledger.
 *
 * Both ways into the ledger are driven, because both still exist: `App\Services\Customer\CustomerWalletWriter`, which the gateway top-up
 * and most other callers use directly, and `App\Utils\CustomerManager::create_wallet_transaction`, which the checkout's debit and the
 * app's points conversion still call.
 */
class MarketWritesToItsOwnAccountTest extends TestCase
{
    use BuildsMarketAccountSchema;
    use RestoresLanguageFiles;
    use ProvesMarketAccounts;

    private const CUSTOMER = 1;

    /** What the one `users` row holds: the Saudi money of a platform that has never had a second market. */
    private const IN_THE_USERS_ROW = 250.5;

    /** What the Kuwaiti account holds before the movement, as the backfill left it. */
    private const IN_THE_KUWAITI_ACCOUNT = 40.0;

    private const A_TOP_UP = 12.5;

    private const A_BONUS = 2.0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildMarketAccountSchema();
        $this->runMarketAccountMigration();
        $this->withMarketAccountsOn();
        $this->seedCustomer(self::CUSTOMER, walletBalance: self::IN_THE_USERS_ROW);
        DB::table('business_settings')->insert(['type' => 'wallet_status', 'value' => '1']);
        clearWebConfigCacheKeys();
        Schema::table(MarketBalanceKind::Wallet->ledgerTable(), static function (Blueprint $table): void {
            $table->string('payment_method', 191)->nullable();
        });
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    // ---- an empty list is the platform of today -------------------------------------------------------------------------------

    public function test_with_no_market_listed_a_credit_goes_to_the_one_column_and_is_mirrored_as_before(): void
    {
        $this->theMarketAccountsAreMirrored();
        $this->theAccountOf('KW', wallet: self::IN_THE_KUWAITI_ACCOUNT);

        $this->topUpIn('KW', self::A_TOP_UP);

        $this->assertSame(self::IN_THE_USERS_ROW + self::A_TOP_UP, $this->theOneColumn(), 'the column is still the balance');
        $this->assertSame(self::IN_THE_KUWAITI_ACCOUNT + self::A_TOP_UP, $this->marketWalletBalance(self::CUSTOMER, 'KW'), 'and the mirror still copies it');
        $this->assertSame([], app(MarketBalanceAuthority::class)->marketsWritingToTheirAccount());
    }

    // ---- a listed market writes to its own account ----------------------------------------------------------------------------

    public function test_a_top_up_in_a_switched_over_market_credits_that_markets_account_and_no_other_balance(): void
    {
        $this->theAccountOf('KW', wallet: self::IN_THE_KUWAITI_ACCOUNT);
        $this->theAccountOf('SA', wallet: 5.0);
        $this->marketsWritingToTheirAccount('KW');

        $this->topUpIn('KW', self::A_TOP_UP);

        $this->assertSame(self::IN_THE_KUWAITI_ACCOUNT + self::A_TOP_UP, $this->marketWalletBalance(self::CUSTOMER, 'KW'), 'the Kuwaiti account took it');
        $this->assertSame(self::IN_THE_USERS_ROW + self::A_TOP_UP, $this->theOneColumn(), 'the one column goes on recording every movement, as it does today');
        $this->assertSame(5.0, $this->marketWalletBalance(self::CUSTOMER, 'SA'), "and no other market's balance moved");
    }

    public function test_the_ledger_row_carries_the_balance_the_markets_own_account_ends_with(): void
    {
        $this->theAccountOf('KW', wallet: self::IN_THE_KUWAITI_ACCOUNT);
        $this->marketsWritingToTheirAccount('KW');

        $this->topUpIn('KW', self::A_TOP_UP);

        $row = DB::table(MarketBalanceKind::Wallet->ledgerTable())->latest('id')->first();
        $this->assertSame('KW', $row->storefront_country);
        $this->assertSame(self::IN_THE_KUWAITI_ACCOUNT + self::A_TOP_UP, (float) $row->balance);
    }

    public function test_a_debit_in_a_switched_over_market_is_taken_from_that_markets_account_alone(): void
    {
        $this->theAccountOf('KW', wallet: self::IN_THE_KUWAITI_ACCOUNT);
        $this->marketsWritingToTheirAccount('KW');

        $this->servedBy('KW', fn (): mixed => CustomerWalletWriter::record(
            customerId: self::CUSTOMER,
            amount: 15.0,
            transactionType: 'order_place',
        ));

        $this->assertSame(self::IN_THE_KUWAITI_ACCOUNT - 15.0, $this->marketWalletBalance(self::CUSTOMER, 'KW'));
        $this->assertSame(self::IN_THE_USERS_ROW - 15.0, $this->theOneColumn(), 'the column records it too');
    }

    /** The bonus the platform gives with a top-up is part of what the balance moves by, so it has to be part of what the account moves by. */
    public function test_the_add_fund_bonus_is_part_of_what_the_markets_account_takes(): void
    {
        // Saudi Arabia sells in the platform's money, which is what a bonus is written in.
        $this->theAccountOf('SA', wallet: self::IN_THE_USERS_ROW);
        $this->aFlatTopUpBonusOf(self::A_BONUS);
        $this->marketsWritingToTheirAccount('SA');

        $this->paysIntoTheirWalletIn('SA');

        $row = DB::table(MarketBalanceKind::Wallet->ledgerTable())->latest('id')->first();
        $this->assertSame(self::A_BONUS, (float) $row->admin_bonus, 'the bonus was given');
        $this->assertSame(self::IN_THE_USERS_ROW + self::A_TOP_UP + self::A_BONUS, $this->marketWalletBalance(self::CUSTOMER, 'SA'));
        $this->assertSame(self::IN_THE_USERS_ROW + self::A_TOP_UP + self::A_BONUS, $this->theOneColumn(), 'the column records the bonus too, as it does today');
    }

    /** A bonus names no country and its amount is in the platform's money: two riyals are not two dinars, so none is given and none is promised. */
    public function test_a_market_with_money_of_its_own_gives_no_bonus_and_promises_none(): void
    {
        $this->theAccountOf('KW', wallet: self::IN_THE_KUWAITI_ACCOUNT);
        $this->aFlatTopUpBonusOf(self::A_BONUS);
        $this->marketsWritingToTheirAccount('KW');

        $this->paysIntoTheirWalletIn('KW');

        $this->assertSame(0.0, (float) DB::table(MarketBalanceKind::Wallet->ledgerTable())->latest('id')->value('admin_bonus'));
        $this->assertSame(self::IN_THE_KUWAITI_ACCOUNT + self::A_TOP_UP, $this->marketWalletBalance(self::CUSTOMER, 'KW'));

        $promised = static fn (): array => [
            count(app(ApiUserWalletController::class)->bonus_list(request())->getData(assoc: true)['bonus_list']),
            count(app(UserWalletController::class)->getAddFundBonusList()),
        ];
        $this->assertSame([0, 0], $this->servedBy('KW', $promised));
        $this->assertSame([1, 1], $this->servedBy('SA', $promised), 'the bonus is there for whoever sells in its money');
    }

    private function paysIntoTheirWalletIn(string $market): void
    {
        $this->servedBy($market, fn (): mixed => CustomerWalletWriter::record(
            customerId: self::CUSTOMER,
            amount: self::A_TOP_UP,
            transactionType: 'add_fund',
            reference: 'add_funds_to_wallet',
        ));
    }

    /** The mirror follows the one column. Where that column is no longer the balance there is nothing to mirror, and mirroring would add the movement twice. */
    public function test_the_mirror_does_not_apply_the_movement_a_second_time(): void
    {
        $this->theMarketAccountsAreMirrored();
        $this->theAccountOf('KW', wallet: self::IN_THE_KUWAITI_ACCOUNT);
        $this->marketsWritingToTheirAccount('KW');

        $this->topUpIn('KW', self::A_TOP_UP);

        $this->assertSame(self::IN_THE_KUWAITI_ACCOUNT + self::A_TOP_UP, $this->marketWalletBalance(self::CUSTOMER, 'KW'), 'once, not twice');
    }

    /**
     * The balance a debit is judged against is the one it is about to be taken FROM.
     *
     * The judgement and the write have to be about the same money. A gateway reports a top-up back in a request that serves no
     * storefront, so the market comes off the ledger row and not off the request, and the figure read is that market's account -- not the
     * one column, which for a switched-over market is somebody else's money.
     */
    public function test_a_debit_is_refused_when_the_markets_own_account_cannot_pay_it_though_the_one_column_could(): void
    {
        $this->theAccountOf('KW', wallet: 5.0);
        $this->marketsWritingToTheirAccount('KW');

        $answer = $this->servedBy('KW', fn (): mixed => CustomerWalletWriter::record(
            customerId: self::CUSTOMER,
            amount: 100.0,
            transactionType: 'order_place',
        ));

        $this->assertFalse($answer, 'money in Riyadh is not money in Kuwait City');
        $this->assertSame(5.0, $this->marketWalletBalance(self::CUSTOMER, 'KW'));
        $this->assertSame(self::IN_THE_USERS_ROW, $this->theOneColumn());
        $this->assertSame(0, DB::table(MarketBalanceKind::Wallet->ledgerTable())->count());
    }

    /**
     * And the other way: the account can pay it though the one column cannot.
     *
     * The two figures disagreeing is a state the backfill exists to rule out -- it refuses to run until `wallet:reconcile` reports zero
     * unexplained, and a market is only listed after it has run -- so this is not a state a switched-over market is in. It is built here
     * on purpose, because it is the only way to show WHICH figure the guard asked: a guard reading the column would refuse a debit this
     * market can well afford. What the column then does is recorded rather than hidden: it moves by the movement, as it does for every
     * other write in the platform, and in this made-up state that takes it below nothing.
     */
    public function test_a_debit_is_taken_when_the_markets_own_account_can_pay_it_though_the_one_column_cannot(): void
    {
        DB::table('users')->where('id', self::CUSTOMER)->update(['wallet_balance' => 10.0]);
        $this->theAccountOf('KW', wallet: 120.0);
        $this->marketsWritingToTheirAccount('KW');

        $answer = $this->servedBy('KW', fn (): mixed => CustomerWalletWriter::record(
            customerId: self::CUSTOMER,
            amount: 100.0,
            transactionType: 'order_place',
        ));

        $this->assertNotFalse($answer);
        $this->assertSame(20.0, $this->marketWalletBalance(self::CUSTOMER, 'KW'));
        $this->assertSame(-90.0, $this->theOneColumn(), 'the column records the movement, whichever balance it was judged against');
    }

    /**
     * The gateway's own request serves no storefront, and the movement still belongs to the market the payment was started in.
     *
     * This is the shape the criterion is actually about. `App\Services\Storefront\PaymentStorefront` records the storefront with the
     * payment because the gateway reports back in a request of its own, with no prefix, header or query. So the market a top-up credits
     * cannot be read off the request: it is read off the ledger row the attribution has just stamped from `payment_requests`. A writer
     * that asked the request instead would find no market, apply nothing to any account, and add a Kuwaiti top-up to the one column --
     * which for a switched-over market is a Saudi customer's money.
     */
    public function test_a_gateway_top_up_credits_the_market_the_payment_was_started_in_though_the_request_serves_none(): void
    {
        $this->theGatewayLedgerExists();
        $this->aFlatTopUpBonusOf(self::A_BONUS);
        $this->theAccountOf('KW', wallet: self::IN_THE_KUWAITI_ACCOUNT);
        $this->marketsWritingToTheirAccount('KW');
        $payment = $this->aPaymentStartedIn('KW');

        $row = CustomerWalletWriter::record(
            customerId: self::CUSTOMER,
            amount: self::A_TOP_UP,
            transactionType: 'add_fund',
            origin: LedgerOrigin::payment($payment),
        );

        $this->assertNotFalse($row);
        $this->assertSame('KW', DB::table(MarketBalanceKind::Wallet->ledgerTable())->value('storefront_country'));
        $this->assertSame(self::IN_THE_KUWAITI_ACCOUNT + self::A_TOP_UP + self::A_BONUS, $this->marketWalletBalance(self::CUSTOMER, 'KW'));
        $this->assertSame(self::IN_THE_USERS_ROW + self::A_TOP_UP + self::A_BONUS, $this->theOneColumn(), 'the column records it, and no OTHER market gained anything');
    }

    /** And the balance such a movement is judged against is that market's account, not the column the request would have led to. */
    public function test_a_gateway_debit_is_refused_against_the_account_of_the_market_the_payment_names(): void
    {
        $this->theGatewayLedgerExists();
        $this->theAccountOf('KW', wallet: 5.0);
        $this->marketsWritingToTheirAccount('KW');
        $payment = $this->aPaymentStartedIn('KW');

        $answer = CustomerWalletWriter::record(
            customerId: self::CUSTOMER,
            amount: 100.0,
            transactionType: 'order_place',
            origin: LedgerOrigin::payment($payment),
        );

        $this->assertFalse($answer);
        $this->assertSame(5.0, $this->marketWalletBalance(self::CUSTOMER, 'KW'));
        $this->assertSame(self::IN_THE_USERS_ROW, $this->theOneColumn());
        $this->assertSame(0, DB::table(MarketBalanceKind::Wallet->ledgerTable())->count());
    }

    /**
     * And it is taken when that account CAN pay it, though the one column is empty.
     *
     * This is the half a guard that asked the wrong balance would get wrong in the customer's favour's opposite direction: with no
     * storefront served there is no market to read a balance for, so a guard that asked the reader would be handed the one column --
     * nought for a customer whose money has been moved out of it -- and would refuse a debit the market's own account can well afford.
     */
    public function test_a_gateway_debit_is_taken_against_that_account_though_the_one_column_is_empty(): void
    {
        DB::table('users')->where('id', self::CUSTOMER)->update(['wallet_balance' => 10.0]);
        $this->theGatewayLedgerExists();
        $this->theAccountOf('KW', wallet: 120.0);
        $this->marketsWritingToTheirAccount('KW');
        $payment = $this->aPaymentStartedIn('KW');

        $answer = CustomerWalletWriter::record(
            customerId: self::CUSTOMER,
            amount: 100.0,
            transactionType: 'order_place',
            origin: LedgerOrigin::payment($payment),
        );

        $this->assertNotFalse($answer);
        $this->assertSame(20.0, $this->marketWalletBalance(self::CUSTOMER, 'KW'));
        $this->assertSame(-90.0, $this->theOneColumn());
    }

    /**
     * The invariant the one column keeps: it stays the TOTAL of what the markets hold.
     *
     * This is what makes option 2 reversible, and it is the reason the column goes on being written for a switched-over market. The
     * backfill fills the accounts FROM this column and refuses to run until `wallet:reconcile` reports zero unexplained, so a market is
     * only listed from a state where the column is already the sum of the accounts. From there every movement is applied to one account
     * and to the column, so the two stay equal -- and turning `writes_for` off leaves a column that was never wrong.
     */
    public function test_the_one_column_stays_the_total_of_what_the_markets_hold(): void
    {
        DB::table('users')->where('id', self::CUSTOMER)->update(['wallet_balance' => 100.0]);
        $this->theAccountOf('KW', wallet: 60.0);
        $this->theAccountOf('AE', wallet: 40.0);
        $this->marketsWritingToTheirAccount('KW', 'AE');
        $this->assertSame(100.0, $this->marketsTotal(), 'the state the backfill leaves: the column IS the sum');

        $this->topUpIn('KW', 25.0);
        $this->servedBy('AE', fn (): mixed => CustomerWalletWriter::record(
            customerId: self::CUSTOMER,
            amount: 15.0,
            transactionType: 'order_place',
        ));

        $this->assertSame(85.0, $this->marketWalletBalance(self::CUSTOMER, 'KW'));
        $this->assertSame(25.0, $this->marketWalletBalance(self::CUSTOMER, 'AE'));
        $this->assertSame(110.0, $this->theOneColumn());
        $this->assertSame($this->theOneColumn(), $this->marketsTotal(), 'and it still is');
    }

    // ---- the two rules that keep a market off the write path -------------------------------------------------------------------

    /** Writing where the customer is not shown would have them watching a column the money no longer goes to. */
    public function test_a_market_that_does_not_read_its_own_account_does_not_write_to_it_either(): void
    {
        $this->theAccountOf('KW', wallet: self::IN_THE_KUWAITI_ACCOUNT);
        config([
            'gcc.storefronts.market_accounts.writes_for' => ['KW'],
            'gcc.storefronts.market_accounts.answers_for' => [],
        ]);
        $this->theAccountsAreProvenFor('KW');

        $this->topUpIn('KW', self::A_TOP_UP);

        $this->assertSame([], app(MarketBalanceAuthority::class)->marketsWritingToTheirAccount());
        $this->assertSame(self::IN_THE_USERS_ROW + self::A_TOP_UP, $this->theOneColumn());
        $this->assertSame(self::IN_THE_KUWAITI_ACCOUNT, $this->marketWalletBalance(self::CUSTOMER, 'KW'), 'the mirror is off in this test, so nothing touched the account');
    }

    /** A customer who first tops up in Kuwait after it was listed: their account is opened by that credit and holds it, no more and no less. */
    public function test_the_first_credit_of_a_market_opens_its_account(): void
    {
        $this->marketsWritingToTheirAccount('KW');

        $row = $this->topUpIn('KW', self::A_TOP_UP);

        $this->assertSame([self::A_TOP_UP, self::A_TOP_UP], [$this->marketWalletBalance(self::CUSTOMER, 'KW'), (float) $row->balance]);
        $this->assertSame(self::IN_THE_USERS_ROW + self::A_TOP_UP, $this->theOneColumn());
        $this->assertNull($this->marketWalletBalance(self::CUSTOMER, 'SA'), 'and no other market was given one');
    }

    public function test_a_debit_never_opens_an_account(): void
    {
        $this->marketsWritingToTheirAccount('KW');

        $this->assertFalse($this->servedBy('KW', fn (): mixed => CustomerWalletWriter::record(customerId: self::CUSTOMER, amount: 5.0, transactionType: 'order_place')));
        $this->assertNull($this->marketWalletBalance(self::CUSTOMER, 'KW'));
        $this->assertSame(self::IN_THE_USERS_ROW, $this->theOneColumn());
    }

    /** Riyadh's money is what the column holds less Kuwait's, on the row as well as in the question a debit is judged by. */
    public function test_a_movement_of_an_unlisted_market_never_counts_the_listed_markets_money(): void
    {
        $this->marketsWritingToTheirAccount('KW');
        $this->topUpIn('KW', self::A_TOP_UP);

        $spendAllAndMore = fn (): mixed => CustomerWalletWriter::record(customerId: self::CUSTOMER, amount: self::IN_THE_USERS_ROW + 1.0, transactionType: 'order_place');
        $this->assertFalse($this->servedBy('SA', $spendAllAndMore), 'the column holds enough, and a part of it is dinars');

        $row = $this->servedBy('SA', fn (): mixed => CustomerWalletWriter::record(customerId: self::CUSTOMER, amount: self::IN_THE_USERS_ROW, transactionType: 'order_place'));

        $this->assertSame(0.0, (float) $row->balance, 'all the riyals there were');
        $this->assertSame([self::A_TOP_UP, self::A_TOP_UP], [$this->theOneColumn(), $this->marketWalletBalance(self::CUSTOMER, 'KW')], 'and the dinars are where they were');
    }

    /** Listed by a mistake or a shortcut: the movement is written as before the listing, and the log names the command that is missing. */
    public function test_a_market_listed_without_its_proof_writes_to_the_one_balance_and_says_so(): void
    {
        $this->theAccountOf('KW', wallet: self::IN_THE_KUWAITI_ACCOUNT);
        $this->marketsWritingToTheirAccount('KW');
        app(ProvenMarketAccounts::class)->forget('KW');
        Log::spy();

        $this->topUpIn('KW', self::A_TOP_UP);

        $this->assertSame([], app(MarketBalanceAuthority::class)->marketsWritingToTheirAccount());
        $this->assertSame([self::IN_THE_USERS_ROW + self::A_TOP_UP, self::IN_THE_KUWAITI_ACCOUNT], [$this->theOneColumn(), $this->marketWalletBalance(self::CUSTOMER, 'KW')]);
        Log::shouldHaveReceived('error')->withArgs(static fn (string $line, array $facts): bool => $line === 'wallet.market_listed_without_proof' && $facts['market'] === 'KW')->once();
    }

    /** The account did not follow a movement of its market, so what was proven of it is no longer so. */
    public function test_a_movement_that_does_not_reach_the_account_ends_the_proof(): void
    {
        $this->theAccountsAreProvenFor('KW', 'SA');

        $this->topUpIn('KW', self::A_TOP_UP);

        $proofs = app(ProvenMarketAccounts::class);
        $this->assertSame([false, true], [$proofs->holds('KW'), $proofs->holds('SA')], 'only that market, and only because its own movement missed its account');
    }

    /** With the mirror on, a proven market's new customer is given an account by their first credit, so the proof goes on standing. */
    public function test_a_mirrored_first_credit_of_a_proven_market_keeps_the_proof(): void
    {
        config(['gcc.storefronts.market_accounts.shadow_writes' => true]);
        $this->theAccountsAreProvenFor('KW');

        $this->topUpIn('KW', self::A_TOP_UP);

        $this->assertSame(self::A_TOP_UP, $this->marketWalletBalance(self::CUSTOMER, 'KW'));
        $this->assertTrue(app(ProvenMarketAccounts::class)->holds('KW'));
    }

    public function test_what_the_markets_account_refuses_is_written_nowhere(): void
    {
        $this->anAccountThatRefusesEveryMovement(MarketBalanceKind::Wallet, self::CUSTOMER, 'KW');
        $this->marketsWritingToTheirAccount('KW');

        $answer = $this->topUpIn('KW', self::A_TOP_UP);

        $this->assertFalse($answer, 'the writer refuses it the way it refuses a wallet that is switched off');
        $this->assertSame(0.0, $this->marketWalletBalance(self::CUSTOMER, 'KW'));
        $this->assertSame(self::IN_THE_USERS_ROW, $this->theOneColumn(), 'and the column was not written to instead');
        $this->assertSame(0, DB::table(MarketBalanceKind::Wallet->ledgerTable())->count(), 'and no ledger row claims a movement that did not happen');
    }

    // ---- the older entry point, which the checkout's debit and the app's points conversion call --------------------------------

    public function test_the_older_entry_point_also_credits_the_markets_account(): void
    {
        $this->theAccountOf('KW', wallet: self::IN_THE_KUWAITI_ACCOUNT);
        $this->marketsWritingToTheirAccount('KW');

        $row = $this->servedBy('KW', fn (): mixed => CustomerManager::create_wallet_transaction(
            self::CUSTOMER,
            self::A_TOP_UP,
            'add_fund_by_admin',
            'add_fund_by_admin',
        ));

        $this->assertNotFalse($row);
        $this->assertSame(self::IN_THE_KUWAITI_ACCOUNT + self::A_TOP_UP, $this->marketWalletBalance(self::CUSTOMER, 'KW'));
        $this->assertSame(self::IN_THE_USERS_ROW + self::A_TOP_UP, $this->theOneColumn());
    }

    public function test_the_older_entry_point_writes_nowhere_what_the_account_refuses(): void
    {
        $this->anAccountThatRefusesEveryMovement(MarketBalanceKind::Wallet, self::CUSTOMER, 'KW');
        $this->marketsWritingToTheirAccount('KW');

        $answer = $this->servedBy('KW', fn (): mixed => CustomerManager::create_wallet_transaction(
            self::CUSTOMER,
            self::A_TOP_UP,
            'add_fund_by_admin',
            'add_fund_by_admin',
        ));

        $this->assertFalse($answer);
        $this->assertSame(self::IN_THE_USERS_ROW, $this->theOneColumn());
        $this->assertSame(0, DB::table(MarketBalanceKind::Wallet->ledgerTable())->count());
    }

    public function test_the_older_entry_point_also_reads_the_market_off_the_row(): void
    {
        $this->theGatewayLedgerExists();
        $this->theAccountOf('KW', wallet: self::IN_THE_KUWAITI_ACCOUNT);
        $this->marketsWritingToTheirAccount('KW');
        $payment = $this->aPaymentStartedIn('KW');

        $row = CustomerManager::create_wallet_transaction(
            self::CUSTOMER,
            self::A_TOP_UP,
            'add_fund_by_admin',
            'add_fund_by_admin',
            origin: LedgerOrigin::payment($payment),
        );

        $this->assertNotFalse($row);
        $this->assertSame('KW', DB::table(MarketBalanceKind::Wallet->ledgerTable())->value('storefront_country'));
        $this->assertSame(self::IN_THE_KUWAITI_ACCOUNT + self::A_TOP_UP, $this->marketWalletBalance(self::CUSTOMER, 'KW'));
        $this->assertSame(self::IN_THE_USERS_ROW + self::A_TOP_UP, $this->theOneColumn());
    }

    public function test_the_older_entry_point_judges_a_debit_against_that_account_too(): void
    {
        DB::table('users')->where('id', self::CUSTOMER)->update(['wallet_balance' => 10.0]);
        $this->theGatewayLedgerExists();
        $this->theAccountOf('KW', wallet: 120.0);
        $this->marketsWritingToTheirAccount('KW');
        $payment = $this->aPaymentStartedIn('KW');

        $answer = CustomerManager::create_wallet_transaction(
            self::CUSTOMER,
            100.0,
            'order_place',
            'order_place',
            origin: LedgerOrigin::payment($payment),
        );

        $this->assertNotFalse($answer);
        $this->assertSame(20.0, $this->marketWalletBalance(self::CUSTOMER, 'KW'));
        $this->assertSame(-90.0, $this->theOneColumn());
    }

    // ---- helpers --------------------------------------------------------------------------------------------------------------

    /** What the markets hold between them, which the one column is the total of. */
    private function marketsTotal(): float
    {
        return (float) DB::table('customer_market_wallet_accounts')->where('customer_id', self::CUSTOMER)->sum('balance');
    }

    private function theOneColumn(): float
    {
        return (float) User::query()->findOrFail(self::CUSTOMER)->wallet_balance;
    }

    private function topUpIn(string $market, float $amount): mixed
    {
        return $this->servedBy($market, fn (): mixed => CustomerWalletWriter::record(
            customerId: self::CUSTOMER,
            amount: $amount,
            transactionType: 'add_fund_by_admin',
            reference: 'add_fund_by_admin',
        ));
    }

    /** Gives the market its own money, as the backfill does. */
    private function theAccountOf(string $market, float $wallet): void
    {
        app(CustomerMarketBalances::class)->credit(kind: MarketBalanceKind::Wallet, customerId: self::CUSTOMER, market: $market, amount: $wallet);
    }

    private function marketsWritingToTheirAccount(string ...$markets): void
    {
        config([
            'gcc.storefronts.market_accounts.writes_for' => $markets,
            // Rule 1: a market reads its own account before it writes to it, so the two lists are set together.
            'gcc.storefronts.market_accounts.answers_for' => $markets,
        ]);
        $this->theAccountsAreProvenFor(...$markets);
    }

    /**
     * A flat top-up bonus every amount qualifies for, on the table `Helpers::add_fund_to_wallet_bonus` reads.
     *
     * The columns are the ones production declares last: `2026_01_22_151155_update_add_fund_bonus_categories_table` makes the three money
     * columns `decimal(21, 12)`, over the `float(14, 2)` the create migration gave them.
     */
    private function aFlatTopUpBonusOf(float $bonus): void
    {
        Schema::create('add_fund_bonus_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('title')->nullable();
            $table->text('description')->nullable();
            $table->string('bonus_type', 50);
            $table->decimal('bonus_amount', 21, 12)->default(0);
            $table->decimal('min_add_money_amount', 21, 12)->default(0);
            $table->decimal('max_bonus_amount', 21, 12)->nullable();
            $table->dateTime('start_date_time')->nullable();
            $table->dateTime('end_date_time')->nullable();
            $table->boolean('is_active')->default(0);
            $table->timestamps();
        });

        DB::table('add_fund_bonus_categories')->insert([
            'title' => 'Flat bonus',
            'bonus_type' => 'flat',
            'bonus_amount' => $bonus,
            'min_add_money_amount' => 0,
            'max_bonus_amount' => $bonus,
            'start_date_time' => now()->subDay(),
            'end_date_time' => now()->addDay(),
            'is_active' => 1,
        ]);
    }

    /**
     * `payment_requests`, the gateway-agnostic payment ledger the attribution reads a payment's storefront out of.
     *
     * It is not a migration's table -- it comes from the installed SQL dump -- so the shape declared here is the one the other ledger
     * fixtures declare: a uuid key, `currency_code` varchar(10) and `additional_data` longText, which is where `PaymentStorefront::record`
     * puts the storefront the payment was started in.
     */
    private function theGatewayLedgerExists(): void
    {
        Schema::create('payment_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('payer_id')->nullable();
            $table->decimal('payment_amount', 40, 20)->default(0);
            $table->string('currency_code', 10)->default('SAR');
            $table->string('payment_method')->nullable();
            $table->longText('additional_data')->nullable();
            $table->boolean('is_paid')->default(false);
            $table->timestamps();
        });
    }

    /** A payment started while that market was serving, recorded exactly as `PaymentStorefront::record` records it. */
    private function aPaymentStartedIn(string $market, string $currency = 'KWD'): string
    {
        $payment = (string) Str::uuid();
        $recorded = $this->servedBy($market, static fn (): array => PaymentStorefront::record([]));

        $this->assertSame($market, $recorded[PaymentStorefront::KEY] ?? null, 'the payment has to carry the storefront, or there is nothing to read back');

        DB::table('payment_requests')->insert([
            'id' => $payment,
            'payer_id' => (string) self::CUSTOMER,
            'currency_code' => $currency,
            'additional_data' => json_encode($recorded),
            'is_paid' => true,
        ]);

        return $payment;
    }

    private function theMarketAccountsAreMirrored(): void
    {
        config(['gcc.storefronts.market_accounts.shadow_writes' => true]);
    }

    /** Reads and writes as a request that market is serving, which is how every one of these writers is reached. */
    private function servedBy(string $market, callable $write): mixed
    {
        return StorefrontResolver::fromConfig()->context(explicitChoice: $market)->serve($write);
    }
}
