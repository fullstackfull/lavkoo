<?php

namespace Tests\Feature\Wallet;

use App\Enums\Wallet\MarketBalanceKind;
use App\Services\Fulfillment\Readiness\Compatibility\CompatibilityCheck;
use App\Services\Fulfillment\Readiness\Compatibility\ReadOnlyProbe;
use App\Services\Wallet\Reconciliation\MarketAccountReconciler;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsMarketAccountSchema;
use Tests\TestCase;

/**
 * The per-market half of the balance reconciliation (E-06, E-07): per market, what its accounts hold against the net of the ledger rows
 * that name it -- all the market's accounts together, and each customer by themselves -- and how much of each ledger still names no market.
 * While the market accounts key is off nothing is compared by market, and the report says so rather than leaving it to be guessed.
 */
class MarketAccountReconcilerTest extends TestCase
{
    use BuildsMarketAccountSchema;

    private const TOLERANCE = 0.000001;

    private ReadOnlyProbe $probe;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildMarketAccountSchema();
        $this->seedCustomer(1, walletBalance: 250.5, loyaltyPoints: 80);
        $this->probe = new ReadOnlyProbe(DB::connection());
    }

    /**
     * @param list<int> $explained
     * @return list<CompatibilityCheck>
     */
    private function checks(array $explained = [], int $listLimit = 0): array
    {
        return $this->probe->run(fn (ReadOnlyProbe $probe): array => app(MarketAccountReconciler::class)
            ->checks(probe: $probe, tolerance: self::TOLERANCE, explainedUserIds: $explained, listLimit: $listLimit));
    }

    /** @param list<CompatibilityCheck> $checks */
    private function named(array $checks, string $section, string $name): CompatibilityCheck
    {
        foreach ($checks as $check) {
            if ($check->section === $section && $check->name === $name) {
                return $check;
            }
        }

        $this->fail("no check '{$name}' in section '{$section}'; there were: " . implode(', ', array_map(static fn (CompatibilityCheck $check): string => "{$check->section}/{$check->name}", $checks)));
    }

    private function openAccount(MarketBalanceKind $kind, string $market, string $currencyCode, float $amount, int $customerId = 1): void
    {
        DB::table($kind->accountsTable())->insert([
            'customer_id' => $customerId,
            'market' => $market,
            'currency_code' => $currencyCode,
            $kind->amountColumn() => $amount,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    // ---- while the key is off ------------------------------------------------------------------------------------------------

    public function test_while_the_key_is_off_it_compares_nothing_and_says_so(): void
    {
        $this->runMarketAccountMigration();
        $this->openAccount(MarketBalanceKind::Wallet, market: 'KW', currencyCode: 'KWD', amount: 100);

        $checks = $this->checks();

        $this->assertCount(1, $checks);
        $this->assertSame(CompatibilityCheck::INFO, $checks[0]->status);
        $this->assertSame('accounts by market/the accounts can be compared', "{$checks[0]->section}/{$checks[0]->name}");
        $this->assertStringContainsString('not compared', $checks[0]->detail);
    }

    // ---- while the key is on -------------------------------------------------------------------------------------------------

    public function test_before_the_migration_it_says_so_and_fails_nothing(): void
    {
        $this->withMarketAccountsOn();

        $checks = $this->checks();

        foreach (MarketBalanceKind::cases() as $kind) {
            $check = $this->named($checks, $kind->value . ' accounts by market', 'the accounts can be compared');
            $this->assertSame(CompatibilityCheck::INFO, $check->status);
            $this->assertStringContainsString('the expand migration has not run', $check->detail);
        }

        $this->assertSame([], array_values(array_filter($checks, static fn (CompatibilityCheck $check): bool => $check->failed())));
    }

    public function test_a_market_whose_accounts_hold_what_its_ledger_moved_passes(): void
    {
        $this->runMarketAccountMigration();
        $this->withMarketAccountsOn();
        $this->openAccount(MarketBalanceKind::Wallet, market: 'KW', currencyCode: 'KWD', amount: 70.5);
        $this->recordMovement('wallet_transactions', customerId: 1, market: 'KW', credit: 100);
        $this->recordMovement('wallet_transactions', customerId: 1, market: 'KW', debit: 29.5);

        $check = $this->named($this->checks(), 'wallet accounts by market', 'market KW: the accounts hold what their ledger moved');

        $this->assertSame(CompatibilityCheck::PASS, $check->status);
        $this->assertSame(['held' => '70.5', 'moved' => '70.5', 'difference' => '0', 'accounts_in_another_currency' => 0], $check->facts);
    }

    public function test_a_market_whose_accounts_do_not_hold_what_its_ledger_moved_fails_with_the_difference(): void
    {
        $this->runMarketAccountMigration();
        $this->withMarketAccountsOn();
        $this->openAccount(MarketBalanceKind::Wallet, market: 'KW', currencyCode: 'KWD', amount: 100);
        $this->recordMovement('wallet_transactions', customerId: 1, market: 'KW', credit: 70.5);

        $check = $this->named($this->checks(), 'wallet accounts by market', 'market KW: the accounts hold what their ledger moved');

        $this->assertSame(CompatibilityCheck::FAIL, $check->status);
        $this->assertSame('29.5', $check->facts['difference']);
    }

    /** A ledger row names the shop the money moved in and the account names the country, so a country's account is held against the movements of every shop there. */
    public function test_the_accounts_of_a_country_hold_what_every_shop_in_it_moved(): void
    {
        $this->runMarketAccountMigration();
        $this->withMarketAccountsOn();
        config(['gcc.storefronts.countries.XB' => ['path' => 'kw-outlet', 'currency' => 'KWD', 'active' => true, 'country' => 'KW']]);
        $this->openAccount(MarketBalanceKind::Wallet, market: 'KW', currencyCode: 'KWD', amount: 60);
        $this->recordMovement('wallet_transactions', customerId: 1, market: 'KW', credit: 100);
        $this->recordMovement('wallet_transactions', customerId: 1, market: 'XB', debit: 40);

        $checks = $this->checks();

        $this->assertSame(['held' => '60', 'moved' => '60', 'difference' => '0', 'accounts_in_another_currency' => 0], $this->named($checks, 'wallet accounts by market', 'market KW: the accounts hold what their ledger moved')->facts);
        $this->assertSame([], array_filter($checks, static fn (CompatibilityCheck $check): bool => str_contains($check->name, 'XB') || $check->failed()), 'the shop has no accounts to ask about, and its movements belong to a market the platform knows');
    }

    public function test_one_customers_surplus_does_not_cover_for_anothers_shortage(): void
    {
        $this->runMarketAccountMigration();
        $this->withMarketAccountsOn();

        foreach ([1 => 105, 2 => 45, 3 => 10] as $customerId => $held) {
            $this->openAccount(MarketBalanceKind::Wallet, market: 'KW', currencyCode: 'KWD', amount: $held, customerId: $customerId);
        }
        foreach ([1 => 100, 2 => 50, 3 => 10] as $customerId => $moved) {
            $this->recordMovement('wallet_transactions', customerId: $customerId, market: 'KW', credit: $moved);
        }

        $together = 'market KW: the accounts hold what their ledger moved';
        $each = 'market KW in KWD: every customer holds what their own rows moved';
        $checks = $this->checks(listLimit: 10);

        $this->assertSame(CompatibilityCheck::PASS, $this->named($checks, 'wallet accounts by market', $together)->status);
        $this->assertSame(CompatibilityCheck::FAIL, $this->named($checks, 'wallet accounts by market', $each)->status);
        $this->assertSame(
            ['customers' => 2, 'explained' => 0, 'listed_user_ids' => [1, 2], 'listed_limit' => 10],
            $this->named($checks, 'wallet accounts by market', $each)->facts,
        );

        $oneExplained = $this->named($this->checks(explained: [1]), 'wallet accounts by market', $each);
        $this->assertSame([CompatibilityCheck::FAIL, ['customers' => 1, 'explained' => 1]], [$oneExplained->status, $oneExplained->facts]);
        $this->assertSame(CompatibilityCheck::PASS, $this->named($this->checks(explained: [1, 2]), 'wallet accounts by market', $each)->status);
    }

    public function test_an_account_kept_in_another_currency_holds_nothing_of_this_one(): void
    {
        $this->runMarketAccountMigration();
        $this->withMarketAccountsOn();
        $this->openAccount(MarketBalanceKind::Wallet, market: 'KW', currencyCode: 'SAR', amount: 100);
        $this->recordMovement('wallet_transactions', customerId: 1, market: 'KW', credit: 100);

        $check = $this->named($this->checks(), 'wallet accounts by market', 'market KW in KWD: every customer holds what their own rows moved');

        $this->assertSame([CompatibilityCheck::FAIL, 1], [$check->status, $check->facts['customers']]);
    }

    public function test_a_market_with_nothing_recorded_passes(): void
    {
        $this->runMarketAccountMigration();
        $this->withMarketAccountsOn();

        foreach (['SA', 'AE', 'KW', 'QA', 'BH', 'OM'] as $market) {
            $this->assertSame(CompatibilityCheck::PASS, $this->named($this->checks(), 'wallet accounts by market', "market {$market}: the accounts hold what their ledger moved")->status);
        }
    }

    public function test_one_markets_ledger_rows_are_never_counted_against_another_markets_accounts(): void
    {
        $this->runMarketAccountMigration();
        $this->withMarketAccountsOn();
        $this->openAccount(MarketBalanceKind::Wallet, market: 'KW', currencyCode: 'KWD', amount: 100);
        $this->recordMovement('wallet_transactions', customerId: 1, market: 'KW', credit: 100);
        $this->recordMovement('wallet_transactions', customerId: 1, market: 'SA', credit: 40);

        $checks = $this->checks();

        $this->assertSame(CompatibilityCheck::PASS, $this->named($checks, 'wallet accounts by market', 'market KW: the accounts hold what their ledger moved')->status);
        $this->assertSame(CompatibilityCheck::FAIL, $this->named($checks, 'wallet accounts by market', 'market SA: the accounts hold what their ledger moved')->status, 'the Saudi ledger row has no Saudi account behind it');
        $this->assertSame('-40', $this->named($checks, 'wallet accounts by market', 'market SA: the accounts hold what their ledger moved')->facts['difference']);
    }

    public function test_the_ledger_rows_that_name_no_market_are_counted_not_judged(): void
    {
        $this->runMarketAccountMigration();
        $this->withMarketAccountsOn();
        $this->recordMovement('wallet_transactions', customerId: 1, market: null, credit: 300);
        $this->recordMovement('wallet_transactions', customerId: 1, market: null, debit: 49.5);

        $check = $this->named($this->checks(), 'wallet accounts by market', 'ledger rows that name no market');

        $this->assertSame(CompatibilityCheck::INFO, $check->status);
        $this->assertSame(['rows' => 2], $check->facts);
        $this->assertStringContainsString('net 250.5', $check->detail);
    }

    public function test_a_ledger_row_naming_a_market_this_platform_does_not_serve_is_warned_about(): void
    {
        $this->runMarketAccountMigration();
        $this->withMarketAccountsOn();
        DB::table('wallet_transactions')->insert(['user_id' => 1, 'transaction_id' => 'b0000000-0000-4000-8000-000000000001', 'credit' => 10, 'debit' => 0, 'balance' => 10, 'storefront_country' => 'US', 'created_at' => now(), 'updated_at' => now()]);

        $checks = $this->checks();
        $clean = $this->named($checks, 'loyalty accounts by market', 'ledger rows that name a market this platform does not serve');
        $dirty = $this->named($checks, 'wallet accounts by market', 'ledger rows that name a market this platform does not serve');

        $this->assertSame(CompatibilityCheck::PASS, $clean->status);
        $this->assertSame(CompatibilityCheck::WARN, $dirty->status);
        $this->assertSame(['rows' => 1], $dirty->facts);
    }

    public function test_the_wallet_and_the_loyalty_ledger_are_reconciled_apart(): void
    {
        $this->runMarketAccountMigration();
        $this->withMarketAccountsOn();
        $this->openAccount(MarketBalanceKind::Wallet, market: 'KW', currencyCode: 'KWD', amount: 100);
        $this->recordMovement('wallet_transactions', customerId: 1, market: 'KW', credit: 100);
        $this->openAccount(MarketBalanceKind::Loyalty, market: 'KW', currencyCode: 'KWD', amount: 60);
        $this->recordMovement('loyalty_point_transactions', customerId: 1, market: 'KW', credit: 20);

        $checks = $this->checks();

        $this->assertSame(CompatibilityCheck::PASS, $this->named($checks, 'wallet accounts by market', 'market KW: the accounts hold what their ledger moved')->status);
        $this->assertSame(CompatibilityCheck::FAIL, $this->named($checks, 'loyalty accounts by market', 'market KW: the accounts hold what their ledger moved')->status);
        $this->assertSame('40', $this->named($checks, 'loyalty accounts by market', 'market KW: the accounts hold what their ledger moved')->facts['difference']);
    }

    // ---- what the ledger moved ------------------------------------------------------------------------------------------------

    public function test_the_bonus_of_an_add_fund_is_part_of_what_the_wallet_ledger_moved(): void
    {
        $this->runMarketAccountMigration();
        $this->withMarketAccountsOn();
        $this->openAccount(MarketBalanceKind::Wallet, market: 'KW', currencyCode: 'KWD', amount: 110);
        $this->recordMovement('wallet_transactions', customerId: 1, market: 'KW', credit: 100, adminBonus: 10);

        $check = $this->named($this->checks(), 'wallet accounts by market', 'market KW: the accounts hold what their ledger moved');

        $this->assertSame(CompatibilityCheck::PASS, $check->status, 'the bonus reaches the balance, so it is part of the net');
        $this->assertSame('110', $check->facts['moved']);
    }

    public function test_a_bonus_counts_towards_the_market_whose_row_carries_it_and_no_other(): void
    {
        $this->runMarketAccountMigration();
        $this->withMarketAccountsOn();
        $this->recordMovement('wallet_transactions', customerId: 1, market: 'KW', credit: 100, adminBonus: 10);

        $checks = $this->checks();

        $this->assertSame('-110', $this->named($checks, 'wallet accounts by market', 'market KW: the accounts hold what their ledger moved')->facts['difference']);
        $this->assertSame('0', $this->named($checks, 'wallet accounts by market', 'market SA: the accounts hold what their ledger moved')->facts['difference']);
    }

    // ---- a market whose accounts are not all in one currency ------------------------------------------------------------------

    public function test_a_market_whose_accounts_are_kept_in_two_currencies_never_passes(): void
    {
        $this->runMarketAccountMigration();
        $this->withMarketAccountsOn();
        $this->seedCustomer(2);
        $this->openAccount(MarketBalanceKind::Wallet, market: 'KW', currencyCode: 'KWD', amount: 100);
        $this->openAccount(MarketBalanceKind::Wallet, market: 'KW', currencyCode: 'USD', amount: 100, customerId: 2);
        $this->recordMovement('wallet_transactions', customerId: 1, market: 'KW', credit: 100);
        $this->recordMovement('wallet_transactions', customerId: 2, market: 'KW', credit: 100);

        $check = $this->named($this->checks(), 'wallet accounts by market', 'market KW: the accounts hold what their ledger moved');

        $this->assertSame(CompatibilityCheck::FAIL, $check->status, 'a hundred dinars and a hundred dollars are not two hundred of anything');
        $this->assertSame(1, $check->facts['accounts_in_another_currency']);
        $this->assertStringContainsString('are not kept in KWD', $check->detail);
    }

    public function test_a_market_whose_accounts_are_all_in_its_own_currency_says_so(): void
    {
        $this->runMarketAccountMigration();
        $this->withMarketAccountsOn();
        $this->openAccount(MarketBalanceKind::Wallet, market: 'KW', currencyCode: 'KWD', amount: 100);
        $this->recordMovement('wallet_transactions', customerId: 1, market: 'KW', credit: 100);

        $check = $this->named($this->checks(), 'wallet accounts by market', 'market KW: the accounts hold what their ledger moved');

        $this->assertSame(CompatibilityCheck::PASS, $check->status);
        $this->assertSame(0, $check->facts['accounts_in_another_currency']);
    }

    // ---- the numbers an operator reads ----------------------------------------------------------------------------------------

    /** @return array<string, array{float, float, string, string, string}> held, moved, and the three numbers the report prints */
    public static function amountsThatNoFloatHoldsExactly(): array
    {
        return [
            'a market that balances at twelve thirty' => [12.3, 12.3, '12.3', '12.3', '0'],
            'a market that is short by twenty nine ninety' => [100.1, 70.2, '100.1', '70.2', '29.9'],
            'a market that holds a tenth' => [0.1, 0.1, '0.1', '0.1', '0'],
        ];
    }

    #[DataProvider('amountsThatNoFloatHoldsExactly')]
    public function test_a_sum_is_printed_as_the_amount_it_is_and_not_as_a_floats_representation(float $held, float $moved, string $heldText, string $movedText, string $differenceText): void
    {
        $this->runMarketAccountMigration();
        $this->withMarketAccountsOn();
        $this->openAccount(MarketBalanceKind::Wallet, market: 'KW', currencyCode: 'KWD', amount: $held);
        $this->recordMovement('wallet_transactions', customerId: 1, market: 'KW', credit: $moved);

        $check = $this->named($this->checks(), 'wallet accounts by market', 'market KW: the accounts hold what their ledger moved');

        $this->assertSame(['held' => $heldText, 'moved' => $movedText, 'difference' => $differenceText, 'accounts_in_another_currency' => 0], $check->facts);
        $this->assertStringNotContainsString('0000000', $check->detail, 'no twenty decimals of representation noise');
    }

    public function test_it_only_reads(): void
    {
        $this->runMarketAccountMigration();
        $this->withMarketAccountsOn();
        $this->openAccount(MarketBalanceKind::Wallet, market: 'KW', currencyCode: 'KWD', amount: 100);
        $before = [DB::table('users')->get()->toArray(), DB::table('customer_market_wallet_accounts')->get()->toArray()];

        $this->checks();

        $this->assertSame([], $this->probe->writeStatements(), 'nothing but reads and the session lock');
        $this->assertEquals($before, [DB::table('users')->get()->toArray(), DB::table('customer_market_wallet_accounts')->get()->toArray()]);
    }
}
