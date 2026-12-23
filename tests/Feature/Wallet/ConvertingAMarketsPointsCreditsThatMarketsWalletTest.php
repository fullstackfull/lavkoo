<?php

namespace Tests\Feature\Wallet;

use App\Enums\Wallet\MarketBalanceKind;
use App\Models\User;
use App\Services\Loyalty\PointsToWalletConversion;
use App\Services\Storefront\StorefrontResolver;
use App\Services\Wallet\CustomerMarketBalances;
use App\Utils\CustomerManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsMarketAccountSchema;
use Tests\Support\Loyalty\LoyaltyTables;
use Tests\Support\RestoresLanguageFiles;
use Tests\Support\Wallet\ProvesMarketAccounts;
use Tests\TestCase;

/**
 * E-47: converting a market's points credits THAT market's wallet, and takes the points out of that market's own points.
 *
 * A conversion is the one movement of the four where the market is the REQUEST'S and not an order's: the customer is converting their
 * own points while they are shopping somewhere, and `App\Services\Loyalty\PointsToWalletConversion` passes no origin to either half --
 * there is no order behind it. `App\Services\Storefront\LedgerAttribution` falls back to the market the request is served from for
 * exactly that case, so both halves of a conversion are recorded in the market the customer is in, and with the write slice
 * (E-01, GCC-15 slice 4) both are APPLIED there too.
 *
 * The two halves are written by two different writers in one database transaction -- the wallet credit by
 * `App\Utils\CustomerManager::create_wallet_transaction` and the points debit by
 * `App\Repositories\LoyaltyPointTransactionRepository::addLoyaltyPointTransaction` -- so this is also where the two halves could
 * disagree about which market a conversion was in. They cannot: each reads the market off the row it is writing, and both rows are
 * attributed from the same request.
 */
class ConvertingAMarketsPointsCreditsThatMarketsWalletTest extends TestCase
{
    use BuildsMarketAccountSchema;
    use RestoresLanguageFiles;
    use ProvesMarketAccounts;

    private const CUSTOMER = 1;

    private const POINTS_CONVERTED = 200.0;

    /** The platform's rate: 100 points to one dollar's worth, and the riyal is the store's own money at an exchange rate of 1. */
    private const WORTH_OF_THE_POINTS = 2.0;

    private const IN_THE_KUWAITI_WALLET = 30.0;

    private const IN_THE_KUWAITI_POINTS = 500.0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildMarketAccountSchema();
        $this->runMarketAccountMigration();
        $this->withMarketAccountsOn();
        $this->seedCustomer(self::CUSTOMER, walletBalance: 100.0, loyaltyPoints: 900.0);
        DB::table('business_settings')->insert([
            ['type' => 'wallet_status', 'value' => '1'],
            ['type' => 'loyalty_point_status', 'value' => '1'],
            ['type' => 'loyalty_point_exchange_rate', 'value' => '100'],
        ]);
        LoyaltyTables::adoptTheProgrammeIn(country: 'KW', currency: 'KWD');
        clearWebConfigCacheKeys();
        // The wallet writer records which method was paid with; the column is on the real table and not on the ledger the market-account
        // harness builds, so it is added here as `2023_08_26_173523_add_payment_method_column_to_wallet_transactions_table` declares it.
        Schema::table(MarketBalanceKind::Wallet->ledgerTable(), static function (Blueprint $table): void {
            $table->string('payment_method', 191)->nullable();
        });
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    public function test_with_no_market_listed_a_conversion_moves_the_one_wallet_and_the_one_points_balance(): void
    {
        $this->theKuwaitiAccounts();

        $this->assertNotFalse($this->convertIn('KW'));

        $this->assertSame(100.0 + self::WORTH_OF_THE_POINTS, $this->theWalletColumn());
        $this->assertSame(900.0 - self::POINTS_CONVERTED, $this->thePointsColumn());
        $this->assertSame(self::IN_THE_KUWAITI_WALLET, $this->marketWalletBalance(self::CUSTOMER, 'KW'), 'and the accounts are untouched without the mirror');
        $this->assertSame(self::IN_THE_KUWAITI_POINTS, $this->marketLoyaltyPoints(self::CUSTOMER, 'KW'));
    }

    public function test_converting_kuwaiti_points_credits_the_kuwaiti_wallet_and_debits_the_kuwaiti_points(): void
    {
        $this->theKuwaitiAccounts();
        $this->theSaudiAccounts();
        $this->marketsWritingToTheirAccount('KW', 'SA');

        $this->assertNotFalse($this->convertIn('KW'));

        $this->assertSame(self::IN_THE_KUWAITI_WALLET + self::WORTH_OF_THE_POINTS, $this->marketWalletBalance(self::CUSTOMER, 'KW'));
        $this->assertSame(self::IN_THE_KUWAITI_POINTS - self::POINTS_CONVERTED, $this->marketLoyaltyPoints(self::CUSTOMER, 'KW'));
        $this->assertSame(10.0, $this->marketWalletBalance(self::CUSTOMER, 'SA'), 'E-47: no other market was credited');
        $this->assertSame(20.0, $this->marketLoyaltyPoints(self::CUSTOMER, 'SA'), 'nor debited');
    }

    /** Both rows of one conversion name the same market, which is the market the customer was in. */
    public function test_both_halves_of_the_conversion_are_recorded_in_the_same_market(): void
    {
        $this->theKuwaitiAccounts();
        $this->marketsWritingToTheirAccount('KW');

        $this->convertIn('KW');

        $this->assertSame('KW', DB::table(MarketBalanceKind::Wallet->ledgerTable())->value('storefront_country'));
        $this->assertSame('KW', DB::table(MarketBalanceKind::Loyalty->ledgerTable())->value('storefront_country'));
        $this->assertSame(
            self::IN_THE_KUWAITI_WALLET + self::WORTH_OF_THE_POINTS,
            (float) DB::table(MarketBalanceKind::Wallet->ledgerTable())->value('balance'),
            "the wallet row carries that market's balance",
        );
        $this->assertSame(
            self::IN_THE_KUWAITI_POINTS - self::POINTS_CONVERTED,
            (float) DB::table(MarketBalanceKind::Loyalty->ledgerTable())->value('balance'),
            "and the points row that market's points",
        );
    }

    /**
     * A conversion is one transaction: the wallet is credited first and the points debited second, and if the points cannot be taken
     * nothing at all is left behind. With the market's own points too small the second half refuses, so the first half is rolled back --
     * including the credit already applied to the market's wallet ACCOUNT, which is the half this slice added.
     */
    public function test_a_conversion_the_markets_points_cannot_pay_leaves_nothing_behind(): void
    {
        app(CustomerMarketBalances::class)->credit(kind: MarketBalanceKind::Wallet, customerId: self::CUSTOMER, market: 'KW', amount: self::IN_THE_KUWAITI_WALLET);
        app(CustomerMarketBalances::class)->credit(kind: MarketBalanceKind::Loyalty, customerId: self::CUSTOMER, market: 'KW', amount: 10.0);
        $this->marketsWritingToTheirAccount('KW');

        $this->assertFalse($this->convertIn('KW'));

        $this->assertSame(self::IN_THE_KUWAITI_WALLET, $this->marketWalletBalance(self::CUSTOMER, 'KW'), 'the wallet credit was rolled back');
        $this->assertSame(10.0, $this->marketLoyaltyPoints(self::CUSTOMER, 'KW'));
        $this->assertSame(100.0, $this->theWalletColumn());
        $this->assertSame(900.0, $this->thePointsColumn());
        $this->assertSame(0, DB::table(MarketBalanceKind::Wallet->ledgerTable())->count());
        $this->assertSame(0, DB::table(MarketBalanceKind::Loyalty->ledgerTable())->count());
    }

    // ---- helpers ---------------------------------------------------------------------------------------------------------

    /** The conversion as `RestAPI\v1\UserLoyaltyController` makes it: the API's formula, and no origin, because there is no order. */
    private function convertIn(string $market): mixed
    {
        return StorefrontResolver::fromConfig()->context(explicitChoice: $market)->serve(
            fn (): mixed => app(PointsToWalletConversion::class)->convert(
                customerId: self::CUSTOMER,
                points: self::POINTS_CONVERTED,
                creditWallet: static fn (): mixed => CustomerManager::create_wallet_transaction(
                    self::CUSTOMER,
                    self::POINTS_CONVERTED,
                    'loyalty_point',
                    'point_to_wallet',
                ),
            ),
        );
    }

    private function theKuwaitiAccounts(): void
    {
        app(CustomerMarketBalances::class)->credit(kind: MarketBalanceKind::Wallet, customerId: self::CUSTOMER, market: 'KW', amount: self::IN_THE_KUWAITI_WALLET);
        app(CustomerMarketBalances::class)->credit(kind: MarketBalanceKind::Loyalty, customerId: self::CUSTOMER, market: 'KW', amount: self::IN_THE_KUWAITI_POINTS);
    }

    private function theSaudiAccounts(): void
    {
        app(CustomerMarketBalances::class)->credit(kind: MarketBalanceKind::Wallet, customerId: self::CUSTOMER, market: 'SA', amount: 10.0);
        app(CustomerMarketBalances::class)->credit(kind: MarketBalanceKind::Loyalty, customerId: self::CUSTOMER, market: 'SA', amount: 20.0);
    }

    private function marketsWritingToTheirAccount(string ...$markets): void
    {
        config(['gcc.storefronts.market_accounts.writes_for' => $markets, 'gcc.storefronts.market_accounts.answers_for' => $markets]);
        $this->theAccountsAreProvenFor(...$markets);
    }

    private function theWalletColumn(): float
    {
        return (float) User::query()->findOrFail(self::CUSTOMER)->wallet_balance;
    }

    private function thePointsColumn(): float
    {
        return (float) User::query()->findOrFail(self::CUSTOMER)->loyalty_point;
    }
}
