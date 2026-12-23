<?php

namespace Tests\Feature\Wallet;

use App\Enums\Wallet\MarketBalanceKind;
use App\Services\Wallet\CustomerMarketBalances;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsMarketAccountSchema;
use Tests\TestCase;

/**
 * E-07: the balances a customer already holds are carried into the accounts of one market, once, and only from a copy that reconciles.
 *
 * The `users` row stays the authority after a run — nothing here writes to it — so what the command buys is a market account that says
 * the same thing, which is what lets a market later be switched over to read its own account without a customer's money appearing or
 * disappearing at the moment of the switch.
 *
 * The three refusals matter as much as the filling: a dormant key, a copy whose balances do not equal their ledgers, and a run that was
 * not asked to write. Each one has to leave the database exactly as it was.
 */
class MarketAccountBackfillTest extends TestCase
{
    use BuildsMarketAccountSchema;

    private const CUSTOMER = 41;

    private const OTHER_CUSTOMER = 42;

    /** The connection a rehearsal host gives the restored copy, beside the one its application runs on. */
    private const THE_COPY = 'the_copy';

    private string $copy;

    protected function setUp(): void
    {
        parent::setUp();

        $this->copy = (string) tempnam(sys_get_temp_dir(), 'market_copy_test_');
        $this->buildMarketAccountSchema();
    }

    protected function tearDown(): void
    {
        $this->startFromAnEmptyMarketAccountDatabase();
        DB::purge(self::THE_COPY);
        @unlink($this->copy);

        parent::tearDown();
    }

    /** A second database with the same tables, seeded by the given steps; the application goes on running on its own. */
    private function aRestoredCopy(callable $seed): void
    {
        config(['database.connections.' . self::THE_COPY => ['driver' => 'sqlite', 'database' => $this->copy, 'prefix' => '']]);

        $this->onTheCopy(function () use ($seed): void {
            $this->buildMarketAccountSchema();
            $this->runMarketAccountMigration();
            $seed();
        });
    }

    private function onTheCopy(callable $work): mixed
    {
        $applications = DB::getDefaultConnection();
        DB::setDefaultConnection(self::THE_COPY);

        try {
            return $work();
        } finally {
            DB::setDefaultConnection($applications);
        }
    }

    /**
     * A customer whose wallet and points equal the ledger rows behind them, which is what the reconciliation asks for.
     */
    private function aReconcilingCustomer(int $customerId, float $wallet, float $points): void
    {
        $this->seedCustomer($customerId, walletBalance: $wallet, loyaltyPoints: $points);

        if ($wallet > 0) {
            $this->recordMovement('wallet_transactions', $customerId, null, credit: $wallet);
        }
        if ($points > 0) {
            $this->recordMovement('loyalty_point_transactions', $customerId, null, credit: $points);
        }
    }

    /** @param array<string, mixed> $options */
    private function backfill(array $options = []): int
    {
        $names = ($options['--write'] ?? false) ? ['--expect-database' => DB::connection()->getDatabaseName()] : [];

        return $this->artisan('wallet:backfill-market-accounts', $options + ['--market' => 'SA'] + $names)->run();
    }

    /** @return array<string, float|null> what both account tables hold for the customer in the market */
    private function accounts(int $customerId, string $market = 'SA'): array
    {
        return [
            'wallet' => $this->marketWalletBalance($customerId, $market),
            'loyalty' => $this->marketLoyaltyPoints($customerId, $market),
        ];
    }

    public function test_it_carries_each_balance_into_the_account_of_the_market(): void
    {
        $this->withMarketAccountsOn();
        $this->runMarketAccountMigration();
        $this->aReconcilingCustomer(self::CUSTOMER, wallet: 150.5, points: 300);

        $this->assertSame(0, $this->backfill(['--write' => true]));

        $this->assertSame(['wallet' => 150.5, 'loyalty' => 300.0], $this->accounts(self::CUSTOMER));
        $this->assertSame(
            [150.5, 300.0],
            [
                (float) DB::table('users')->where('id', self::CUSTOMER)->value('wallet_balance'),
                (float) DB::table('users')->where('id', self::CUSTOMER)->value('loyalty_point'),
            ],
            'the row the platform still reads from is untouched',
        );
    }

    public function test_the_account_it_opens_is_in_the_currency_the_market_sells_in(): void
    {
        $this->withMarketAccountsOn();
        $this->runMarketAccountMigration();
        $this->aReconcilingCustomer(self::CUSTOMER, wallet: 40, points: 0);

        $this->backfill(['--write' => true, '--ledger' => 'wallet']);

        $this->assertSame('SAR', (string) DB::table('customer_market_wallet_accounts')
            ->where(['customer_id' => self::CUSTOMER, 'market' => 'SA'])->value('currency_code'));
    }

    public function test_running_it_again_adds_nothing(): void
    {
        $this->withMarketAccountsOn();
        $this->runMarketAccountMigration();
        $this->aReconcilingCustomer(self::CUSTOMER, wallet: 150.5, points: 300);
        $this->backfill(['--write' => true]);

        $this->assertSame(0, $this->backfill(['--write' => true]));

        $this->assertSame(['wallet' => 150.5, 'loyalty' => 300.0], $this->accounts(self::CUSTOMER), 'the second run left the accounts where the first put them');
        $this->assertSame(1, DB::table('customer_market_wallet_accounts')->where('customer_id', self::CUSTOMER)->count());
    }

    /** An account emptied to zero is still an account: a run that read what it holds rather than whether it is there would refill it. */
    public function test_an_account_that_has_been_emptied_is_not_filled_again(): void
    {
        $this->withMarketAccountsOn();
        $this->runMarketAccountMigration();
        $this->aReconcilingCustomer(self::CUSTOMER, wallet: 150.5, points: 0);
        $this->backfill(['--write' => true, '--ledger' => 'wallet']);
        DB::table('customer_market_wallet_accounts')->where('customer_id', self::CUSTOMER)->update(['balance' => 0]);

        $this->backfill(['--write' => true, '--ledger' => 'wallet']);

        $this->assertSame(0.0, $this->marketWalletBalance(self::CUSTOMER, 'SA'), 'the spent account was left as it was');
    }

    /** Whoever has an account is known to have been counted: a customer left without one could be a customer nobody looked at. */
    public function test_a_customer_with_nothing_gets_an_account_with_nothing_in_it(): void
    {
        $this->withMarketAccountsOn();
        $this->runMarketAccountMigration();
        $this->aReconcilingCustomer(self::CUSTOMER, wallet: 0, points: 0);

        $this->backfill(['--write' => true]);

        $this->assertSame(['wallet' => 0.0, 'loyalty' => 0.0], $this->accounts(self::CUSTOMER));
    }

    /** A refund may take points below nothing on this platform, and what a customer owes is carried like what they hold. */
    public function test_points_below_zero_are_carried_as_they_are(): void
    {
        $this->withMarketAccountsOn();
        $this->runMarketAccountMigration();
        $this->seedCustomer(self::CUSTOMER, loyaltyPoints: -7);
        $this->recordMovement('loyalty_point_transactions', self::CUSTOMER, 'SA', debit: 7);

        $this->assertSame(0, $this->backfill(['--write' => true]));

        $this->assertSame(['wallet' => 0.0, 'loyalty' => -7.0], $this->accounts(self::CUSTOMER));
    }

    /** Kuwait keeps its own already, and its dinars are in the one balance too: Saudi Arabia is given the rest and not the whole. */
    public function test_what_another_country_holds_is_not_carried_a_second_time(): void
    {
        $this->withMarketAccountsOn();
        $this->runMarketAccountMigration();
        $this->seedCustomer(self::CUSTOMER, walletBalance: 130);
        $this->recordMovement('wallet_transactions', self::CUSTOMER, 'SA', credit: 100);
        $this->recordMovement('wallet_transactions', self::CUSTOMER, 'KW', credit: 30);
        app(CustomerMarketBalances::class)->credit(kind: MarketBalanceKind::Wallet, customerId: self::CUSTOMER, market: 'KW', amount: 30);

        $this->assertSame(0, $this->backfill(['--write' => true]));

        $this->assertSame([100.0, 30.0], [$this->marketWalletBalance(self::CUSTOMER, 'SA'), $this->marketWalletBalance(self::CUSTOMER, 'KW')]);
    }

    /** The balances of before the countries are Saudi Arabia's. Poured into Kuwait as well, the same money would be there twice. */
    public function test_it_fills_no_country_but_the_default_one(): void
    {
        $this->withMarketAccountsOn();
        $this->runMarketAccountMigration();
        $this->aReconcilingCustomer(self::CUSTOMER, wallet: 150.5, points: 300);

        $this->artisan('wallet:backfill-market-accounts', ['--market' => 'KW', '--write' => true, '--expect-database' => DB::connection()->getDatabaseName()])
            ->expectsOutputToContain('KW is not the default storefront')
            ->assertExitCode(1);

        $this->assertSame(0, DB::table('customer_market_wallet_accounts')->count());
    }

    public function test_without_write_it_reports_and_changes_nothing(): void
    {
        $this->withMarketAccountsOn();
        $this->runMarketAccountMigration();
        $this->aReconcilingCustomer(self::CUSTOMER, wallet: 150.5, points: 300);

        $this->assertSame(0, $this->backfill());

        $this->assertSame(['wallet' => null, 'loyalty' => null], $this->accounts(self::CUSTOMER));
        $this->assertSame(0, DB::table('customer_market_wallet_accounts')->count());
    }

    public function test_it_refuses_while_the_market_accounts_are_off(): void
    {
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.currency.enabled' => true, 'gcc.storefronts.market_accounts.enabled' => false]);
        $this->runMarketAccountMigration();
        $this->aReconcilingCustomer(self::CUSTOMER, wallet: 150.5, points: 300);

        $this->assertSame(1, $this->backfill(['--write' => true]), 'a dormant writer would have reported a filled account for every customer');

        $this->assertSame(0, DB::table('customer_market_wallet_accounts')->count());
    }

    public function test_it_refuses_while_the_storefront_currencies_are_off(): void
    {
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.currency.enabled' => false, 'gcc.storefronts.market_accounts.enabled' => true]);
        $this->runMarketAccountMigration();
        $this->aReconcilingCustomer(self::CUSTOMER, wallet: 150.5, points: 300);

        $this->assertSame(1, $this->backfill(['--write' => true]), 'there is no market currency to open an account in');

        $this->assertSame(0, DB::table('customer_market_wallet_accounts')->count());
    }

    /** The ledgers have no market column before this migration either, so the customer is seeded without movements: the refusal comes first. */
    public function test_it_refuses_before_the_migration_has_run(): void
    {
        $this->withMarketAccountsOn();
        $this->seedCustomer(self::CUSTOMER, walletBalance: 150.5, loyaltyPoints: 300);

        $this->assertSame(1, $this->backfill(['--write' => true]));
        $this->assertFalse(Schema::hasTable('customer_market_wallet_accounts'));
    }

    public function test_it_refuses_a_market_the_configuration_does_not_name(): void
    {
        $this->withMarketAccountsOn();
        $this->runMarketAccountMigration();
        $this->aReconcilingCustomer(self::CUSTOMER, wallet: 150.5, points: 300);

        $this->assertSame(1, $this->artisan('wallet:backfill-market-accounts', ['--market' => 'ZZ', '--write' => true])->run());

        $this->assertSame(0, DB::table('customer_market_wallet_accounts')->count());
    }

    // ---- which database a run is on: the one it names, for every read and every write -----------------------------------

    /**
     * The two databases hold the same customer with different money, and only the copy's reconciles. A run that checked one and filled the
     * other would show in either: the application's own accounts would be opened, or the copy's would stay empty.
     */
    public function test_it_fills_the_database_it_was_pointed_at_and_leaves_the_applications_own_alone(): void
    {
        $this->withMarketAccountsOn();
        $this->runMarketAccountMigration();
        $this->seedCustomer(self::CUSTOMER, walletBalance: 999, loyaltyPoints: 888);
        $this->aRestoredCopy(fn () => $this->aReconcilingCustomer(self::CUSTOMER, wallet: 150.5, points: 300));

        $this->assertSame(0, $this->backfill(['--write' => true, '--connection' => self::THE_COPY, '--expect-database' => $this->copy]));

        $this->assertSame(['wallet' => 150.5, 'loyalty' => 300.0], $this->onTheCopy(fn (): array => $this->accounts(self::CUSTOMER)));
        $this->assertSame(
            [0, 0],
            [DB::table('customer_market_wallet_accounts')->count(), DB::table('customer_market_loyalty_accounts')->count()],
            'not one account was opened in the database the application runs on',
        );
        $this->assertSame($this->app['config']->get('database.default'), DB::getDefaultConnection(), 'and the application is on its own database again');
    }

    /** The mirror of it: what the application's own database would allow says nothing about the copy, so neither is written. */
    public function test_a_copy_that_does_not_reconcile_is_not_filled_although_the_applications_own_database_does(): void
    {
        $this->withMarketAccountsOn();
        $this->runMarketAccountMigration();
        $this->aReconcilingCustomer(self::CUSTOMER, wallet: 150.5, points: 300);
        $this->aRestoredCopy(fn () => $this->seedCustomer(self::CUSTOMER, walletBalance: 999, loyaltyPoints: 888));

        $this->assertSame(1, $this->backfill(['--write' => true, '--connection' => self::THE_COPY, '--expect-database' => $this->copy]));

        $this->assertSame(0, $this->onTheCopy(fn (): int => DB::table('customer_market_wallet_accounts')->count()));
        $this->assertSame(0, DB::table('customer_market_wallet_accounts')->count());
    }

    /** The tables are looked for where the run is, so a copy the migration has not reached is refused even when the application has them. */
    public function test_the_tables_are_looked_for_in_the_database_it_was_pointed_at(): void
    {
        $this->withMarketAccountsOn();
        $this->runMarketAccountMigration();
        $this->aRestoredCopy(function (): void {
            $this->aReconcilingCustomer(self::CUSTOMER, wallet: 150.5, points: 300);
            Schema::drop('customer_market_wallet_accounts');
        });

        $this->artisan('wallet:backfill-market-accounts', ['--market' => 'SA', '--write' => true, '--connection' => self::THE_COPY, '--expect-database' => $this->copy])
            ->expectsOutputToContain('customer_market_wallet_accounts is not there yet')
            ->assertExitCode(1);
    }

    public function test_a_run_that_writes_has_to_name_its_database(): void
    {
        $this->withMarketAccountsOn();
        $this->runMarketAccountMigration();
        $this->aReconcilingCustomer(self::CUSTOMER, wallet: 150.5, points: 300);

        $this->artisan('wallet:backfill-market-accounts', ['--market' => 'SA', '--write' => true])
            ->expectsOutputToContain('has to name the database it writes to')
            ->assertExitCode(1);

        $this->assertSame(0, DB::table('customer_market_wallet_accounts')->count());
        $this->assertSame(0, $this->artisan('wallet:backfill-market-accounts', ['--market' => 'SA'])->run(), 'a run that writes nothing may leave it out');
    }

    public function test_it_refuses_a_connection_nobody_configured(): void
    {
        $this->withMarketAccountsOn();
        $this->runMarketAccountMigration();

        $this->artisan('wallet:backfill-market-accounts', ['--market' => 'SA', '--connection' => 'nowhere'])
            ->expectsOutputToContain("no database connection named 'nowhere'")
            ->assertExitCode(1);
    }

    /** A `url` replaces the `database` written beside it, so the name in the settings can be the copy's while the connection is not on it. */
    public function test_the_name_it_compares_is_the_database_the_connection_really_opens(): void
    {
        $this->withMarketAccountsOn();
        $this->aRestoredCopy(fn () => $this->aReconcilingCustomer(self::CUSTOMER, wallet: 150.5, points: 300));
        DB::purge(self::THE_COPY);
        config(['database.connections.' . self::THE_COPY => ['driver' => 'sqlite', 'url' => 'sqlite://localhost/' . $this->copy, 'database' => 'the_name_in_the_settings', 'prefix' => '']]);
        $opened = DB::connection(self::THE_COPY)->getDatabaseName();

        $this->assertNotSame('the_name_in_the_settings', $opened, 'the url decides');
        $this->assertSame(1, $this->backfill(['--connection' => self::THE_COPY, '--expect-database' => 'the_name_in_the_settings']), 'the check refuses it');
        $this->artisan('wallet:backfill-market-accounts', ['--market' => 'SA', '--write' => true, '--connection' => self::THE_COPY, '--expect-database' => 'the_name_in_the_settings'])
            ->expectsOutputToContain("would write to the database '{$opened}'")
            ->assertExitCode(1);
        $this->assertSame(0, $this->onTheCopy(fn (): int => DB::table('customer_market_wallet_accounts')->count()));
        $this->assertSame(0, $this->backfill(['--write' => true, '--connection' => self::THE_COPY, '--expect-database' => $opened]));
        $this->assertSame(150.5, $this->onTheCopy(fn (): ?float => $this->marketWalletBalance(self::CUSTOMER, 'SA')));
    }

    /**
     * The gate the migration plan asks for: a copy where a balance does not equal the ledger behind it is a copy where nobody knows which
     * side is right, so nothing is filled from it -- not even the accounts of the customers who do reconcile.
     */
    public function test_it_fills_nothing_while_a_balance_does_not_equal_its_ledger(): void
    {
        $this->withMarketAccountsOn();
        $this->runMarketAccountMigration();
        $this->aReconcilingCustomer(self::CUSTOMER, wallet: 150.5, points: 0);
        $this->seedCustomer(self::OTHER_CUSTOMER, walletBalance: 90, loyaltyPoints: 0);

        $this->assertSame(1, $this->backfill(['--write' => true, '--ledger' => 'wallet']));

        $this->assertSame(
            [null, null],
            [$this->marketWalletBalance(self::CUSTOMER, 'SA'), $this->marketWalletBalance(self::OTHER_CUSTOMER, 'SA')],
            'neither customer was carried over, the reconciling one included',
        );
    }

    /** The same difference, explained with evidence the operator wrote down, is no longer a reason to refuse. */
    public function test_a_difference_the_operator_has_explained_does_not_stop_it(): void
    {
        $this->withMarketAccountsOn();
        $this->runMarketAccountMigration();
        $this->aReconcilingCustomer(self::CUSTOMER, wallet: 150.5, points: 0);
        $this->seedCustomer(self::OTHER_CUSTOMER, walletBalance: 90, loyaltyPoints: 0);
        $evidence = tempnam(sys_get_temp_dir(), 'explained');
        file_put_contents((string) $evidence, "# the balance of this customer was settled by hand\n" . self::OTHER_CUSTOMER . "\n");

        $exit = $this->backfill(['--write' => true, '--ledger' => 'wallet', '--explained' => (string) $evidence]);
        unlink((string) $evidence);

        $this->assertSame(0, $exit);
        $this->assertSame(
            [150.5, 90.0],
            [$this->marketWalletBalance(self::CUSTOMER, 'SA'), $this->marketWalletBalance(self::OTHER_CUSTOMER, 'SA')],
            'both balances were carried, the explained one included',
        );
    }

    /** Only the market that was asked for is filled: this command never spreads one balance over six accounts. */
    public function test_it_fills_the_one_market_it_was_asked_for(): void
    {
        $this->withMarketAccountsOn();
        $this->runMarketAccountMigration();
        $this->aReconcilingCustomer(self::CUSTOMER, wallet: 150.5, points: 0);

        $this->backfill(['--write' => true, '--ledger' => 'wallet']);

        $this->assertSame(150.5, $this->marketWalletBalance(self::CUSTOMER, 'SA'));
        foreach (['AE', 'KW', 'QA', 'BH', 'OM'] as $market) {
            $this->assertNull($this->marketWalletBalance(self::CUSTOMER, $market), "no account was opened in {$market}");
        }
    }

    /**
     * The second half of the criterion: after a backfill the reconciliation still reports nothing unexplained, the per-market half of it
     * included. The accounts now hold what the ledgers of that market net to, and what no market claims is counted rather than blamed on
     * an account.
     */
    public function test_the_reconciliation_is_clean_after_a_backfill(): void
    {
        $this->withMarketAccountsOn();
        $this->runMarketAccountMigration();
        $this->aReconcilingCustomer(self::CUSTOMER, wallet: 150.5, points: 300);
        DB::table('wallet_transactions')->update(['storefront_country' => 'SA']);
        DB::table('loyalty_point_transactions')->update(['storefront_country' => 'SA']);

        $this->assertSame(0, $this->backfill(['--write' => true]));

        $this->assertSame(0, $this->artisan('wallet:reconcile', ['--skip-order-match' => true])->run(), 'the report has nothing unexplained');
    }

    public function test_it_fills_only_the_ledger_it_was_asked_for(): void
    {
        $this->withMarketAccountsOn();
        $this->runMarketAccountMigration();
        $this->aReconcilingCustomer(self::CUSTOMER, wallet: 150.5, points: 300);

        $this->backfill(['--write' => true, '--ledger' => 'loyalty']);

        $this->assertSame(['wallet' => null, 'loyalty' => 300.0], $this->accounts(self::CUSTOMER));
    }

    public function test_it_carries_every_customer_who_holds_something(): void
    {
        $this->withMarketAccountsOn();
        $this->runMarketAccountMigration();
        $this->aReconcilingCustomer(self::CUSTOMER, wallet: 10, points: 0);
        $this->aReconcilingCustomer(self::OTHER_CUSTOMER, wallet: 25.25, points: 0);

        $this->backfill(['--write' => true, '--ledger' => 'wallet', '--chunk' => 1]);

        $this->assertSame(
            [10.0, 25.25],
            [$this->marketWalletBalance(self::CUSTOMER, 'SA'), $this->marketWalletBalance(self::OTHER_CUSTOMER, 'SA')],
            'a chunk of one still reaches both',
        );
    }
}
