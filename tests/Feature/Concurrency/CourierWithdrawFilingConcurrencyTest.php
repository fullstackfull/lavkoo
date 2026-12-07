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
 * Two withdrawals filed by one delivery man at the same instant, against a real engine.
 *
 * Filing reserves: the amount goes onto `pending_withdraw`, and that reservation is the only thing standing between one balance and two
 * requests for it. The courier app used to read the wallet, check the balance, insert the request and only then add the reservation,
 * outside any transaction -- so two filings sent together each passed on the same unreserved balance and both landed, and an admin was
 * left with two requests to pay out of money that covers one.
 *
 * The wallet's row is the gate now: it is read under its own lock inside the transaction that writes it. One worker holds that lock for
 * a moment on purpose, so the other is certainly waiting on the row rather than merely running behind it.
 *
 * Needs a real MySQL or MariaDB — SQLite in memory is private to one process, so there is nothing to race.
 */
class CourierWithdrawFilingConcurrencyTest extends TestCase
{
    use BuildsDeliveryManWithdrawSchema;
    use RestoresLanguageFiles;

    private const COURIER = 7;

    private const SELLER = 3;

    private const BALANCE = 1000.0;

    private const HOLD_MICROSECONDS = 300000;

    protected function setUp(): void
    {
        parent::setUp();
        if (!ConcurrentRunner::available()) {
            $this->markTestSkipped('Needs a real MySQL or MariaDB: SQLite in memory is private to one process, so two filings cannot race.');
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
            'delivery_man_id' => self::COURIER, 'current_balance' => self::BALANCE, 'cash_in_hand' => 0,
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

    /** @param list<array<string, mixed>> $reports @return list<int> */
    private function statusesOf(array $reports): array
    {
        $statuses = array_map(static fn (array $report): int => (int) ($report['result']['status'] ?? 0), $reports);
        sort($statuses);

        return $statuses;
    }

    /** @return array{requests: int, reserved: float, filed: float} */
    private function whatWasWritten(): array
    {
        return [
            'requests' => DB::table('withdraw_requests')->where('delivery_man_id', self::COURIER)->count(),
            'reserved' => (float) DB::table('deliveryman_wallets')->where('delivery_man_id', self::COURIER)->value('pending_withdraw'),
            'filed' => (float) DB::table('withdraw_requests')->where('delivery_man_id', self::COURIER)->sum('amount'),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function twoFilingsOf(float $first, float $second): array
    {
        return ConcurrentRunner::run('deliveryman_withdraw.file', [
            ['delivery_man_id' => self::COURIER, 'amount' => $first, 'hold_microseconds' => self::HOLD_MICROSECONDS],
            ['delivery_man_id' => self::COURIER, 'amount' => $second, 'hold_microseconds' => self::HOLD_MICROSECONDS],
        ]);
    }

    public function test_two_filings_of_the_whole_balance_at_once_reserve_it_once(): void
    {
        $reports = $this->twoFilingsOf(self::BALANCE, self::BALANCE);

        $this->assertSame([], $this->problemsOf($reports));
        $this->assertSame([200, 403], $this->statusesOf($reports), 'one was filed and the other refused');
        $this->assertSame(
            ['requests' => 1, 'reserved' => self::BALANCE, 'filed' => self::BALANCE],
            $this->whatWasWritten(),
            'one request for the balance, reserved once',
        );
        $this->assertTrue(ConcurrentRunner::ranAtTheSameTime($reports), 'the processes really ran at the same time');
    }

    /** The lock serialises; it does not refuse. Two amounts the balance covers together are both filed and both reserved. */
    public function test_two_filings_the_balance_covers_together_are_both_reserved(): void
    {
        $reports = $this->twoFilingsOf(400.0, 400.0);

        $this->assertSame([], $this->problemsOf($reports));
        $this->assertSame([200, 200], $this->statusesOf($reports), 'both were filed');
        $this->assertSame(
            ['requests' => 2, 'reserved' => 800.0, 'filed' => 800.0],
            $this->whatWasWritten(),
            'both reservations are on the wallet, and neither overwrote the other',
        );
        $this->assertTrue(ConcurrentRunner::ranAtTheSameTime($reports), 'the processes really ran at the same time');
    }

    /** The second of two filings that only just fit sees what the first reserved, not the balance as it was. */
    public function test_the_second_filing_sees_the_reservation_the_first_made(): void
    {
        $reports = $this->twoFilingsOf(600.0, 600.0);

        $this->assertSame([], $this->problemsOf($reports));
        $this->assertSame([200, 403], $this->statusesOf($reports), '600 twice is more than the balance, so one is refused');
        $this->assertSame(
            ['requests' => 1, 'reserved' => 600.0, 'filed' => 600.0],
            $this->whatWasWritten(),
            'and what is reserved is what was filed',
        );
        $this->assertTrue(ConcurrentRunner::ranAtTheSameTime($reports), 'the processes really ran at the same time');
    }
}
