<?php

namespace Tests\Support\Concurrency;

use App\Models\User;
use App\Services\Customer\CustomerBalanceLock;
use Illuminate\Database\ConcurrencyErrorDetector;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Two balance writes inside ONE outer transaction, in an order the test chooses, so that two processes running this in opposite
 * orders deadlock on a real engine rather than when the scheduler feels like it.
 *
 * The shape is the one the admin and vendor "return the edited order's amount to the wallet" screens have: an outer transaction
 * around a call to {@see CustomerBalanceLock::apply()}, which opens a SAVEPOINT rather than a transaction of its own. A row lock
 * belongs to the transaction and not to the savepoint, so the first wallet stays locked after the first `apply()` has committed its
 * savepoint -- which is what lets the two processes hold one lock each and then ask for the other's.
 */
final class BalanceLockOperations
{
    private const CREDIT = 10.0;

    /**
     * @param array{first: int, second: int, hold_point?: string, wait_point?: string} $args
     * @return array{order: array{int, int}, outcome: string, error?: string, sqlstate?: string, message?: string,
     *               concurrency?: bool, rollback_error?: string, held_for?: float}
     */
    public static function creditTwoWalletsInOneTransaction(array $args, int $index): array
    {
        $first = (int) $args['first'];
        $second = (int) $args['second'];
        $report = ['order' => [$first, $second]];

        DB::beginTransaction();
        try {
            CustomerBalanceLock::apply($first, static fn (User $customer): bool => self::credit($customer));

            // Both processes now hold their first row lock. Only then may either ask for the other's, which is the one
            // interleaving a deadlock needs and the one the scheduler gives only sometimes.
            Rendezvous::mark('holds-its-first-lock-' . $index);
            $report['held_for'] = Rendezvous::waitFor('holds-its-first-lock-' . (1 - $index));

            CustomerBalanceLock::apply($second, static fn (User $customer): bool => self::credit($customer));

            DB::commit();
            $report['outcome'] = 'committed';

            return $report;
        } catch (Throwable $exception) {
            $report['outcome'] = 'threw';
            $report['error'] = $exception::class;
            $report['sqlstate'] = (string) $exception->getCode();
            $report['message'] = mb_substr($exception->getMessage(), 0, 300);
            $report['concurrency'] = (new ConcurrencyErrorDetector())->causedByConcurrencyError($exception);

            // The outer caller's own undo, which both live callers do on Throwable. Reported rather than swallowed: if the inner
            // rollback left the connection's nesting count disagreeing with the engine, this is where it shows.
            try {
                DB::rollBack();
            } catch (Throwable $rollbackFailed) {
                $report['rollback_error'] = $rollbackFailed::class . ': ' . mb_substr($rollbackFailed->getMessage(), 0, 200);
            }

            $report['transaction_level_after'] = DB::transactionLevel();

            return $report;
        }
    }

    private static function credit(User $customer): bool
    {
        DB::table('users')->where('id', $customer->id)->increment('wallet_balance', self::CREDIT);

        return true;
    }
}
