<?php

namespace Tests\Feature\Concurrency;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsDeliveryManWithdrawSchema;
use Tests\Support\Concurrency\ConcurrentRunner;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * Two hand-overs, or two withdrawals, of ONE rider's dinars at the same instant, against a real engine (i:140).
 *
 * The balance of a currency is a row of its own, so it is that row's lock that makes two movements of it wait for each other: the wallet of the platform's own
 * money is another row and guards nothing here. One worker holds the lock for a moment on purpose, so the other is certainly waiting on it.
 *
 * Needs a real MySQL or MariaDB: SQLite in memory is private to one process, so there is nothing to race.
 */
class ARidersDinarsConcurrencyTest extends TestCase
{
    use BuildsDeliveryManWithdrawSchema;
    use RestoresLanguageFiles;

    private const RIDER = 7;

    private const SELLER = 3;

    private const HOLD_MICROSECONDS = 300000;

    protected function setUp(): void
    {
        parent::setUp();
        if (!ConcurrentRunner::available()) {
            $this->markTestSkipped('Needs a real MySQL or MariaDB: SQLite in memory is private to one process, so two hand-overs cannot race.');
        }

        $this->rememberLanguageFiles();
        Http::preventStrayRequests();
        Cache::flush();
        $this->buildDeliveryManWithdrawSchema();
        $this->useSingleCurrency();
        Schema::dropIfExists('deliveryman_balances');
        (require database_path('migrations/2027_03_08_100200_add_currency_code_to_withdraw_requests_table.php'))->up();
        (require database_path('migrations/2027_03_11_100000_keep_a_riders_money_in_each_currency.php'))->up();

        DB::table('sellers')->insert([
            'id' => self::SELLER, 'f_name' => 'Shop', 'email' => 'shop@example.test', 'password' => 'unused', 'status' => 'approved',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('delivery_men')->insert([
            'id' => self::RIDER, 'seller_id' => self::SELLER, 'f_name' => 'Rider', 'email' => 'rider@example.test',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('deliveryman_wallets')->insert(['delivery_man_id' => self::RIDER, 'cash_in_hand' => 500, 'current_balance' => 900, 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function tearDown(): void
    {
        if (ConcurrentRunner::available()) {
            Schema::dropIfExists('deliveryman_balances');
            $this->dropDeliveryManWithdrawTables();
            $this->restoreLanguageFiles();
        }

        parent::tearDown();
    }

    public function test_two_hand_overs_of_all_the_dinars_at_once_collect_them_once(): void
    {
        $this->theRiderHolds(cash: 10.5, earned: 0);

        $reports = $this->both('deliveryman_withdraw.collect_cash', ['seller_id' => self::SELLER, 'amount' => '10.500']);

        $this->assertSame(['collected', 'more_than_cash_in_hand'], $this->outcomes($reports, 'collection'), 'one collected and the other was refused');
        $this->assertSame(0.0, $this->dinars('cash_in_hand'));
        $this->assertSame([['KWD', 10.5]], DB::table('delivery_man_transactions')->get()->map(static fn ($row): array => [$row->currency_code, (float) $row->credit])->all());
        $this->assertSame(500.0, (float) DB::table('deliveryman_wallets')->value('cash_in_hand'), 'and no riyal moved');
    }

    /** The lock serialises; it does not refuse. */
    public function test_two_hand_overs_the_dinars_cover_together_are_both_collected(): void
    {
        $this->theRiderHolds(cash: 10.5, earned: 0);

        $reports = $this->both('deliveryman_withdraw.collect_cash', ['seller_id' => self::SELLER, 'amount' => '5.250']);

        $this->assertSame(['collected', 'collected'], $this->outcomes($reports, 'collection'));
        $this->assertSame(0.0, $this->dinars('cash_in_hand'), 'neither debit overwrote the other');
        $this->assertSame(2, DB::table('delivery_man_transactions')->count());
    }

    public function test_two_withdrawals_of_all_the_dinars_at_once_reserve_them_once(): void
    {
        $this->theRiderHolds(cash: 0, earned: 1.25);

        $reports = $this->both('deliveryman_withdraw.file', ['amount' => '1.250']);

        $this->assertSame([200, 403], $this->outcomes($reports, 'status'), 'one was filed and the other was refused');
        $this->assertSame(1.25, $this->dinars('pending_withdraw'));
        $this->assertSame(['KWD'], DB::table('withdraw_requests')->pluck('currency_code')->all());
        $this->assertSame(0.0, (float) DB::table('deliveryman_wallets')->value('pending_withdraw'), 'and no riyal is reserved');
    }

    private function theRiderHolds(float $cash, float $earned): void
    {
        DB::table('deliveryman_balances')->insert([
            'delivery_man_id' => self::RIDER, 'currency_code' => 'KWD', 'cash_in_hand' => $cash, 'current_balance' => $earned,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function dinars(string $figure): float
    {
        return (float) DB::table('deliveryman_balances')->where(['delivery_man_id' => self::RIDER, 'currency_code' => 'KWD'])->value($figure);
    }

    /**
     * @param array<string, mixed> $args
     * @return list<array<string, mixed>> the reports of two workers that did the same thing at the same time
     */
    private function both(string $operation, array $args): array
    {
        $args += ['delivery_man_id' => self::RIDER, 'currency_code' => 'KWD', 'hold_microseconds' => self::HOLD_MICROSECONDS];
        $reports = ConcurrentRunner::run($operation, [$args, $args]);

        foreach ($reports as $report) {
            $this->assertTrue($report['ok'] ?? false, (string) ($report['error'] ?? '?') . ' ' . (string) ($report['message'] ?? ''));
        }
        $this->assertTrue(ConcurrentRunner::ranAtTheSameTime($reports), 'the processes really ran at the same time');

        return $reports;
    }

    /**
     * @param list<array<string, mixed>> $reports
     * @return list<mixed>
     */
    private function outcomes(array $reports, string $of): array
    {
        $outcomes = array_map(static fn (array $report): mixed => $report['result'][$of] ?? null, $reports);
        sort($outcomes);

        return $outcomes;
    }
}
