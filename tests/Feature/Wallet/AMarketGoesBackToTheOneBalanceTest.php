<?php

namespace Tests\Feature\Wallet;

use App\Enums\Wallet\MarketBalanceKind;
use App\Models\User;
use App\Services\Customer\CustomerWalletWriter;
use App\Services\Storefront\LedgerOrigin;
use App\Services\Storefront\StorefrontResolver;
use App\Services\Wallet\CustomerMarketBalances;
use App\Services\Wallet\MarketBalanceAuthority;
use App\Utils\CustomerManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsApiAddressSchema;
use Tests\Support\BuildsMarketAccountSchema;
use Tests\Support\BuildsWalletAndVendorLedgerSchema;
use Tests\Support\CapturesTableState;
use Tests\Support\Loyalty\LoyaltyTables;
use Tests\Support\RestoresLanguageFiles;
use Tests\Support\Wallet\ProvesMarketAccounts;
use Tests\TestCase;

/**
 * The way back of the two balance switches (docs/gcc/E01-REHEARSAL-RUNBOOK.md, sections 5 and 6): a market is taken out of `answers_for` and
 * `writes_for` AFTER money and points moved through its own accounts, and nobody's money appears, disappears or changes hands.
 *
 * Going forward is measured by {@see MarketWritesToItsOwnAccountTest} and {@see MarketPointsStayInTheirMarketTest}. What makes the way back
 * safe is one property: the `users` column goes on recording every movement of a listed market, so it is the sum of the accounts on the day
 * the lists are emptied. It is held here on what a customer meets -- the figure the app's profile answers, and the largest amount that can be
 * spent -- for a customer whose whole balance is the market's, for one with money in two markets, and for a market that stays listed.
 *
 * Between the two lists the market still answers from its account while its movements are written to the column, and it is the mirror
 * (`shadow_writes`) that keeps that account true. So the lists are emptied one at a time only while the mirror is on; with it off they are
 * emptied together, and the last case holds that this too is right.
 */
class AMarketGoesBackToTheOneBalanceTest extends TestCase
{
    use BuildsApiAddressSchema;
    use BuildsMarketAccountSchema;
    use BuildsWalletAndVendorLedgerSchema;
    use CapturesTableState;
    use RestoresLanguageFiles;
    use ProvesMarketAccounts;

    private const TABLES_THAT_HOLD_MONEY = [
        'users', 'wallet_transactions', 'loyalty_point_transactions', 'customer_market_wallet_accounts', 'customer_market_loyalty_accounts',
    ];

    /** Money and points in Riyadh and in Kuwait City. */
    private User $ofTwoMarkets;

    /** Never bought anywhere but in Kuwait, so the figure of the account and the figure of the column are the same money. */
    private User $ofKuwait;

    private int $orders = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildCustomerLedgerTables();
        $this->createOrdersOfTheMarkets();
        $this->theMoneyOfTheMarkets();
        $this->useThrowawayPassportKeys();
        $this->runMarketAccountMigration();
        $this->withMarketAccountsOn();
        config(['gcc.storefronts.market_accounts.shadow_writes' => true]);

        $this->ofTwoMarkets = $this->aCustomer();
        $this->ofKuwait = $this->aCustomer();

        $this->holds($this->ofTwoMarkets, 'SA', money: 100.0, points: 30);
        $this->holds($this->ofTwoMarkets, 'KW', money: 40.0, points: 20);
        $this->holds($this->ofKuwait, 'KW', money: 30.0, points: 10);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /** @return array<string, array{list<string>}> */
    public static function waysOutOfTheTwoLists(): array
    {
        return [
            'writes first, as the runbook says' => [['writes_for', 'answers_for']],
            'reads first' => [['answers_for', 'writes_for']],
        ];
    }

    /** @param list<string> $lists */
    #[DataProvider('waysOutOfTheTwoLists')]
    public function test_nothing_is_written_and_every_customer_sees_and_can_spend_what_was_theirs(array $lists): void
    {
        $this->marketsWithTheirOwnBalance('KW');
        $this->moneyAndPointsMoveIn('KW');

        $this->assertSame([44.25, 25], $this->seenIn('KW', $this->ofTwoMarkets), 'the switched-over market answers its own account');
        $this->assertSame([34.25, 15], $this->seenIn('KW', $this->ofKuwait));
        $this->assertSame([144.25, 55], $this->recordedFor($this->ofTwoMarkets));
        $moved = $this->stateOf(self::TABLES_THAT_HOLD_MONEY);

        foreach ($lists as $list) {
            $this->takeOutOf($list, 'KW');

            $this->assertSame([], app(MarketBalanceAuthority::class)->marketsWritingToTheirAccount(), 'neither list alone is a switch for writes');
            $this->assertSame($moved, $this->stateOf(self::TABLES_THAT_HOLD_MONEY), 'emptying a list writes to no balance and to no ledger');
            $this->assertSame([34.25, 15], $this->seenIn('KW', $this->ofKuwait), 'the same figure, whichever of the two balances answers it');
        }

        $this->assertSame([144.25, 55], $this->seenIn('KW', $this->ofTwoMarkets), 'one balance again, and it is the sum of what the markets held');
        $this->assertSame([144.25, 55], $this->seenIn('SA', $this->ofTwoMarkets));

        $this->assertFalse($this->spendIn('KW', $this->ofKuwait, 34.26), 'not a fils more than the figure on the screen');
        $this->assertFalse($this->convertIn('KW', $this->ofKuwait, 16));
        $this->assertSame($moved, $this->stateOf(self::TABLES_THAT_HOLD_MONEY), 'and a refusal writes nothing');

        $this->assertNotFalse($this->spendIn('KW', $this->ofKuwait, 34.25), 'and all of it');
        $this->assertTrue($this->convertIn('KW', $this->ofKuwait, 15));

        $this->assertSame([0.0, 0], $this->recordedFor($this->ofKuwait));
        $this->assertSame([144.25, 55], $this->recordedFor($this->ofTwoMarkets), "one customer's spending is no other customer's");
        $this->assertTheMarketsHoldWhatTheOneBalanceSays();
    }

    /** The step between the two lists is a state the platform may stay in for a day, so money moves in it too. */
    public function test_between_the_two_lists_a_movement_reaches_the_figure_the_customer_reads(): void
    {
        $this->marketsWithTheirOwnBalance('KW');
        $this->moneyAndPointsMoveIn('KW');
        $this->takeOutOf('writes_for', 'KW');

        $this->assertNotFalse($this->topUpIn('KW', $this->ofTwoMarkets, 5.5));
        $this->assertNotFalse($this->spendIn('KW', $this->ofKuwait, 4.25));
        $this->earnIn('KW', $this->ofKuwait);

        $this->assertSame([49.75, 25], $this->seenIn('KW', $this->ofTwoMarkets));
        $this->assertSame([30.0, 25], $this->seenIn('KW', $this->ofKuwait));
        $this->assertFalse($this->spendIn('KW', $this->ofTwoMarkets, 49.76), 'the money of Riyadh is still not spent in Kuwait City');
        $this->assertTheMarketsHoldWhatTheOneBalanceSays();
    }

    /** One market goes back and the next one stays: what is held there is neither shown to the other nor spent by it. */
    public function test_a_market_that_stays_listed_keeps_its_own_money_through_it(): void
    {
        $this->holds($this->ofTwoMarkets, 'AE', money: 20.0, points: 10);
        $this->marketsWithTheirOwnBalance('KW', 'AE');
        $this->moneyAndPointsMoveIn('KW');

        $this->takeOutOf('writes_for', 'KW');
        $this->takeOutOf('answers_for', 'KW');

        $this->assertSame(['AE'], app(MarketBalanceAuthority::class)->marketsWritingToTheirAccount());
        $this->assertSame([20.0, 10], $this->seenIn('AE', $this->ofTwoMarkets));

        $this->assertNotFalse($this->spendIn('KW', $this->ofTwoMarkets, 40.0));
        $this->assertTrue($this->convertIn('KW', $this->ofTwoMarkets, 25));

        $this->assertSame([20.0, 10], $this->seenIn('AE', $this->ofTwoMarkets), 'a debit in the market that went back took nothing from it');
        $this->assertFalse($this->spendIn('AE', $this->ofTwoMarkets, 20.01));
        $this->assertNotFalse($this->spendIn('AE', $this->ofTwoMarkets, 20.0));
        $this->assertTheMarketsHoldWhatTheOneBalanceSays();
    }

    /** With no mirror nothing feeds an account once its market is out of `writes_for`, so both lists go together and the column answers. */
    public function test_with_the_mirror_off_the_two_lists_are_emptied_together_and_the_one_balance_is_right(): void
    {
        config(['gcc.storefronts.market_accounts.shadow_writes' => false]);
        $this->marketsWithTheirOwnBalance('KW');
        $this->moneyAndPointsMoveIn('KW');
        $moved = $this->stateOf(self::TABLES_THAT_HOLD_MONEY);

        $this->marketsWithTheirOwnBalance();

        $this->assertSame($moved, $this->stateOf(self::TABLES_THAT_HOLD_MONEY));
        $this->assertSame([34.25, 15], $this->seenIn('KW', $this->ofKuwait));

        $this->assertNotFalse($this->topUpIn('KW', $this->ofKuwait, 5.75));
        $this->assertSame([40.0, 15], $this->seenIn('KW', $this->ofKuwait));
        $this->assertFalse($this->spendIn('KW', $this->ofKuwait, 40.01));
        $this->assertNotFalse($this->spendIn('KW', $this->ofKuwait, 40.0));
        $this->assertSame([144.25, 55], $this->recordedFor($this->ofTwoMarkets));
    }

    // ---- the movements, each through the writer the platform has for it --------------------------------------------------------

    /** For each customer: 12.5 in, 11 out, 2.75 back; five points spent and ten earned. */
    private function moneyAndPointsMoveIn(string $market): void
    {
        foreach ([$this->ofTwoMarkets, $this->ofKuwait] as $customer) {
            $this->assertNotFalse($this->topUpIn($market, $customer, 12.5));
            $this->assertNotFalse($this->spendIn($market, $customer, 11.0));
            $this->assertNotFalse($this->moveIn($market, $customer, 2.75, 'order_refund'));
            $this->assertTrue($this->convertIn($market, $customer, 5));
            $this->earnIn($market, $customer);
        }
    }

    private function topUpIn(string $market, User $customer, float $amount): mixed
    {
        return $this->moveIn($market, $customer, $amount, 'add_fund_by_admin');
    }

    private function spendIn(string $market, User $customer, float $amount): mixed
    {
        return $this->moveIn($market, $customer, $amount, 'order_place');
    }

    private function moveIn(string $market, User $customer, float $amount, string $type): mixed
    {
        return StorefrontResolver::fromConfig()->context(explicitChoice: $market)->serve(static fn (): mixed => CustomerWalletWriter::record(
            customerId: $customer->id,
            amount: $amount,
            transactionType: $type,
            reference: $type,
        ));
    }

    private function earnIn(string $market, User $customer): void
    {
        $order = $this->anOrderSoldIn(orderId: ++$this->orders, market: $market, customerId: $customer->id);

        $this->assertTrue(CustomerManager::create_loyalty_point_transaction(
            $customer->id,
            (string) $order,
            100.0,
            'order_place',
            origin: LedgerOrigin::order(id: $order),
        ));
    }

    private function convertIn(string $market, User $customer, int $points): bool
    {
        $order = $this->anOrderSoldIn(orderId: ++$this->orders, market: $market, customerId: $customer->id);

        return CustomerManager::create_loyalty_point_transaction(
            $customer->id,
            'conversion',
            $points,
            'point_to_wallet',
            origin: LedgerOrigin::order(id: $order),
        );
    }

    // ---- what is read ----------------------------------------------------------------------------------------------------------

    /** @return array{float, int} the money and the points the app shows this customer in that market */
    private function seenIn(string $market, User $customer): array
    {
        $this->actingAs(User::query()->findOrFail($customer->id), 'api');
        $profile = $this->withHeader(StorefrontResolver::HEADER, $market)->getJson('/api/v1/customer/info')->assertOk()->json();

        return [(float) $profile['wallet_balance'], $profile['loyalty_point']];
    }

    /** @return array{float, int} what the one row of the customer says */
    private function recordedFor(User $customer): array
    {
        $row = DB::table('users')->where('id', $customer->id)->first();

        return [round((float) $row->wallet_balance, 6), (int) round((float) $row->loyalty_point)];
    }

    private function assertTheMarketsHoldWhatTheOneBalanceSays(): void
    {
        foreach ([$this->ofTwoMarkets, $this->ofKuwait] as $customer) {
            $this->assertSame($this->recordedFor($customer), [
                round((float) DB::table('customer_market_wallet_accounts')->where('customer_id', $customer->id)->sum('balance'), 6),
                (int) round((float) DB::table('customer_market_loyalty_accounts')->where('customer_id', $customer->id)->sum('points')),
            ]);
        }
    }

    // ---- the switches and the world --------------------------------------------------------------------------------------------

    /** Rule 1: a market reads its own account before it writes to it, so the two lists are set together. */
    private function marketsWithTheirOwnBalance(string ...$markets): void
    {
        config(['gcc.storefronts.market_accounts.answers_for' => $markets, 'gcc.storefronts.market_accounts.writes_for' => $markets]);
        $this->theAccountsAreProvenFor(...$markets);
    }

    private function takeOutOf(string $list, string $market): void
    {
        $key = "gcc.storefronts.market_accounts.{$list}";

        config([$key => array_values(array_diff((array) config($key), [$market]))]);
    }

    /** Money and points that came in while no market was listed, and the account the backfill then opens for them. */
    private function holds(User $customer, string $market, float $money, int $points): void
    {
        config(['gcc.storefronts.market_accounts.shadow_writes' => false]);
        $this->assertNotFalse($this->topUpIn($market, $customer, $money));
        for ($earned = 0; $earned < $points; $earned += 10) {
            $this->earnIn($market, $customer);
        }
        config(['gcc.storefronts.market_accounts.shadow_writes' => true]);

        foreach ([[MarketBalanceKind::Wallet, $money], [MarketBalanceKind::Loyalty, (float) $points]] as [$kind, $amount]) {
            $opened = app(CustomerMarketBalances::class)->credit(kind: $kind, customerId: $customer->id, market: $market, amount: $amount);
            $this->assertTrue($opened->applied, "no {$kind->value} account was opened in {$market}");
        }
    }

    private function aCustomer(): User
    {
        return User::query()->findOrFail($this->makeCustomer(['wallet_balance' => 0, 'loyalty_point' => 0])->id);
    }

    /** An account is opened in the money its market sells in, so the platform has to know those currencies; its own is the riyal. */
    private function theMoneyOfTheMarkets(): void
    {
        Schema::create('currencies', static function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->string('symbol')->nullable();
            $table->string('code')->nullable();
            $table->string('exchange_rate')->default(1);
            $table->boolean('status')->default(true);
            $table->timestamps();
        });

        foreach (self::MARKET_CURRENCIES as $code => $id) {
            DB::table('currencies')->insert(['id' => $id, 'name' => $code, 'symbol' => $code, 'code' => $code, 'exchange_rate' => 1, 'status' => 1]);
        }

        DB::table('business_settings')->insert([
            ['type' => 'currency_model', 'value' => 'single_currency'],
            ['type' => 'system_default_currency', 'value' => (string) self::MARKET_CURRENCIES['SAR']],
            ['type' => 'decimal_point_settings', 'value' => '2'],
            ['type' => 'wallet_status', 'value' => '1'],
            ['type' => 'loyalty_point_status', 'value' => '1'],
            ['type' => 'loyalty_point_item_purchase_point', 'value' => '10'],
            ['type' => 'loyalty_point_exchange_rate', 'value' => '100'],
        ]);
        LoyaltyTables::adoptTheProgrammeIn(country: 'KW', currency: 'KWD');
        LoyaltyTables::adoptTheProgrammeIn(country: 'AE', currency: 'AED');
        clearWebConfigCacheKeys();
    }
}
