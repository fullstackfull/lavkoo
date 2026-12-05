<?php

namespace App\Services\Customer;

use App\Models\User;
use Closure;
use Exception;
use Illuminate\Database\ConcurrencyErrorDetector;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Runs one write to a customer's balance, a wallet or loyalty-point balance, with the customer's row locked from the moment the
 * balance is read until the write commits.
 *
 * Without the lock, two writers can read the same balance, and the later write then replaces the earlier one: the ledger keeps
 * both entries while the balance keeps only one of them.
 */
final class CustomerBalanceLock
{
    /**
     * @param Closure(User): mixed $write runs with the locked customer, inside the transaction, and returns what the caller gets.
     * @return mixed the closure's result. False when the customer does not exist, or when the write throws an exception; the
     *               transaction is rolled back in both cases, so neither the balance nor the ledger changes.
     * @throws Exception a deadlock or lock-wait timeout, after the rollback: it is not a refusal, and the caller must not read it
     *                   as one.
     */
    public static function apply(int|string $customerId, Closure $write): mixed
    {
        DB::beginTransaction();
        try {
            $customer = User::query()->lockForUpdate()->find($customerId);
            if ($customer === null) {
                DB::rollBack();

                return false;
            }

            $result = $write($customer);
            DB::commit();

            return $result;
        } catch (Exception $exception) {
            // Classified BEFORE the undo, because the undo itself can throw on a real engine and an exception raised inside a catch
            // block replaces the one being handled. See undo().
            $concurrency = (new ConcurrencyErrorDetector())->causedByConcurrencyError($exception);
            self::undo();
            if ($concurrency) {
                throw $exception;
            }
            info($exception);

            return false;
        } catch (Throwable $error) {
            self::undo();

            throw $error;
        }
    }

    /**
     * Undoes this write, and survives the case where the ENGINE has already undone it.
     *
     * InnoDB resolves a deadlock by rolling back the victim's WHOLE transaction, savepoints included. Both live callers of
     * {@see apply()} run it inside an outer transaction, so `DB::rollBack()` here is at nesting level 2 and asks for
     * `ROLLBACK TO SAVEPOINT trans2` -- a savepoint the engine has already discarded. Laravel rethrows a failed rollback unless a
     * lost connection caused it ({@see \Illuminate\Database\Connection::handleRollBackException}), so before this the caller was
     * handed `SQLSTATE[42000] 1305 SAVEPOINT trans2 does not exist` instead of the deadlock that had just happened, and a deadlock
     * nobody can recognise is a deadlock nobody can retry.
     *
     * So: ask for the ordinary undo first, which is what every other failure needs and what keeps an outer transaction that is still
     * alive -- a lock-wait timeout rolls back the STATEMENT only, and discarding the caller's outer work for one would throw away
     * writes the engine kept. Only when THAT fails is the whole transaction already gone, and the one thing left to do is make the
     * connection agree with the engine, so that the caller's own rollback, and anything after it, do not aim at a transaction that
     * no longer exists. Both failures are logged the way this class logs the exceptions it swallows; neither is allowed to escape,
     * because the exception worth raising is the one being handled.
     */
    private static function undo(): void
    {
        try {
            DB::rollBack();

            return;
        } catch (Throwable $savepointIsGone) {
            info($savepointIsGone);
        }

        try {
            DB::rollBack(0);
        } catch (Throwable $transactionIsGone) {
            info($transactionIsGone);
        }
    }
}
