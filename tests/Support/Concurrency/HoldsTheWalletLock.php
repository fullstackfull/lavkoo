<?php

namespace Tests\Support\Concurrency;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;

/**
 * Holds a worker after its first read of a delivery man's wallet INSIDE a transaction -- the read that took the row lock -- so the other
 * worker is certainly waiting on that lock rather than merely following behind it.
 *
 * Shared by the operations that race a delivery man's money: the filing and the collection ({@see DeliveryManWithdrawOperations}) and the
 * credit a delivery pays ({@see DeliveredOrderOperations}).
 */
trait HoldsTheWalletLock
{
    private static function pauseWhileHoldingTheWalletLock(int $microseconds): void
    {
        if ($microseconds <= 0) {
            return;
        }

        $held = false;
        DB::listen(static function (QueryExecuted $query) use (&$held, $microseconds): void {
            if ($held || !preg_match('/deliveryman_(wallets|balances)/', $query->sql) || DB::transactionLevel() === 0) {
                return;
            }

            $held = true;
            usleep($microseconds);
        });
    }
}
