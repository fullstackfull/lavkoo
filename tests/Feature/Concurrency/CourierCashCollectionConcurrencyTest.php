<?php

namespace Tests\Feature\Concurrency;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\BuildsDeliveryManWithdrawSchema;
use Tests\Support\Concurrency\ConcurrentRunner;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * Two collections of the cash one delivery man is holding, sent at the same instant, against a real engine.
 *
 * Collecting cash is two writes that only mean anything together: a `delivery_man_transactions` row saying the shop took the money, and
 * the same amount off `cash_in_hand`. All three screens that collect read the wallet with nothing holding it, compared, wrote the ROW and
 * only then wrote the balance -- so two collections sent together both passed the guard and both wrote a row, while the balance fell once,
 * because the second write was worked out from the same stale read. The shop's books then said twice as much cash had been handed over as
 * the courier was holding.
 *
 * The wallet's row is the gate now: it is read under its own lock inside the transaction that writes both. One worker holds that lock for
 * a moment on purpose, so the other is certainly waiting on the row rather than merely running behind it.
 *
 * Needs a real MySQL or MariaDB — SQLite in memory is private to one process, so there is nothing to race.
 */
class CourierCashCollectionConcurrencyTest extends TestCase
{
    use BuildsDeliveryManWithdrawSchema;
    use RestoresLanguageFiles;

    private const COURIER = 7;

    private const SELLER = 3;

    private const HELD = 500.0;

    private const HOLD_MICROSECONDS = 300000;

    protected function setUp(): void
    {
        parent::setUp();
        if (!ConcurrentRunner::available()) {
            $this->markTestSkipped('Needs a real MySQL or MariaDB: SQLite in memory is private to one process, so two collections cannot race.');
        }

        $this->rememberLanguageFiles();
        Http::preventStrayRequests();
        Cache::flush();
        $this->buildDeliveryManWithdrawSchema();
        $this->useSingleCurrency();
        DB::table('sellers')->insert([
            'id' => self::SELLER, 'f_name' => 'Shop', 'email' => 'shop@example.test', 'password' => 'unused', 'status' => 'approved',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('delivery_men')->insert([
            'id' => self::COURIER, 'seller_id' => self::SELLER, 'f_name' => 'Rider', 'email' => 'rider@example.test',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('deliveryman_wallets')->insert([
            'delivery_man_id' => self::COURIER, 'current_balance' => 0, 'cash_in_hand' => self::HELD,
            'pending_withdraw' => 0, 'total_withdraw' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    protected function tearDown(): void
    {
        if (ConcurrentRunner::available()) {
            $this->dropDeliveryManWithdrawTables();
            $this->restoreLanguageFiles();
        }

        parent::tearDown();
    }

    /**
     * @param list<array<string, mixed>> $reports
     * @return list<string> what went wrong in each worker that did not finish, or nothing
     */
    private function problemsOf(array $reports): array
    {
        $problems = [];
        foreach ($reports as $index => $report) {
            if (!($report['ok'] ?? false)) {
                $problems[] = "worker {$index}: " . (string) ($report['error'] ?? '?') . ' ' . (string) ($report['message'] ?? '');
            }
        }

        return $problems;
    }

    /** @param list<array<string, mixed>> $reports @return list<string> */
    private function outcomesOf(array $reports): array
    {
        $outcomes = array_map(static fn (array $report): string => (string) ($report['result']['collection'] ?? '?'), $reports);
        sort($outcomes);

        return $outcomes;
    }

    /** @return array{rows: int, collected: float, held: float} */
    private function whatWasWritten(): array
    {
        $rows = DB::table('delivery_man_transactions')->where('delivery_man_id', self::COURIER);

        return [
            'rows' => $rows->count(),
            'collected' => (float) $rows->sum('credit'),
            'held' => (float) DB::table('deliveryman_wallets')->where('delivery_man_id', self::COURIER)->value('cash_in_hand'),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function twoCollectionsOf(float $first, float $second): array
    {
        return ConcurrentRunner::run('deliveryman_withdraw.collect_cash', [
            ['delivery_man_id' => self::COURIER, 'seller_id' => self::SELLER, 'amount' => $first, 'hold_microseconds' => self::HOLD_MICROSECONDS],
            ['delivery_man_id' => self::COURIER, 'seller_id' => self::SELLER, 'amount' => $second, 'hold_microseconds' => self::HOLD_MICROSECONDS],
        ]);
    }

    public function test_two_collections_of_the_whole_cash_at_once_take_it_once(): void
    {
        $reports = $this->twoCollectionsOf(self::HELD, self::HELD);

        $this->assertSame([], $this->problemsOf($reports));
        $this->assertSame(['collected', 'more_than_cash_in_hand'], $this->outcomesOf($reports), 'one collected and the other was refused');
        $this->assertSame(
            ['rows' => 1, 'collected' => self::HELD, 'held' => 0.0],
            $this->whatWasWritten(),
            'one hand-over recorded, and the courier holds nothing',
        );
        $this->assertTrue(ConcurrentRunner::ranAtTheSameTime($reports), 'the processes really ran at the same time');
    }

    /** The lock serialises; it does not refuse. Two amounts the cash covers together are both taken and both recorded. */
    public function test_two_collections_the_cash_covers_together_are_both_recorded(): void
    {
        $reports = $this->twoCollectionsOf(200.0, 200.0);

        $this->assertSame([], $this->problemsOf($reports));
        $this->assertSame(['collected', 'collected'], $this->outcomesOf($reports), 'both collected');
        $this->assertSame(
            ['rows' => 2, 'collected' => 400.0, 'held' => 100.0],
            $this->whatWasWritten(),
            'both hand-overs are recorded and neither debit overwrote the other',
        );
        $this->assertTrue(ConcurrentRunner::ranAtTheSameTime($reports), 'the processes really ran at the same time');
    }

    /** The second of two collections that only just fit sees the cash the first took, not the balance as it was. */
    public function test_the_second_collection_sees_what_the_first_took(): void
    {
        $reports = $this->twoCollectionsOf(300.0, 300.0);

        $this->assertSame([], $this->problemsOf($reports));
        $this->assertSame(['collected', 'more_than_cash_in_hand'], $this->outcomesOf($reports), '300 twice is more than the courier holds');
        $this->assertSame(
            ['rows' => 1, 'collected' => 300.0, 'held' => 200.0],
            $this->whatWasWritten(),
            'and what was recorded is what left the courier',
        );
        $this->assertTrue(ConcurrentRunner::ranAtTheSameTime($reports), 'the processes really ran at the same time');
    }
}
