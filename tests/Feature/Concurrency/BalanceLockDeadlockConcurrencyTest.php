<?php

namespace Tests\Feature\Concurrency;

use Illuminate\Support\Facades\DB;
use Tests\Support\Concurrency\ConcurrentRunner;
use Tests\Support\Wallet\WalletTables;
use Tests\TestCase;

/**
 * E-09: a deadlock reaches the caller AS A DEADLOCK, measured on an engine that can raise one.
 *
 * `CustomerBalanceLock::apply()` promises in its own docblock to rethrow "a deadlock or lock-wait timeout, after the rollback: it is
 * not a refusal, and the caller must not read it as one". The only test of that promise FABRICATES the exception and throws it from
 * the closure, so the savepoint the rollback needs is still there and the rollback succeeds. A fabricated exception on SQLite says
 * nothing about a deadlock on InnoDB, and on InnoDB the promise did not hold:
 *
 * InnoDB resolves a deadlock by rolling back the victim's WHOLE transaction, savepoints included. `apply()` runs inside an outer
 * transaction in both of its live callers (the admin and vendor "return the edited order's amount to the wallet" screens), so its
 * `DB::rollBack()` is at nesting level 2 and issues `ROLLBACK TO SAVEPOINT trans2` against a savepoint the engine has already
 * discarded. That raises a second exception FROM INSIDE THE CATCH BLOCK, which replaces the one being handled, and the caller is
 * handed `SQLSTATE[42000] 1305 SAVEPOINT trans2 does not exist` instead of the deadlock. Laravel rethrows a failed rollback unless
 * it was caused by a lost connection (`Connection::handleRollBackException`), so nothing above absorbs it.
 *
 * No money is lost or duplicated by it -- the engine's own rollback undoes the victim's credit, and this test asserts the balances to
 * prove that -- but a deadlock that cannot be recognised as one cannot be retried as one, and every caller is left reading a
 * classification error as an unknown database failure.
 *
 * The interleaving is ARRANGED and not hoped for: two processes credit two wallets inside one transaction in OPPOSITE orders, and a
 * {@see \Tests\Support\Concurrency\Rendezvous} holds each until both hold their first row lock. A row lock belongs to the
 * transaction rather than to the savepoint, so the first wallet is still locked after the first `apply()` has released its savepoint,
 * which is what makes the second request a cycle. The test asserts the hold really happened.
 */
class BalanceLockDeadlockConcurrencyTest extends TestCase
{
    private const FIRST_CUSTOMER = 1;

    private const SECOND_CUSTOMER = 2;

    private const OPENING_BALANCE = 100.0;

    private const CREDIT = 10.0;

    protected function setUp(): void
    {
        parent::setUp();

        if (!ConcurrentRunner::available()) {
            $this->markTestSkipped('Needs a real MySQL or MariaDB: SQLite in memory is private to one process, and cannot raise a deadlock.');
        }

        WalletTables::reset();
        WalletTables::seedCustomer(customerId: self::FIRST_CUSTOMER, walletBalance: self::OPENING_BALANCE);
        WalletTables::seedCustomer(customerId: self::SECOND_CUSTOMER, walletBalance: self::OPENING_BALANCE);
    }

    protected function tearDown(): void
    {
        WalletTables::drop();

        parent::tearDown();
    }

    public function test_the_loser_of_a_real_deadlock_is_handed_the_deadlock_and_not_a_missing_savepoint(): void
    {
        [$committed, $threw] = $this->raceTwoOppositeOrders();

        self::assertSame('committed', $committed['outcome']);
        self::assertSame('threw', $threw['outcome']);

        self::assertTrue(
            (bool) $threw['concurrency'],
            "the loser was handed something that is not a concurrency error: {$threw['error']} SQLSTATE[{$threw['sqlstate']}] {$threw['message']}",
        );
        self::assertStringNotContainsStringIgnoringCase(
            'savepoint',
            (string) $threw['message'],
            'the deadlock was replaced by the failure of the rollback that handles it',
        );
        self::assertStringContainsStringIgnoringCase('deadlock', (string) $threw['message']);
    }

    /** The outer caller's own undo still works afterwards, and the connection is left outside any transaction. */
    public function test_the_outer_callers_rollback_still_succeeds_and_the_nesting_is_left_at_zero(): void
    {
        [, $threw] = $this->raceTwoOppositeOrders();

        self::assertArrayNotHasKey('rollback_error', $threw, 'the outer rollback failed: ' . ($threw['rollback_error'] ?? ''));
        self::assertSame(0, (int) $threw['transaction_level_after']);
    }

    /**
     * The money half, which is what makes this a classification defect and not a money one: the winner's two credits are both
     * there, the loser's are both gone, and no row of either is left half applied.
     */
    public function test_the_winners_credits_are_kept_and_the_losers_are_undone_whole(): void
    {
        $this->raceTwoOppositeOrders();

        self::assertSame(self::OPENING_BALANCE + self::CREDIT, $this->balanceOf(self::FIRST_CUSTOMER));
        self::assertSame(self::OPENING_BALANCE + self::CREDIT, $this->balanceOf(self::SECOND_CUSTOMER));
    }

    /**
     * Two processes, one transaction each, the two wallets in opposite orders, held at a meeting point until both hold their first
     * lock. Returns the committed report first and the throwing one second, and fails if the engine did not produce exactly one of
     * each -- which is what says a deadlock really happened rather than one process merely waiting for the other.
     *
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function raceTwoOppositeOrders(): array
    {
        $reports = ConcurrentRunner::run('balance_lock.credit_two_wallets', [
            ['first' => self::FIRST_CUSTOMER, 'second' => self::SECOND_CUSTOMER],
            ['first' => self::SECOND_CUSTOMER, 'second' => self::FIRST_CUSTOMER],
        ]);

        self::assertCount(2, $reports);
        foreach ($reports as $index => $report) {
            self::assertTrue((bool) $report['ok'], "worker {$index} did not finish: " . json_encode($report));
            self::assertGreaterThan(0.0, (float) $report['result']['held_for'], "worker {$index} did not wait for the other's first lock");
        }

        $outcomes = array_map(static fn (array $report): array => $report['result'], $reports);
        $committed = array_values(array_filter($outcomes, static fn (array $one): bool => $one['outcome'] === 'committed'));
        $threw = array_values(array_filter($outcomes, static fn (array $one): bool => $one['outcome'] === 'threw'));

        self::assertCount(1, $committed, 'exactly one process should win a deadlock: ' . json_encode($outcomes));
        self::assertCount(1, $threw, 'exactly one process should lose a deadlock: ' . json_encode($outcomes));

        return [$committed[0], $threw[0]];
    }

    private function balanceOf(int $customerId): float
    {
        return (float) DB::table('users')->where('id', $customerId)->value('wallet_balance');
    }
}
