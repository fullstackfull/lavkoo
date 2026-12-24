<?php

namespace Tests\Support;

use Closure;
use Illuminate\Support\Facades\DB;
use PDO;

/**
 * The date functions the money reports are written in, taught to SQLite.
 *
 * Every report screen of this application groups and labels its rows with the date functions MySQL names -- `YEAR`, `MONTH`, `DAY`,
 * `DAYNAME`, `DAYOFWEEK` and `DATE_FORMAT` -- and SQLite has none of them, so a report route is an outright error on the in-memory
 * connection before it reaches a figure. Registering them as user functions is what lets those routes be DRIVEN rather than reasoned about.
 *
 * **WHAT THIS DOES NOT MAKE SQLITE.** It supplies the functions, not the engine's semantics: SQLite still has no `ONLY_FULL_GROUP_BY`, and
 * still answers a statement that selects more than it groups by with a value from a row of its choosing. A figure measured here is therefore
 * a figure of THIS engine, and a money report whose statement has that shape must also be read on a real server --
 * {@see \Tests\Feature\Reports\ReportsAStrictServerStillRefusesTest} counts thirty-three statements of exactly that kind.
 *
 * Extracted from {@see BuildsStaffOrderWorld}, which owns the staff order world and had this method inside it, so that a test needing the
 * functions does not have to take a whole world with them. That trait uses this one, so a class using both still has one copy.
 */
trait TeachesSqliteTheDateFunctionsOfMysql
{
    /** The graphs and reports group by the date parts MySQL names (YEAR, MONTH, DAY, DAYNAME, DAYOFWEEK, DATE_FORMAT): SQLite has none of them. */
    protected function teachSqliteTheDateFunctionsOfMysql(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            return;
        }

        self::teachTheDateFunctionsOfMysqlTo(DB::connection()->getPdo());
    }

    public static function teachTheDateFunctionsOfMysqlTo(PDO $pdo): void
    {
        $part = static fn (string $format): Closure => static fn (?string $date): int|string|null => $date === null ? null : (ctype_alpha($format) && strlen($format) === 1 && in_array($format, ['Y', 'n', 'j', 'w'], true) ? (int) date($format, strtotime($date)) : date($format, strtotime($date)));
        $pdo->sqliteCreateFunction('YEAR', $part('Y'), 1);
        $pdo->sqliteCreateFunction('MONTH', $part('n'), 1);
        $pdo->sqliteCreateFunction('DAY', $part('j'), 1);
        $pdo->sqliteCreateFunction('DAYNAME', $part('l'), 1);
        $pdo->sqliteCreateFunction('DAYOFWEEK', static fn (?string $date): ?int => $date === null ? null : (int) date('w', strtotime($date)) + 1, 1);
        $pdo->sqliteCreateFunction('DATE_FORMAT', static fn (?string $date, string $format): ?string => $date === null ? null : date(strtr($format, ['%Y' => 'Y', '%y' => 'y', '%m' => 'm', '%d' => 'd', '%M' => 'F', '%D' => 'jS', '%W' => 'l', '%b' => 'M', '%a' => 'D', '%e' => 'j', '%H' => 'H', '%i' => 'i', '%s' => 's']), strtotime($date)), 2);
    }
}
