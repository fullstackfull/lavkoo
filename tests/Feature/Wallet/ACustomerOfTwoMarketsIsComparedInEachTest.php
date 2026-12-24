<?php

namespace Tests\Feature\Wallet;

use App\Enums\Wallet\MarketBalanceKind;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsMarketAccountSchema;
use Tests\Support\Wallet\ProvesMarketAccounts;
use Tests\TestCase;

/**
 * The wallet report once each market keeps its own balance (m:882): the dinars and the riyals of one customer are compared each with their own rows, and are
 * never added into one figure that could come out right while both are wrong.
 */
class ACustomerOfTwoMarketsIsComparedInEachTest extends TestCase
{
    use BuildsMarketAccountSchema;
    use ProvesMarketAccounts;

    private const ONE_BALANCE = 'class F: unexplained differences';

    private const COLUMN_OF_SEVERAL = 'the one balance of a customer of several markets records every movement';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildMarketAccountSchema();
        $this->createOrdersOfTheMarkets();
        $this->runMarketAccountMigration();
        $this->withMarketAccountsOn();
    }

    public function test_what_is_missing_in_dinars_is_not_made_up_by_what_is_over_in_riyals(): void
    {
        $this->seedCustomer(1, walletBalance: 150);
        $this->moved(customerId: 1, market: 'KW', amount: 50, held: 45);
        $this->moved(customerId: 1, market: 'SA', amount: 100, held: 105);

        [$exit, $report] = $this->report(['--list-unexplained' => 5]);

        $this->assertSame(1, $exit);
        foreach (['KW in KWD', 'SA in SAR'] as $market) {
            $check = $this->check($report, 'wallet accounts by market', "market {$market}: every customer holds what their own rows moved");
            $this->assertSame(['fail', [1]], [$check['status'], $check['facts']['listed_user_ids']]);
        }
        $this->assertSame('pass', $this->check($report, 'wallet accounts by market', 'market AE in AED: every customer holds what their own rows moved')['status']);
    }

    public function test_a_customer_right_in_both_markets_is_not_failed_for_the_one_number_the_two_do_not_make(): void
    {
        $this->aCustomerRightInBoth(oneBalance: 150);

        [$exit, $report] = $this->report();

        $this->assertSame(0, $exit, (string) json_encode($report));
        $this->assertSame(['pass', ['customers' => 0, 'explained' => 0]], $this->columnOfSeveral($report));
        $this->assertSame(['customers' => 1, 'rows_without_a_market' => 0], $this->check($report, 'wallet', 'customers compared market by market')['facts']);
        $this->assertSame(0, $this->check($report, 'wallet', self::ONE_BALANCE)['facts']['users']);
    }

    /**
     * The one column goes on recording every movement, and a market that is not switched over is judged by it, so accounts that are right do not make up
     * for a column that is wrong. It is no amount of money there: the report counts the customers and names no figure.
     */
    public function test_a_wrong_one_balance_is_found_though_the_accounts_of_both_markets_are_right(): void
    {
        $this->aCustomerRightInBoth(oneBalance: 9999);

        [$exit, $report, $printed] = $this->report(['--list-unexplained' => 5]);

        $this->assertSame(1, $exit);
        $this->assertSame(['fail', ['customers' => 1, 'explained' => 0, 'listed_user_ids' => [1], 'listed_limit' => 5]], $this->columnOfSeveral($report));
        $this->assertSame(['pass', 0], [$this->check($report, 'wallet', self::ONE_BALANCE)['status'], $this->check($report, 'wallet', self::ONE_BALANCE)['facts']['users']]);
        $this->assertStringNotContainsString('9849', $printed, 'nine thousand of dinars and riyals together is not an amount');

        $evidence = tempnam(sys_get_temp_dir(), 'evidence');
        file_put_contents($evidence, "1 # seen with the customer\n");
        [$exit, $report] = $this->report(['--explained' => $evidence]);
        unlink($evidence);
        $this->assertSame([0, ['pass', ['customers' => 0, 'explained' => 1]]], [$exit, $this->columnOfSeveral($report)]);
    }

    public function test_the_points_of_a_customer_of_two_markets_are_held_against_their_one_balance_the_same_way(): void
    {
        $this->seedCustomer(1, loyaltyPoints: 7);

        foreach (['KW' => 3, 'SA' => 5] as $market => $points) {
            $this->recordMovement('loyalty_point_transactions', customerId: 1, market: $market, credit: $points);
            DB::table(MarketBalanceKind::Loyalty->accountsTable())->insert([
                'customer_id' => 1, 'market' => $market, 'currency_code' => config("gcc.storefronts.countries.{$market}.currency"), 'points' => $points,
            ]);
        }

        [$exit, $report] = $this->report();
        $this->assertSame([1, ['fail', ['customers' => 1, 'explained' => 0]]], [$exit, $this->columnOfSeveral($report, ledger: 'loyalty')]);

        DB::table('users')->update(['loyalty_point' => 8]);
        [$exit, $report] = $this->report();
        $this->assertSame([0, 'pass'], [$exit, $this->columnOfSeveral($report, ledger: 'loyalty')[0]], (string) json_encode($report));
    }

    /** What class F says is what it did: a report that names no wrong customer names how many it left to the other comparisons. */
    public function test_class_f_does_not_say_that_it_compared_a_customer_it_left_out(): void
    {
        $this->aCustomerRightInBoth(oneBalance: 150);

        $said = $this->check($this->report()[1], 'wallet', self::ONE_BALANCE)['detail'];

        $this->assertStringNotContainsString('every balance equals its ledger', $said);
        $this->assertStringContainsString('1 customers of several markets are not among them', $said);
    }

    public function test_a_customer_of_one_market_is_still_held_against_their_one_balance(): void
    {
        $this->seedCustomer(1, walletBalance: 99);
        $this->moved(customerId: 1, market: 'SA', amount: 100, held: 100);

        [$exit, $report] = $this->report();

        $this->assertSame([1, 1], [$exit, $this->check($report, 'wallet', self::ONE_BALANCE)['facts']['users']]);
        $this->assertSame(0, $this->check($report, 'wallet', 'customers compared market by market')['facts']['customers']);
    }

    /** A market that writes to its own account goes on being recorded in the one balance, so switching it over takes nobody out of the comparison. */
    public function test_a_market_that_writes_to_its_own_account_is_still_held_against_the_one_balance_that_records_it(): void
    {
        config(['gcc.storefronts.market_accounts.answers_for' => ['KW'], 'gcc.storefronts.market_accounts.writes_for' => ['KW']]);
        $this->theAccountsAreProvenFor('KW');
        $this->seedCustomer(1, walletBalance: 0);
        $this->moved(customerId: 1, market: 'KW', amount: 50, held: 50);

        [$exit, $report] = $this->report();
        $this->assertSame([1, 1], [$exit, $this->check($report, 'wallet', self::ONE_BALANCE)['facts']['users']]);

        DB::table('users')->update(['wallet_balance' => 50]);
        $this->assertSame(0, $this->report()[0]);
    }

    public function test_rows_that_name_no_market_are_said_to_be_in_the_comparison_of_none(): void
    {
        $this->aCustomerRightInBoth(oneBalance: 157);
        $this->recordMovement('wallet_transactions', customerId: 1, market: null, credit: 7);

        [, $report] = $this->report();
        $check = $this->check($report, 'wallet', 'customers compared market by market');

        $this->assertSame(['warn', 1], [$check['status'], $check['facts']['rows_without_a_market']]);
        $this->assertSame('pass', $this->columnOfSeveral($report)[0], 'the one balance records the row that names no market too');
    }

    public function test_rows_of_several_markets_are_counted_and_their_amounts_are_not_added_up(): void
    {
        $this->recordMovement('wallet_transactions', customerId: 404, market: 'KW', credit: 11.5);
        $this->recordMovement('wallet_transactions', customerId: 404, market: 'SA', credit: 22.25);

        [, $report, $printed] = $this->report();
        $check = $this->check($report, 'wallet', 'class B: ledger rows of a user that no longer exists');

        $this->assertSame([2, 'not added up: the rows can be of more than one market'], [$check['facts']['rows'], $check['facts']['net']]);
        $this->assertStringNotContainsString('33.75', $printed, 'eleven and a half dinars and twenty-two riyals are not thirty-three of anything');
    }

    public function test_while_the_accounts_are_off_there_is_one_balance_and_one_number(): void
    {
        config(['gcc.storefronts.market_accounts.enabled' => false]);
        $this->seedCustomer(1, walletBalance: 150);
        $this->moved(customerId: 1, market: 'KW', amount: 50, held: 45);
        $this->moved(customerId: 1, market: 'SA', amount: 100, held: 105);

        [$exit, $report] = $this->report();

        $this->assertSame(0, $exit, (string) json_encode($report));
        $this->assertNotContains('customers compared market by market', array_column($report['checks'], 'name'));
        $this->assertStringContainsString('not compared', $this->check($report, 'accounts by market', 'the accounts can be compared')['detail']);
    }

    private function aCustomerRightInBoth(float $oneBalance): void
    {
        $this->seedCustomer(1, walletBalance: $oneBalance);
        $this->moved(customerId: 1, market: 'KW', amount: 50, held: 50);
        $this->moved(customerId: 1, market: 'SA', amount: 100, held: 100);
    }

    /**
     * @param array<string, mixed> $report
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function columnOfSeveral(array $report, string $ledger = 'wallet'): array
    {
        $check = $this->check($report, $ledger, self::COLUMN_OF_SEVERAL);

        return [$check['status'], $check['facts']];
    }

    /** A movement of the customer in the market, and what the market's own account says it holds of it. */
    private function moved(int $customerId, string $market, float $amount, float $held): void
    {
        $this->recordMovement('wallet_transactions', customerId: $customerId, market: $market, credit: $amount);
        DB::table(MarketBalanceKind::Wallet->accountsTable())->insert([
            'customer_id' => $customerId, 'market' => $market, 'currency_code' => config("gcc.storefronts.countries.{$market}.currency"), 'balance' => $held,
        ]);
    }

    /**
     * @param array<string, mixed> $options
     * @return array{0: int, 1: array<string, mixed>, 2: string}
     */
    private function report(array $options = []): array
    {
        $exit = Artisan::call('wallet:reconcile', $options + ['--json' => true, '--skip-order-match' => true]);
        $printed = Artisan::output();

        return [$exit, (array) json_decode($printed, true), $printed];
    }

    /**
     * @param array<string, mixed> $report
     * @return array<string, mixed>
     */
    private function check(array $report, string $section, string $name): array
    {
        $found = array_values(array_filter($report['checks'] ?? [], static fn (array $check): bool => $check['section'] === $section && $check['name'] === $name));
        $this->assertCount(1, $found, "{$section}/{$name}");

        return $found[0];
    }
}
