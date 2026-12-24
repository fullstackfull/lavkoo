<?php

namespace Tests\Feature\Wallet;

use App\Contracts\Repositories\CustomerRepositoryInterface;
use App\Contracts\Repositories\LoyaltyPointTransactionRepositoryInterface;
use App\Contracts\Repositories\OrderDetailRepositoryInterface;
use App\Contracts\Repositories\PhoneOrEmailVerificationRepositoryInterface;
use App\Contracts\Repositories\WalletTransactionRepositoryInterface;
use App\Enums\Wallet\MarketBalanceKind;
use App\Models\User;
use App\Services\Customer\CustomerWalletWriter;
use App\Services\Storefront\StorefrontResolver;
use App\Services\Wallet\CustomerMarketBalances;
use App\Traits\CustomerTrait;
use App\Utils\CustomerManager;
use App\Utils\OrderManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsMarketAccountSchema;
use Tests\Support\RestoresLanguageFiles;
use Tests\Support\Wallet\ProvesMarketAccounts;
use Tests\TestCase;

/**
 * Every path that writes a customer's wallet writes to the market's own account, and a second writer cannot appear without being wired.
 *
 * This platform HAD five copies of one write -- the finding E-371 and E-16 are about -- and what it could not allow was some of them
 * obeying the market switch and others not: a listed market's top-up landing in its account through the seller API and only in the one
 * column through the admin panel would put the two figures permanently out of step, and the backfill's reconciliation is what would then
 * be wrong. The five are now ONE: `App\Services\Customer\CustomerWalletWriter` holds the write and the other four call it.
 *
 * All five entry points are still driven here through the same case, because a delegate that stopped delegating would pass a census and
 * fail a customer. The census is the other half, and it is now the stronger of the two: exactly one file may construct a
 * `WalletTransaction`, so a copy of the write fails here the moment it is written rather than the day two markets disagree.
 */
class EveryWalletWriterWritesToTheMarketsAccountTest extends TestCase
{
    use BuildsMarketAccountSchema;
    use RestoresLanguageFiles;
    use ProvesMarketAccounts;

    private const CUSTOMER = 1;

    private const IN_THE_USERS_ROW = 200.0;

    private const IN_THE_KUWAITI_ACCOUNT = 50.0;

    private const A_TOP_UP = 20.0;

    /**
     * The file that writes a row of `wallet_transactions`, and nothing else does.
     *
     * One, where there were five. `App\Utils\CustomerManager`, `App\Utils\OrderManager`, `App\Traits\CustomerTrait` and
     * `App\Repositories\WalletTransactionRepository` kept copies of this write and now hand it over, so the market switch is asked
     * once and cannot be asked differently by one path than by another.
     *
     * @var list<string>
     */
    private const WRITERS = [
        'app/Services/Customer/CustomerWalletWriter.php',
    ];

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
        // `2023_08_26_173523_add_payment_method_column_to_wallet_transactions_table`, which every one of the five entry points writes.
        Schema::table(MarketBalanceKind::Wallet->ledgerTable(), static function (Blueprint $table): void {
            $table->string('payment_method', 191)->nullable();
        });
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    // ---- the census: no sixth writer, and every one of the five asks ----------------------------------------------------------

    public function test_the_inventory_names_every_file_that_writes_a_wallet_row(): void
    {
        $found = [];

        foreach ($this->phpFilesOfTheApplication() as $file) {
            if (str_contains((string) file_get_contents(base_path($file)), 'new WalletTransaction(')) {
                $found[] = $file;
            }
        }

        sort($found);
        $named = self::WRITERS;
        sort($named);

        $this->assertSame(
            $named,
            $found,
            'a writer of this money is missing from the inventory, or one in it no longer writes: both need reading, because a second '
            . 'copy of this write is a second answer to which balance a movement belongs to',
        );
    }

    public function test_every_writer_in_the_inventory_asks_which_balance_to_write_to(): void
    {
        foreach (self::WRITERS as $writer) {
            $source = (string) file_get_contents(base_path($writer));

            $this->assertStringContainsString('MarketBalanceAuthority', $source, "{$writer} does not ask which balance a movement belongs to");
            $this->assertStringContainsString('balanceToJudge', $source, "{$writer} does not judge a debit against the balance it takes it from");
        }
    }

    // ---- each writer, driven ------------------------------------------------------------------------------------------------

    public function test_the_consolidated_writer_credits_the_markets_account(): void
    {
        $this->assertCreditsTheMarket(fn (): mixed => CustomerWalletWriter::record(
            customerId: self::CUSTOMER,
            amount: self::A_TOP_UP,
            transactionType: 'add_fund_by_admin',
            reference: 'add_fund_by_admin',
        ));
    }

    public function test_the_customer_manager_writer_credits_the_markets_account(): void
    {
        $this->assertCreditsTheMarket(fn (): mixed => CustomerManager::create_wallet_transaction(
            self::CUSTOMER,
            self::A_TOP_UP,
            'add_fund_by_admin',
            'add_fund_by_admin',
        ));
    }

    public function test_the_order_manager_writer_credits_the_markets_account(): void
    {
        $this->assertCreditsTheMarket(fn (): mixed => OrderManager::createWalletTransaction(
            self::CUSTOMER,
            self::A_TOP_UP,
            'add_fund_by_admin',
            'add_fund_by_admin',
        ));
    }

    public function test_the_customer_traits_writer_credits_the_markets_account(): void
    {
        $caller = new class (
            app(OrderDetailRepositoryInterface::class),
            app(CustomerRepositoryInterface::class),
            app(LoyaltyPointTransactionRepositoryInterface::class),
            app(PhoneOrEmailVerificationRepositoryInterface::class),
        ) {
            use CustomerTrait;

            public function credit(int $customerId, float $amount): mixed
            {
                return $this->createWalletTransaction($customerId, $amount, 'add_fund_by_admin', 'add_fund_by_admin');
            }
        };

        $this->assertCreditsTheMarket(fn (): mixed => $caller->credit(self::CUSTOMER, self::A_TOP_UP));
    }

    public function test_the_repository_writer_credits_the_markets_account(): void
    {
        $this->assertCreditsTheMarket(fn (): mixed => app(WalletTransactionRepositoryInterface::class)->addWalletTransaction(
            user_id: (string) self::CUSTOMER,
            amount: self::A_TOP_UP,
            transactionType: 'add_fund_by_admin',
            reference: 'add_fund_by_admin',
        ));
    }

    // ---- no writer moves the account twice, and the row agrees with the balance it was judged against ---------------------

    /**
     * The mirror of E-07 hangs off the ledger MODEL, so it follows every one of these five entry points at once: each ends by saving a row
     * inside the customer's balance lock, and `MarketShadowWriteObserver::created()` mirrors that row into the account of the market it
     * names. For a market that writes to its own account the writer has ALREADY applied the movement, so a mirror would apply it a
     * second time -- a double credit here, and a double debit on the other side of the ledger.
     *
     * `MarketShadowWrite::mirror()` returns early for such a market and one case in `MarketWritesToItsOwnAccountTest` reads that. This
     * reads it through all five entry points with the mirror ON, because the early return is one line and the entry points are five, and a reading
     * of one writer does not say what the other four do.
     */
    public function test_no_writer_moves_the_account_twice_while_the_mirror_is_on(): void
    {
        config(['gcc.storefronts.market_accounts.shadow_writes' => true]);

        foreach ($this->theFiveWriters() as $name => $write) {
            $this->freshCustomer();
            app(CustomerMarketBalances::class)->credit(kind: MarketBalanceKind::Wallet, customerId: self::CUSTOMER, market: 'KW', amount: self::IN_THE_KUWAITI_ACCOUNT);
            config(['gcc.storefronts.market_accounts.writes_for' => ['KW'], 'gcc.storefronts.market_accounts.answers_for' => ['KW']]);
            $this->theAccountsAreProvenFor('KW');

            $this->assertNotFalse($this->servedBy('KW', $write), "{$name} wrote nothing");

            $this->assertSame(
                self::IN_THE_KUWAITI_ACCOUNT + self::A_TOP_UP,
                $this->marketWalletBalance(self::CUSTOMER, 'KW'),
                "{$name}: the movement is in the account once, not twice",
            );
        }
    }

    /**
     * The row and the balance it was judged against are the same figure, through every writer.
     *
     * For a market that keeps its own balance that figure is the ACCOUNT's; for every other market and every movement no market names it
     * is the one column's. A row that said anything else would be a statement nobody could reconcile -- which is what E-16 was about, and
     * is the defect this slice must not reintroduce on four writers while fixing it on one.
     */
    public function test_the_row_of_every_writer_carries_the_balance_its_own_movement_was_judged_against(): void
    {
        foreach ($this->theFiveWriters() as $name => $write) {
            foreach (['a market that keeps its own balance' => ['KW'], 'a market that does not' => []] as $case => $listed) {
                $this->freshCustomer();
                app(CustomerMarketBalances::class)->credit(kind: MarketBalanceKind::Wallet, customerId: self::CUSTOMER, market: 'KW', amount: self::IN_THE_KUWAITI_ACCOUNT);
                config(['gcc.storefronts.market_accounts.writes_for' => $listed, 'gcc.storefronts.market_accounts.answers_for' => $listed]);
                $this->theAccountsAreProvenFor(...$listed);

                $this->assertNotFalse($this->servedBy('KW', $write), "{$name} wrote nothing");

                $expected = $listed === []
                    ? self::IN_THE_USERS_ROW + self::A_TOP_UP
                    : self::IN_THE_KUWAITI_ACCOUNT + self::A_TOP_UP;

                $this->assertSame(
                    $expected,
                    (float) DB::table(MarketBalanceKind::Wallet->ledgerTable())->latest('id')->value('balance'),
                    "{$name}, {$case}: the row carries the balance the movement was made from",
                );
            }
        }
    }

    // ---- and each of them opens the account of a first credit, and writes nowhere what the account refuses ------------------

    public function test_every_writer_opens_the_account_of_a_customers_first_credit(): void
    {
        config(['gcc.storefronts.market_accounts.writes_for' => ['KW'], 'gcc.storefronts.market_accounts.answers_for' => ['KW']]);
        $this->theAccountsAreProvenFor('KW');

        foreach ($this->theFiveWriters() as $name => $write) {
            $this->freshCustomer();
            $this->servedBy('KW', $write);
            $this->assertSame(self::A_TOP_UP, $this->marketWalletBalance(self::CUSTOMER, 'KW'), $name);
        }
    }

    public function test_no_writer_writes_anything_the_markets_account_refuses(): void
    {
        config(['gcc.storefronts.market_accounts.writes_for' => ['KW'], 'gcc.storefronts.market_accounts.answers_for' => ['KW']]);
        $this->theAccountsAreProvenFor('KW');
        $this->anAccountThatRefusesEveryMovement(MarketBalanceKind::Wallet, self::CUSTOMER, 'KW');

        foreach ($this->theFiveWriters() as $name => $write) {
            $this->assertFalse($this->servedBy('KW', $write), "{$name} wrote a movement its account had refused");
        }

        $this->assertSame(0.0, $this->marketWalletBalance(self::CUSTOMER, 'KW'));
        $this->assertSame(self::IN_THE_USERS_ROW, $this->theOneColumn(), 'and the column was not written to instead');
        $this->assertSame(0, DB::table(MarketBalanceKind::Wallet->ledgerTable())->count());
    }

    // ---- helpers ---------------------------------------------------------------------------------------------------------

    /**
     * The five entry points, each as the call its own callers make.
     *
     * @return array<string, callable(): mixed>
     */
    private function theFiveWriters(): array
    {
        $trait = new class (
            app(OrderDetailRepositoryInterface::class),
            app(CustomerRepositoryInterface::class),
            app(LoyaltyPointTransactionRepositoryInterface::class),
            app(PhoneOrEmailVerificationRepositoryInterface::class),
        ) {
            use CustomerTrait;

            public function credit(int $customerId, float $amount): mixed
            {
                return $this->createWalletTransaction($customerId, $amount, 'add_fund_by_admin', 'add_fund_by_admin');
            }
        };

        return [
            'CustomerWalletWriter' => fn (): mixed => CustomerWalletWriter::record(customerId: self::CUSTOMER, amount: self::A_TOP_UP, transactionType: 'add_fund_by_admin', reference: 'add_fund_by_admin'),
            'CustomerManager' => fn (): mixed => CustomerManager::create_wallet_transaction(self::CUSTOMER, self::A_TOP_UP, 'add_fund_by_admin', 'add_fund_by_admin'),
            'OrderManager' => fn (): mixed => OrderManager::createWalletTransaction(self::CUSTOMER, self::A_TOP_UP, 'add_fund_by_admin', 'add_fund_by_admin'),
            'CustomerTrait' => fn (): mixed => $trait->credit(self::CUSTOMER, self::A_TOP_UP),
            'WalletTransactionRepository' => fn (): mixed => app(WalletTransactionRepositoryInterface::class)->addWalletTransaction(user_id: (string) self::CUSTOMER, amount: self::A_TOP_UP, transactionType: 'add_fund_by_admin', reference: 'add_fund_by_admin'),
        ];
    }

    /** One writer per customer and per ledger, so each reading is of an account and a column that started where this test put them. */
    private function freshCustomer(): void
    {
        DB::table(MarketBalanceKind::Wallet->ledgerTable())->delete();
        DB::table('customer_market_wallet_accounts')->delete();
        User::query()->whereKey(self::CUSTOMER)->update(['wallet_balance' => self::IN_THE_USERS_ROW]);
    }

    private function assertCreditsTheMarket(callable $write): void
    {
        app(CustomerMarketBalances::class)->credit(kind: MarketBalanceKind::Wallet, customerId: self::CUSTOMER, market: 'KW', amount: self::IN_THE_KUWAITI_ACCOUNT);
        app(CustomerMarketBalances::class)->credit(kind: MarketBalanceKind::Wallet, customerId: self::CUSTOMER, market: 'SA', amount: 5.0);
        config(['gcc.storefronts.market_accounts.writes_for' => ['KW', 'SA'], 'gcc.storefronts.market_accounts.answers_for' => ['KW', 'SA']]);
        $this->theAccountsAreProvenFor('KW', 'SA');

        $this->assertNotFalse($this->servedBy('KW', $write));

        $this->assertSame(self::IN_THE_KUWAITI_ACCOUNT + self::A_TOP_UP, $this->marketWalletBalance(self::CUSTOMER, 'KW'));
        $this->assertSame(5.0, $this->marketWalletBalance(self::CUSTOMER, 'SA'), 'and no other market was credited');
        $this->assertSame(self::IN_THE_USERS_ROW + self::A_TOP_UP, $this->theOneColumn(), 'the one column goes on being kept');
        $this->assertSame(
            self::IN_THE_KUWAITI_ACCOUNT + self::A_TOP_UP,
            (float) DB::table(MarketBalanceKind::Wallet->ledgerTable())->latest('id')->value('balance'),
            "and the row carries that market's balance",
        );
    }

    private function servedBy(string $market, callable $write): mixed
    {
        return StorefrontResolver::fromConfig()->context(explicitChoice: $market)->serve($write);
    }

    private function theOneColumn(): float
    {
        return (float) User::query()->findOrFail(self::CUSTOMER)->wallet_balance;
    }

    /** @return list<string> every PHP file of the application's own code, as paths relative to the project root. */
    private function phpFilesOfTheApplication(): array
    {
        $files = [];

        foreach (['app', 'Modules'] as $tree) {
            $directory = new \RecursiveDirectoryIterator(base_path($tree), \FilesystemIterator::SKIP_DOTS);

            foreach (new \RecursiveIteratorIterator($directory) as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    $files[] = str_replace(base_path() . '/', '', $file->getPathname());
                }
            }
        }

        return $files;
    }
}
