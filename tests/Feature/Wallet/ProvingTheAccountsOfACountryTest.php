<?php

namespace Tests\Feature\Wallet;

use App\Services\Wallet\ProvenMarketAccounts;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsMarketAccountSchema;
use Tests\TestCase;

/**
 * `wallet:prove-market-accounts`: a country is listed for its own balances only after its accounts were held against its ledgers and the operator
 * recorded it (E-01, step 4). What it refuses is what a customer would otherwise be shown wrong.
 */
final class ProvingTheAccountsOfACountryTest extends TestCase
{
    use BuildsMarketAccountSchema;

    private const CUSTOMER = 1;

    /** Stands for the name of the database the test runs on, which a data provider cannot ask. */
    private const THIS_DATABASE = 'this database';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildMarketAccountSchema();
        $this->runMarketAccountMigration();
        $this->withMarketAccountsOn();
        $this->seedCustomer(self::CUSTOMER, walletBalance: 100, loyaltyPoints: 50);
        // 30.255 dinars and 40 points were moved in Kuwait, and its accounts hold them.
        $this->recordMovement('wallet_transactions', self::CUSTOMER, 'KW', credit: 40.255, debit: 10);
        $this->recordMovement('loyalty_point_transactions', self::CUSTOMER, 'KW', credit: 40);
        $this->theAccountsOf('KW', wallet: 30.255, points: 40);
    }

    public function test_accounts_that_agree_are_proven_only_when_the_operator_says_write(): void
    {
        $this->assertSame(0, $this->prove('KW', ['--expect-database' => self::THIS_DATABASE]));
        $this->assertStringContainsString('Nothing was written.', Artisan::output());
        $this->assertFalse($this->isProven('KW'));

        $this->assertSame(0, $this->prove('kw', ['--write' => true, '--expect-database' => self::THIS_DATABASE]));
        $this->assertTrue($this->isProven('KW'));
        $this->assertFalse($this->isProven('SA'), 'and no other country is');
    }

    public function test_the_proof_is_taken_away_by_hand(): void
    {
        $this->prove('KW', ['--write' => true, '--expect-database' => self::THIS_DATABASE]);

        $this->assertSame(1, $this->prove('KW', ['--withdraw' => true]), 'which is a write too');
        $this->assertTrue($this->isProven('KW'));
        $this->assertSame(0, $this->prove('KW', ['--withdraw' => true, '--write' => true, '--expect-database' => self::THIS_DATABASE]));
        $this->assertFalse($this->isProven('KW'));
    }

    /** @return array<string, array{string, string, array<string, float|string>}> */
    public static function accountsThatDoNotAgree(): array
    {
        return [
            'a fils too much in the wallet' => ['customer_market_wallet_accounts', 'balance', ['balance' => 30.256]],
            'a point too few' => ['customer_market_loyalty_accounts', 'points', ['points' => 39]],
            'the wallet kept in another currency' => ['customer_market_wallet_accounts', 'currency_code', ['currency_code' => 'SAR']],
        ];
    }

    /** @param array<string, float|string> $as */
    #[DataProvider('accountsThatDoNotAgree')]
    public function test_a_difference_leaves_the_country_unproven(string $table, string $column, array $as): void
    {
        DB::table($table)->where('market', 'KW')->update($as);

        $this->assertSame(1, $this->prove('KW', ['--write' => true, '--expect-database' => self::THIS_DATABASE]), $column);
        $this->assertFalse($this->isProven('KW'));
    }

    /** Two customers whose differences cancel are two wrong balances. */
    public function test_differences_that_cancel_across_customers_are_differences(): void
    {
        $this->seedCustomer(2, walletBalance: 5);
        $this->recordMovement('wallet_transactions', 2, 'KW', credit: 5);
        DB::table('customer_market_wallet_accounts')->insert(['customer_id' => 2, 'market' => 'KW', 'currency_code' => 'KWD', 'balance' => 4]);
        DB::table('customer_market_wallet_accounts')->where('customer_id', self::CUSTOMER)->update(['balance' => 31.255]);

        $this->assertSame(1, $this->prove('KW', ['--write' => true, '--expect-database' => self::THIS_DATABASE]));
        $this->assertFalse($this->isProven('KW'));
    }

    /** The rows of before the countries are the default country's history, so it waits for them to be named. Another country does not. */
    public function test_the_default_country_waits_until_every_row_names_one(): void
    {
        $this->recordMovement('wallet_transactions', self::CUSTOMER, null, credit: 69.745);
        $this->recordMovement('loyalty_point_transactions', self::CUSTOMER, 'SA', credit: 10);
        $this->theAccountsOf('SA', wallet: 0, points: 10);

        $this->assertSame(1, $this->prove('SA', ['--write' => true, '--expect-database' => self::THIS_DATABASE]));
        $this->assertStringContainsString('1 rows name no country', Artisan::output());
        $this->assertSame(0, $this->prove('KW', ['--write' => true, '--expect-database' => self::THIS_DATABASE]));

        DB::table('wallet_transactions')->whereNull('storefront_country')->update(['storefront_country' => 'SA']);
        DB::table('customer_market_wallet_accounts')->where('market', 'SA')->update(['balance' => 69.745]);

        $this->assertSame(0, $this->prove('SA', ['--write' => true, '--expect-database' => self::THIS_DATABASE]));
        $this->assertTrue($this->isProven('SA'));
    }

    /** @return array<string, array{string, array<string, mixed>, array<string, mixed>, string}> */
    public static function runsItRefuses(): array
    {
        $here = ['--expect-database' => self::THIS_DATABASE];

        return [
            'a country nobody serves' => ['FR', $here, [], 'FR'],
            'a write to a database it does not name' => ['KW', ['--write' => true], [], '--expect-database'],
            'a write to another database than the one it names' => ['KW', ['--write' => true, '--expect-database' => 'live'], [], "not to 'live'"],
            'a tolerance that is not a number' => ['KW', $here + ['--tolerance' => 'any'], [], '--tolerance'],
            'accounts that are off' => ['KW', $here, ['gcc.storefronts.market_accounts.enabled' => false], 'market accounts are off'],
        ];
    }

    /**
     * @param array<string, mixed> $options
     * @param array<string, mixed> $settings
     */
    #[DataProvider('runsItRefuses')]
    public function test_it_refuses(string $market, array $options, array $settings, string $because): void
    {
        config($settings);

        $this->assertSame(1, $this->prove($market, $options + ['--write' => false]));
        $this->assertStringContainsString($because, Artisan::output());
        $this->assertSame(0, DB::table('business_settings')->where('type', 'like', 'market_accounts_proven_%')->count());
    }

    /** @param array<string, mixed> $options */
    private function prove(string $market, array $options = []): int
    {
        $options = array_map(static fn (mixed $value): mixed => $value === self::THIS_DATABASE ? DB::connection()->getDatabaseName() : $value, $options);

        return Artisan::call('wallet:prove-market-accounts', ['market' => $market] + $options);
    }

    private function isProven(string $market): bool
    {
        return app(ProvenMarketAccounts::class)->holds($market);
    }

    private function theAccountsOf(string $market, float $wallet, float $points): void
    {
        $account = ['customer_id' => self::CUSTOMER, 'market' => $market, 'currency_code' => $market === 'KW' ? 'KWD' : 'SAR'];
        DB::table('customer_market_wallet_accounts')->insert($account + ['balance' => $wallet]);
        DB::table('customer_market_loyalty_accounts')->insert($account + ['points' => $points]);
    }
}
