<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

/**
 * The two MySQL functions the panel's name lists are written in, taught to SQLite.
 *
 * `getCustomerNameList()` -- which both panels' order list screens call to fill their customer filter -- selects
 * `IF(id <> "0", CONCAT(f_name, " ", COALESCE(l_name, ""), " (", phone, ")"), ...)`. SQLite has neither `IF` nor `CONCAT`, so those screens
 * are an outright error on the in-memory connection before a single row is read, and a test cannot DRIVE them at all. This is the string
 * half of what {@see TeachesSqliteTheDateFunctionsOfMysql} does for the reports, written the same way and with the same caveat.
 *
 * **BOTH ARE MYSQL'S SEMANTICS, NOT PHP'S.** `CONCAT` answers NULL when ANY argument is NULL, which is exactly why the statement above wraps
 * `l_name` in `COALESCE` -- a customer with no surname would otherwise have no name at all -- so this answers NULL too. `IF` treats a value
 * as true when it is neither NULL nor zero, which is MySQL's rule and not PHP's truthiness. An implementation that was merely convenient
 * here would let a statement pass that a real server answers differently.
 *
 * **WHAT THIS DOES NOT MAKE SQLITE.** It supplies the functions, not the engine: a statement whose correctness depends on collation,
 * `ONLY_FULL_GROUP_BY` or MySQL's type juggling must still be read on a real server.
 */
trait TeachesSqliteTheStringFunctionsOfMysql
{
    protected function teachSqliteTheStringFunctionsOfMysql(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            return;
        }

        $pdo = DB::connection()->getPdo();

        $pdo->sqliteCreateFunction('CONCAT', static function (mixed ...$parts): ?string {
            foreach ($parts as $part) {
                if ($part === null) {
                    return null;
                }
            }

            return implode('', array_map(static fn (mixed $part): string => (string) $part, $parts));
        }, -1);

        $pdo->sqliteCreateFunction('IF', static function (mixed $condition, mixed $whenTrue, mixed $whenFalse): mixed {
            return $condition !== null && $condition != 0 ? $whenTrue : $whenFalse;
        }, 3);
    }
}
