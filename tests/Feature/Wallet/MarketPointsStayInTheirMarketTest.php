<?php

namespace Tests\Feature\Wallet;

use App\Contracts\Repositories\LoyaltyPointTransactionRepositoryInterface;
use App\Enums\Wallet\MarketBalanceKind;
use App\Models\User;
use App\Services\Storefront\LedgerOrigin;
use App\Services\Wallet\CustomerMarketBalances;
use App\Utils\CustomerManager;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsMarketAccountSchema;
use Tests\Support\Loyalty\LoyaltyTables;
use Tests\Support\RestoresLanguageFiles;
use Tests\Support\Wallet\ProvesMarketAccounts;
use Tests\TestCase;

/**
 * E-46 and E-47, and the loyalty half of GCC-15 slice 4: the points of a switched-over market are earned, spent and refunded in THAT
 * market's own account, and the one `users.loyalty_point` column goes on being kept.
 *
 * The wallet half is `MarketWritesToItsOwnAccountTest`; this is the same rule for points, and the market is read the same way -- off the
 * LEDGER ROW, which for points is the only way it can be read. Both writers of a customer's points are reached from a panel or a seller
 * API (the admin order page, the vendor order page, the seller API's three status changes), where `StorefrontCatalog::country()` answers
 * null, correctly: a panel sees every market at once. Only the ORDER knows which market it was sold in, which is what
 * `App\Services\Loyalty\LoyaltyEarning` reads for the rate and `App\Services\Storefront\LedgerAttribution` reads for the row.
 *
 * What is measured:
 *
 *  - **an empty list is the platform of today**, down to the figure on the ledger row;
 *  - **points earned on a Kuwaiti order leave the Saudi points balance untouched** -- which is E-46, stated as points;
 *  - **the ledger row carries the points that market's account ends with**, because a statement of that market is read against it;
 *  - **a conversion is judged against the points of the market it is made in**, and refused when that market cannot pay it even though
 *    the one column could;
 *  - **a refund is judged against the same points**, through the one rule that says what a refund below zero does;
 *  - **the first points of a market open its account, and what an account refuses is written NOWHERE**;
 *  - **the one column stays the total of what the markets hold**, which is what makes the switch reversible.
 *
 * Both writers are driven, because both exist: `App\Utils\CustomerManager::create_loyalty_point_transaction` (the seller API's path) and
 * `App\Repositories\LoyaltyPointTransactionRepository::addLoyaltyPointTransaction` (the admin and vendor pages').
 */
class MarketPointsStayInTheirMarketTest extends TestCase
{
    use BuildsMarketAccountSchema;
    use RestoresLanguageFiles;
    use ProvesMarketAccounts;

    private const CUSTOMER = 1;

    /** What the one `users` column holds: the points of a platform that has never had a second market. */
    private const IN_THE_USERS_ROW = 500.0;

    private const IN_THE_KUWAITI_ACCOUNT = 80.0;

    /** A Kuwaiti order of 100.0 at 10 points per 100 earns 10, which is what `loyalty_point_item_purchase_point` says. */
    private const ORDER_AMOUNT = 100.0;

    private const POINTS_EARNED = 10.0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildMarketAccountSchema();
        $this->createOrdersOfTheMarkets();
        $this->runMarketAccountMigration();
        $this->withMarketAccountsOn();
        $this->seedCustomer(self::CUSTOMER, loyaltyPoints: self::IN_THE_USERS_ROW);
        DB::table('business_settings')->insert([
            ['type' => 'loyalty_point_status', 'value' => '1'],
            ['type' => 'loyalty_point_item_purchase_point', 'value' => '10'],
            ['type' => 'loyalty_point_exchange_rate', 'value' => '100'],
        ]);
        LoyaltyTables::adoptTheProgrammeIn(country: 'KW', currency: 'KWD');
        LoyaltyTables::adoptTheProgrammeIn(country: 'AE', currency: 'AED');
        clearWebConfigCacheKeys();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    // ---- an empty list is the platform of today -------------------------------------------------------------------------------

    public function test_with_no_market_listed_the_points_go_to_the_one_column_as_before(): void
    {
        $this->theAccountOf('KW', points: self::IN_THE_KUWAITI_ACCOUNT);

        $this->earnOn($this->anOrderSoldIn(1, 'KW', self::CUSTOMER));

        $this->assertSame(self::IN_THE_USERS_ROW + self::POINTS_EARNED, $this->theOneColumn());
        $this->assertSame(self::IN_THE_USERS_ROW + self::POINTS_EARNED, $this->theRowsBalance(), 'and the row carries that same figure');
        $this->assertSame(self::IN_THE_KUWAITI_ACCOUNT, $this->marketLoyaltyPoints(self::CUSTOMER, 'KW'), 'the account is not written to without the mirror');
    }

    // ---- a switched-over market earns in its own account ----------------------------------------------------------------------

    public function test_points_earned_on_a_kuwaiti_order_leave_the_saudi_points_balance_unchanged(): void
    {
        $this->theAccountOf('KW', points: self::IN_THE_KUWAITI_ACCOUNT);
        $this->theAccountOf('SA', points: 120.0);
        $this->marketsWritingToTheirAccount('KW', 'SA');

        $this->earnOn($this->anOrderSoldIn(1, 'KW', self::CUSTOMER));

        $this->assertSame(self::IN_THE_KUWAITI_ACCOUNT + self::POINTS_EARNED, $this->marketLoyaltyPoints(self::CUSTOMER, 'KW'));
        $this->assertSame(120.0, $this->marketLoyaltyPoints(self::CUSTOMER, 'SA'), 'E-46: the Saudi points did not move');
    }

    public function test_the_ledger_row_carries_the_points_the_markets_own_account_ends_with(): void
    {
        $this->theAccountOf('KW', points: self::IN_THE_KUWAITI_ACCOUNT);
        $this->marketsWritingToTheirAccount('KW');

        $this->earnOn($this->anOrderSoldIn(1, 'KW', self::CUSTOMER));

        $row = DB::table(MarketBalanceKind::Loyalty->ledgerTable())->latest('id')->first();
        $this->assertSame('KW', $row->storefront_country);
        $this->assertSame(self::IN_THE_KUWAITI_ACCOUNT + self::POINTS_EARNED, (float) $row->balance);
        $this->assertSame(self::IN_THE_USERS_ROW + self::POINTS_EARNED, $this->theOneColumn(), 'and the column goes on being kept');
    }

    // ---- what a conversion is judged against ---------------------------------------------------------------------------------

    public function test_a_conversion_is_refused_when_the_markets_own_points_cannot_pay_it_though_the_column_could(): void
    {
        $this->theAccountOf('KW', points: 5.0);
        $this->marketsWritingToTheirAccount('KW');
        $order = $this->anOrderSoldIn(1, 'KW', self::CUSTOMER);

        $refused = $this->convert(points: 100.0, origin: LedgerOrigin::order(id: $order));

        $this->assertFalse($refused, 'points in Riyadh are not points in Kuwait City');
        $this->assertSame(5.0, $this->marketLoyaltyPoints(self::CUSTOMER, 'KW'));
        $this->assertSame(self::IN_THE_USERS_ROW, $this->theOneColumn());
        $this->assertSame(0, DB::table(MarketBalanceKind::Loyalty->ledgerTable())->count());
    }

    public function test_a_conversion_is_taken_from_the_markets_own_points(): void
    {
        $this->theAccountOf('KW', points: 150.0);
        $this->marketsWritingToTheirAccount('KW');
        $order = $this->anOrderSoldIn(1, 'KW', self::CUSTOMER);

        $this->assertTrue($this->convert(points: 100.0, origin: LedgerOrigin::order(id: $order)));
        $this->assertSame(50.0, $this->marketLoyaltyPoints(self::CUSTOMER, 'KW'));
        $this->assertSame(self::IN_THE_USERS_ROW - 100.0, $this->theOneColumn(), 'the column records it, as it does today');
    }

    /**
     * And the way round that shows WHICH balance the conversion guard asked: the market holds enough and the one column does not.
     *
     * The two figures disagreeing is a state the backfill rules out -- it refuses to run until `wallet:reconcile` reports zero
     * unexplained -- so it is not a state a listed market is in. It is built here because it is the only way to tell the two readings
     * apart: a guard reading the column would refuse a conversion this market can well afford. What the column then does is recorded and
     * not hidden: it moves by the movement, as it does for every other write, which in this made-up state takes it below nothing.
     */
    public function test_a_conversion_is_taken_when_the_market_holds_the_points_though_the_one_column_does_not(): void
    {
        DB::table('users')->where('id', self::CUSTOMER)->update(['loyalty_point' => 5.0]);
        $this->theAccountOf('KW', points: 150.0);
        $this->marketsWritingToTheirAccount('KW');
        $order = $this->anOrderSoldIn(1, 'KW', self::CUSTOMER);

        $this->assertTrue($this->convert(points: 100.0, origin: LedgerOrigin::order(id: $order)));
        $this->assertSame(50.0, $this->marketLoyaltyPoints(self::CUSTOMER, 'KW'));
        $this->assertSame(-95.0, $this->theOneColumn(), 'the column records the movement, whichever balance it was judged against');
    }

    // ---- what a refund is judged against -------------------------------------------------------------------------------------

    /**
     * A refund of more points than that market holds, and the ONE answer a switched-over market gives that the column path does not.
     *
     * `App\Services\Loyalty\WhenARefundWouldTakePointsBelowZero` is the one rule the one writer asks, and as it ships it ALLOWS the debit
     * and reports it -- the column goes negative, which is pinned as today's behaviour elsewhere and is open owner decision E-326
     * (refuse, clamp, or allow and report). A market account cannot go negative: `CustomerMarketBalances` refuses a debit of what is not
     * there (`MarketBalanceRefusal::Overdraft`), which is a protection that was there before this slice.
     *
     * So for a market the owner has listed, such a refund is REFUSED and nothing at all is written -- not the account, not the column,
     * not the ledger row -- instead of taking the points below zero. That is the safe half of E-326's question and it is recorded here
     * rather than hidden, because it is a difference a listed market has and the unlisted platform does not. It is noted in
     * `docs/gcc/tracker/owner-decisions.md` as a consequence to settle before a market is listed.
     */
    public function test_a_refund_below_zero_is_refused_in_a_market_that_keeps_its_own_points(): void
    {
        $this->theAccountOf('KW', points: 4.0);
        $this->marketsWritingToTheirAccount('KW');
        $order = $this->anOrderSoldIn(1, 'KW', self::CUSTOMER);

        $refused = CustomerManager::create_loyalty_point_transaction(
            self::CUSTOMER,
            (string) $order,
            9.0,
            'refund_order',
            origin: LedgerOrigin::order(id: $order),
        );

        $this->assertFalse($refused);
        $this->assertSame(4.0, $this->marketLoyaltyPoints(self::CUSTOMER, 'KW'), 'the account is not taken below nothing');
        $this->assertSame(self::IN_THE_USERS_ROW, $this->theOneColumn(), 'and the column was not written to instead');
        $this->assertSame(0, DB::table(MarketBalanceKind::Loyalty->ledgerTable())->count());
    }

    /** The same refund inside what the market holds goes through, so what is refused above is the overdraft and not the refund. */
    public function test_a_refund_within_the_markets_own_points_is_taken_from_them(): void
    {
        $this->theAccountOf('KW', points: 40.0);
        $this->marketsWritingToTheirAccount('KW');
        $order = $this->anOrderSoldIn(1, 'KW', self::CUSTOMER);

        $this->assertTrue(CustomerManager::create_loyalty_point_transaction(
            self::CUSTOMER,
            (string) $order,
            9.0,
            'refund_order',
            origin: LedgerOrigin::order(id: $order),
        ));

        $this->assertSame(31.0, $this->marketLoyaltyPoints(self::CUSTOMER, 'KW'));
        $this->assertSame(self::IN_THE_USERS_ROW - 9.0, $this->theOneColumn());
    }

    // ---- the rules that keep a market off the write path --------------------------------------------------------------------

    public function test_the_first_points_of_a_market_open_its_account(): void
    {
        $this->marketsWritingToTheirAccount('KW');

        $this->earnOn($this->anOrderSoldIn(1, 'KW', self::CUSTOMER));

        $this->assertSame([self::POINTS_EARNED, self::POINTS_EARNED], [$this->marketLoyaltyPoints(self::CUSTOMER, 'KW'), $this->theRowsBalance()]);
        $this->assertSame(self::IN_THE_USERS_ROW + self::POINTS_EARNED, $this->theOneColumn());
    }

    /** Points earned and taken in Riyadh after that never count Kuwait's. */
    public function test_an_unlisted_market_holds_the_column_less_the_listed_markets_points(): void
    {
        $this->marketsWritingToTheirAccount('KW');
        $this->earnOn($this->anOrderSoldIn(1, 'KW', self::CUSTOMER));

        $this->earnOn($this->anOrderSoldIn(2, 'SA', self::CUSTOMER));
        $this->assertSame(self::IN_THE_USERS_ROW + self::POINTS_EARNED, $this->theRowsBalance(), "the Saudi points, without Kuwait's");

        $saudi = LedgerOrigin::order(id: 2);
        $this->assertFalse($this->convert(points: self::IN_THE_USERS_ROW + self::POINTS_EARNED + 1.0, origin: $saudi), 'the column could pay it with Kuwaiti points');
        $this->assertTrue($this->convert(points: self::IN_THE_USERS_ROW + self::POINTS_EARNED, origin: $saudi));
        $this->assertSame([self::POINTS_EARNED, self::POINTS_EARNED], [$this->theOneColumn(), $this->marketLoyaltyPoints(self::CUSTOMER, 'KW')]);
    }

    public function test_what_the_markets_account_refuses_is_written_nowhere(): void
    {
        $this->anAccountThatRefusesEveryMovement(MarketBalanceKind::Loyalty, self::CUSTOMER, 'KW');
        $this->marketsWritingToTheirAccount('KW');

        $this->assertTrue($this->earnOn($this->anOrderSoldIn(1, 'KW', self::CUSTOMER)) !== null);

        $this->assertSame(0.0, $this->marketLoyaltyPoints(self::CUSTOMER, 'KW'));
        $this->assertSame(self::IN_THE_USERS_ROW, $this->theOneColumn(), 'and the column was not written to instead');
        $this->assertSame(0, DB::table(MarketBalanceKind::Loyalty->ledgerTable())->count());
    }

    public function test_a_market_that_does_not_read_its_own_points_does_not_write_them_either(): void
    {
        $this->theAccountOf('KW', points: self::IN_THE_KUWAITI_ACCOUNT);
        config(['gcc.storefronts.market_accounts.writes_for' => ['KW'], 'gcc.storefronts.market_accounts.answers_for' => []]);
        $this->theAccountsAreProvenFor('KW');

        $this->earnOn($this->anOrderSoldIn(1, 'KW', self::CUSTOMER));

        $this->assertSame(self::IN_THE_KUWAITI_ACCOUNT, $this->marketLoyaltyPoints(self::CUSTOMER, 'KW'), 'the account was left alone');
        $this->assertSame(self::IN_THE_USERS_ROW + self::POINTS_EARNED, $this->theOneColumn());
    }

    // ---- the older of the two entry points, which the admin and vendor pages use -------------------------------------------------

    public function test_the_admin_and_vendor_writer_also_earns_in_the_markets_own_account(): void
    {
        $this->theAccountOf('KW', points: self::IN_THE_KUWAITI_ACCOUNT);
        $this->marketsWritingToTheirAccount('KW');
        $order = $this->anOrderSoldIn(1, 'KW', self::CUSTOMER);

        $this->assertTrue(app(LoyaltyPointTransactionRepositoryInterface::class)->addLoyaltyPointTransaction(
            userId: self::CUSTOMER,
            reference: (string) $order,
            amount: self::ORDER_AMOUNT,
            transactionType: 'order_place',
            origin: LedgerOrigin::order(id: $order),
        ));

        $this->assertSame(self::IN_THE_KUWAITI_ACCOUNT + self::POINTS_EARNED, $this->marketLoyaltyPoints(self::CUSTOMER, 'KW'));
        $this->assertSame(self::IN_THE_USERS_ROW + self::POINTS_EARNED, $this->theOneColumn());
        $this->assertSame(self::IN_THE_KUWAITI_ACCOUNT + self::POINTS_EARNED, $this->theRowsBalance());
    }

    public function test_the_admin_and_vendor_writer_writes_nowhere_what_the_account_refuses(): void
    {
        $this->anAccountThatRefusesEveryMovement(MarketBalanceKind::Loyalty, self::CUSTOMER, 'KW');
        $this->marketsWritingToTheirAccount('KW');
        $order = $this->anOrderSoldIn(1, 'KW', self::CUSTOMER);

        $this->assertFalse(app(LoyaltyPointTransactionRepositoryInterface::class)->addLoyaltyPointTransaction(
            userId: self::CUSTOMER,
            reference: (string) $order,
            amount: self::ORDER_AMOUNT,
            transactionType: 'order_place',
            origin: LedgerOrigin::order(id: $order),
        ));

        $this->assertSame(self::IN_THE_USERS_ROW, $this->theOneColumn());
        $this->assertSame(0, DB::table(MarketBalanceKind::Loyalty->ledgerTable())->count());
    }

    /** The same reading in the admin and vendor writer: its conversion guard asks the market's points too. */
    public function test_the_admin_and_vendor_writers_conversion_guard_reads_the_markets_points(): void
    {
        DB::table('users')->where('id', self::CUSTOMER)->update(['loyalty_point' => 5.0]);
        $this->theAccountOf('KW', points: 150.0);
        $this->marketsWritingToTheirAccount('KW');
        $order = $this->anOrderSoldIn(1, 'KW', self::CUSTOMER);

        $this->assertTrue(app(LoyaltyPointTransactionRepositoryInterface::class)->addLoyaltyPointTransaction(
            userId: self::CUSTOMER,
            reference: 'conversion',
            amount: 100.0,
            transactionType: 'point_to_wallet',
            origin: LedgerOrigin::order(id: $order),
        ));

        $this->assertSame(50.0, $this->marketLoyaltyPoints(self::CUSTOMER, 'KW'));
        $this->assertSame(50.0, $this->theRowsBalance(), "the row carries the market's points");
    }

    // ---- the invariant that makes the switch reversible --------------------------------------------------------------------

    public function test_the_one_column_stays_the_total_of_the_points_the_markets_hold(): void
    {
        DB::table('users')->where('id', self::CUSTOMER)->update(['loyalty_point' => 100.0]);
        $this->theAccountOf('KW', points: 60.0);
        $this->theAccountOf('AE', points: 40.0);
        $this->marketsWritingToTheirAccount('KW', 'AE');
        $this->assertSame(100.0, $this->marketsTotal(), 'the state the backfill leaves: the column IS the sum');

        $this->earnOn($this->anOrderSoldIn(1, 'KW', self::CUSTOMER));
        $this->earnOn($this->anOrderSoldIn(2, 'AE', self::CUSTOMER));

        $this->assertSame(70.0, $this->marketLoyaltyPoints(self::CUSTOMER, 'KW'));
        $this->assertSame(50.0, $this->marketLoyaltyPoints(self::CUSTOMER, 'AE'));
        $this->assertSame(120.0, $this->theOneColumn());
        $this->assertSame($this->theOneColumn(), $this->marketsTotal(), 'and it still is');
    }

    /**
     * The mirror of E-07 follows the points ledger exactly as it follows the wallet one, through
     * `MarketShadowWriteObserver::created()`, and for a market that writes to its own account the writer has already applied the
     * movement. Mirroring it would take the points twice -- on a conversion, a double DEBIT. Both writers of these points are driven
     * here with the mirror on, because the early return is one line and the writers are two.
     */
    public function test_neither_points_writer_moves_the_account_twice_while_the_mirror_is_on(): void
    {
        config(['gcc.storefronts.market_accounts.shadow_writes' => true]);
        $this->theAccountOf('KW', points: 200.0);
        $this->marketsWritingToTheirAccount('KW');

        $this->earnOn($this->anOrderSoldIn(1, 'KW', self::CUSTOMER));
        $afterTheManagersWriter = $this->marketLoyaltyPoints(self::CUSTOMER, 'KW');

        $this->assertSame(200.0 + self::POINTS_EARNED, $afterTheManagersWriter, 'earned once, not twice');

        app(LoyaltyPointTransactionRepositoryInterface::class)->addLoyaltyPointTransaction(
            userId: self::CUSTOMER,
            reference: (string) $this->anOrderSoldIn(2, 'KW', self::CUSTOMER),
            amount: self::ORDER_AMOUNT,
            transactionType: 'order_place',
            origin: LedgerOrigin::order(id: 2),
        );

        $this->assertSame(
            $afterTheManagersWriter + self::POINTS_EARNED,
            $this->marketLoyaltyPoints(self::CUSTOMER, 'KW'),
            'and the repository writer earned once too',
        );
    }

    // ---- helpers ---------------------------------------------------------------------------------------------------------

    private function earnOn(int $orderId): mixed
    {
        return CustomerManager::create_loyalty_point_transaction(
            self::CUSTOMER,
            (string) $orderId,
            self::ORDER_AMOUNT,
            'order_place',
            origin: LedgerOrigin::order(id: $orderId),
        );
    }

    private function convert(float $points, LedgerOrigin $origin): bool
    {
        return CustomerManager::create_loyalty_point_transaction(self::CUSTOMER, 'conversion', $points, 'point_to_wallet', origin: $origin);
    }

    private function theOneColumn(): float
    {
        return (float) User::query()->findOrFail(self::CUSTOMER)->loyalty_point;
    }

    private function theRowsBalance(): float
    {
        return (float) DB::table(MarketBalanceKind::Loyalty->ledgerTable())->latest('id')->value('balance');
    }

    private function marketsTotal(): float
    {
        return (float) DB::table('customer_market_loyalty_accounts')->where('customer_id', self::CUSTOMER)->sum('points');
    }

    /** Gives the market its own points, as the backfill does. */
    private function theAccountOf(string $market, float $points): void
    {
        app(CustomerMarketBalances::class)->credit(kind: MarketBalanceKind::Loyalty, customerId: self::CUSTOMER, market: $market, amount: $points);
    }

    private function marketsWritingToTheirAccount(string ...$markets): void
    {
        // Rule 1: a market reads its own account before it writes to it, so the two lists are set together.
        config(['gcc.storefronts.market_accounts.writes_for' => $markets, 'gcc.storefronts.market_accounts.answers_for' => $markets]);
        $this->theAccountsAreProvenFor(...$markets);
    }

    /**
     * The one writer of a customer's points, and nothing else writes them.
     *
     * ONE, where there were two: `App\Repositories\LoyaltyPointTransactionRepository::addLoyaltyPointTransaction()` and
     * `App\Utils\CustomerManager::create_loyalty_point_transaction()` each held a copy of this write and both now hand it to
     * `App\Services\Customer\CustomerPointsWriter`, which `Tests\Unit\Loyalty\OnePointsWriterTest` asks to be the only one. The
     * wallet's four copies went the same way, into `CustomerWalletWriter`, and for the same reason: a listed market's points landing in
     * its account through one writer and only in the one column through the other would put the two figures permanently out of step,
     * and the backfill's reconciliation is what would then be wrong. The guard stays: a second writer of these points has to answer it.
     *
     * @var list<string>
     */
    private const WRITERS = [
        'app/Services/Customer/CustomerPointsWriter.php',
    ];

    /**
     * The generic `add()` the repository's interface requires: it creates a row its caller has already built, reads and writes no
     * balance, and nothing in the application calls it for a movement. The scan below reports the file because of it, so it is named
     * here rather than left to look like a second writer -- `Tests\Unit\Loyalty\OnePointsWriterTest` names it the same way.
     */
    private const THE_GENERIC_CREATE = 'app/Repositories/LoyaltyPointTransactionRepository.php';

    public function test_the_inventory_names_every_file_that_writes_a_points_row(): void
    {
        $found = [];

        foreach (['app', 'Modules'] as $tree) {
            $directory = new \RecursiveDirectoryIterator(base_path($tree), \FilesystemIterator::SKIP_DOTS);

            foreach (new \RecursiveIteratorIterator($directory) as $file) {
                if (!$file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }

                $source = (string) file_get_contents($file->getPathname());

                if (str_contains($source, 'LoyaltyPointTransaction::query()->create(') || str_contains($source, 'loyaltyPointTransaction->create(')) {
                    $found[] = str_replace(base_path() . '/', '', $file->getPathname());
                }
            }
        }

        sort($found);
        $named = [...self::WRITERS, self::THE_GENERIC_CREATE];
        sort($named);

        $this->assertSame(
            $named,
            $found,
            'a writer of these points is missing from the inventory, or one in it no longer writes: both need reading, because every one '
            . 'of them has to obey the market switch',
        );
    }

    public function test_every_writer_asks_which_balance_to_write_to(): void
    {
        foreach (self::WRITERS as $writer) {
            $source = (string) file_get_contents(base_path($writer));

            $this->assertStringContainsString('MarketBalanceAuthority', $source, "{$writer} does not ask which balance a movement belongs to");
            $this->assertStringContainsString('balanceToJudge', $source, "{$writer} does not judge a debit against the balance it takes it from");
        }
    }
}
