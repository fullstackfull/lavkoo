<?php

namespace Tests\Feature\Concurrency;

use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsFulfillmentSchema;
use Tests\Support\BuildsReferralRewardWorld;
use Tests\Support\Concurrency\ConcurrentRunner;
use Tests\TestCase;

/**
 * Several processes granting one referee's first-order referral reward at the same instant, against a real engine.
 *
 * Two delivery requests for one order, or the delivery-man app and the seller API delivering it together, each reach a
 * referral writer. Only the unique key on referral_reward_grants stands between them and a second credit.
 *
 * Needs a real MySQL or MariaDB: SQLite in memory is private to one process, so there is nothing to race.
 */
class ReferralRewardConcurrencyTest extends TestCase
{
    use BuildsFulfillmentSchema;
    use BuildsReferralRewardWorld;

    protected function setUp(): void
    {
        parent::setUp();
        if (!ConcurrentRunner::available()) {
            $this->markTestSkipped('Needs a real MySQL or MariaDB: SQLite in memory is private to one process.');
        }
        $this->startFromAnEmptyTestDatabase();
        $this->setUpReferralRewardWorld();
        $this->migrateReferralRewardGrants();
        $this->makeOrder(id: 100);
    }

    protected function tearDown(): void
    {
        if (ConcurrentRunner::available()) {
            $this->restoreLanguageFiles();
            $this->startFromAnEmptyTestDatabase();
        }
        parent::tearDown();
    }

    public function test_one_reward_granted_by_several_processes_at_once_is_credited_once(): void
    {
        $reports = ConcurrentRunner::run('referral.credit_once', array_fill(0, 5, $this->grantArguments(writer: 'shared')));

        $this->assertSame([], $this->problemsOf($reports));
        $this->assertSame(1, $this->workersWhere($reports, static fn (array $result): bool => $result['credited']), 'exactly one process credited');
        $this->assertSame(1, $this->referralRows()->count(), 'one wallet row, whatever five processes tried');
        $grant = DB::table('referral_reward_grants')->sole();
        $this->assertSame((int) $this->referralRows()->sole()->id, (int) $grant->wallet_transaction_id);
        $this->assertEqualsWithDelta(10.0, $this->walletBalance(self::REFERRER_ID), 0.000001, 'the balance holds a single credit');
        $this->assertTrue(ConcurrentRunner::ranAtTheSameTime($reports), 'the processes really ran at the same time');
    }

    public function test_the_shared_writer_and_the_customer_manager_writer_racing_for_one_reward_credit_once(): void
    {
        $arguments = [];
        foreach (['shared', 'customer_manager', 'shared', 'customer_manager'] as $writer) {
            $arguments[] = $this->grantArguments(writer: $writer);
        }

        $reports = ConcurrentRunner::run('referral.credit_once', $arguments);

        $this->assertSame([], $this->problemsOf($reports));
        $this->assertSame(1, $this->workersWhere($reports, static fn (array $result): bool => $result['credited']));
        $this->assertSame(1, $this->referralRows()->count());
        $this->assertSame(1, DB::table('referral_reward_grants')->count());
        $this->assertEqualsWithDelta(10.0, $this->walletBalance(self::REFERRER_ID), 0.000001);
    }

    // ---- different grants at the same instant, which is the shape the pool deadlock had -----------------------------

    /**
     * Four DIFFERENT referral rewards granted at the same instant: every one is credited, and nobody is rolled back.
     *
     * The two cases above hand ONE reward to several processes, which is a DUPLICATE, and `insertOrIgnore` is exactly the tool for that.
     * What was never measured here is the other half of the shape that really deadlocked `inventory_pools` in round 12: `INSERT IGNORE`
     * of a row that is NOT there leaves the GAP of the unique key locked until the statement commits, so processes inserting
     * NEIGHBOURING keys into one gap can form a lock cycle and InnoDB answers the victim 1213.
     *
     * This path has every ingredient of that cycle. The unique key is `(referee_id, beneficiary_id)`, so four grants of four adjacent
     * referee ids are four neighbouring index entries; and `creditOnce()` holds the grant inside a transaction that then writes a WALLET
     * row, so each process holds the gap lock while it goes on to take another lock -- the same arrangement as the confirmed-payment
     * settle that `ADifferentPaymentEachIsNotADeadlockTest` measures.
     *
     * It is also the one of the four remaining `insertOrIgnore` sites that moves MONEY, which is why it is measured first.
     *
     * A rollback here is not a slow path: `creditOnce()` returns false for a grant that was already made, so a deadlock victim is
     * indistinguishable from "already rewarded" to its caller -- the referral is silently never paid.
     */
    public function test_four_different_rewards_granted_at_once_are_each_credited_and_nobody_is_rolled_back(): void
    {
        $referees = $this->fourMoreRefereesOfTheSameReferrer();

        $reports = ConcurrentRunner::run('referral.credit_once', array_map(
            fn (int $referee): array => [
                'referee' => $referee, 'beneficiary' => self::REFERRER_ID, 'order' => 100,
                'writer' => 'shared', 'reward_setting' => self::REWARD_SETTING, 'hold_microseconds' => 300000,
            ],
            $referees,
        ));

        $this->assertSame([], $this->problemsOf($reports), 'every process must finish: a 1213 here is a referral silently never paid');
        $this->assertTrue(ConcurrentRunner::ranAtTheSameTime($reports), 'the processes really ran at the same time');

        foreach ($reports as $index => $report) {
            $this->assertTrue($report['result']['credited'] ?? false, "worker {$index} was told the reward was already granted");
        }

        $this->assertSame(
            count($referees),
            (int) DB::table('referral_reward_grants')->whereIn('referee_id', $referees)->count(),
            'one grant row per reward, which is what the unique key is for',
        );
        $this->assertSame(
            count($referees),
            (int) DB::table('wallet_transactions')->where('reference', 'earned_by_referral')->count(),
            'and one credit per reward: four referrals, four payments',
        );
    }

    /**
     * Four more referees of the one referrer, with ADJACENT ids, so their `(referee_id, beneficiary_id)` entries are neighbours in the
     * unique index rather than scattered through it. Scattered keys rarely share a gap, and a pass on scattered keys says nothing.
     *
     * @return list<int>
     */
    private function fourMoreRefereesOfTheSameReferrer(): array
    {
        $referees = [];

        foreach ([11, 12, 13, 14] as $id) {
            DB::table('users')->insert(['id' => $id, 'f_name' => "Referee {$id}", 'referred_by' => self::REFERRER_ID, 'wallet_balance' => 0]);
            $referees[] = $id;
        }

        return $referees;
    }

    private function grantArguments(string $writer): array
    {
        return [
            'referee' => self::REFEREE_ID, 'beneficiary' => self::REFERRER_ID, 'order' => 100,
            'writer' => $writer, 'reward_setting' => self::REWARD_SETTING, 'hold_microseconds' => 300000,
        ];
    }

    /** @return list<string> */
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

    private function workersWhere(array $reports, callable $matches): int
    {
        return count(array_filter($reports, static fn (array $report): bool => ($report['ok'] ?? false) && is_array($report['result'] ?? null) && $matches($report['result'])));
    }
}
