<?php

namespace Tests\Feature\Reports;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The money-report statements a strict server would still refuse, counted per file, so the number cannot grow unnoticed.
 *
 * Two families of this defect have been repaired: the `'%M'` and `'%Y'` groupings of eleven call sites
 * ({@see ReportGroupingMatchesWhatItSelectsTest}) and the sixteen statements that blocked `tests/Feature/StaffScope` and
 * `tests/Feature/PlatformAdmin` from running under strict mode at all
 * ({@see MoneyReportsGroupOnlyWhatTheySelectTest}, docs/gcc/audits/2026-11-30-strict-sql-staff-scope). **This is the third, and it is
 * deliberately NOT repaired here**: `groupBy(DB::raw("DATE_FORMAT(created_at, '%D')"))`, thirty-three statements across six controllers,
 * each selecting date parts the grouping does not name (`YEAR()`, `MONTH()`, `DAY()`, or a `'%W'` day name) and ordering by `created_at`,
 * which no group names either.
 *
 * **FIFTEEN OF THE THIRTY-THREE ARE NOW REPAIRED, 2026-12-04, AND THE REASONS BELOW ARE WHY IT TOOK A MEASUREMENT FIRST.** All fifteen in
 * `ReportController` are gone -- five each in `getEarningDataForToday`, `earningReportThisWeek` and `earningReportSameMonth` -- so this
 * register stood at **eighteen statements across five controllers**, with `ReportController` kept in the list at zero so a return
 * cannot pass unnoticed. What made the repair provable was `EarningReportFiguresPerDateFilterTest`, which calls
 * `earningReportCommonFilter()` once per date filter and asserts every non-zero figure in its buckets. It answered reason 1 by running
 * them, and reason 2 by measuring them: **three of its four cases ERRORED under `DB_STRICT_TESTS=1` on MariaDB 10.11.14 before the repair
 * -- today, this_week, this_month -- while the this_year control passed, and all four pass after it, with the figures identical on SQLite
 * and MariaDB either side.** That is the register's own demand met in both directions.
 *
 * The repair itself was figure-preserving by construction, and that is why these fifteen could go first. Two shapes, both grouping by the
 * day ordinal while selecting something else:
 *
 *  - ten statements (today, this_week) selected `DATE_FORMAT(created_at, '%W')` -- the weekday NAME, which their consumers key on -- so
 *    the grouping became `'%W'`. Within one day there is one group, and within one week seven distinct weekdays, so nothing merges.
 *  - five statements (this_month) selected `YEAR(created_at), MONTH(created_at), DAY(created_at)`, and their consumer keys on the day
 *    NUMBER, so the grouping became those three expressions. Within one month the day number and the day ordinal are one for one, so
 *    nothing merges there either.
 *
 * Both now also order by `max(created_at) desc` instead of `latest('created_at')`, which named a column no group named -- the same repair
 * the four statements of `seller_earning_query_table` already carried, now nineteen in this file and counted by
 * {@see MoneyReportsGroupOnlyWhatTheySelectTest::test_every_grouped_statement_of_this_file_sorts_by_the_newest_row_of_its_group}.
 *
 * **SIX MORE REPAIRED THE SAME DAY, AND THE PREDICTION ABOUT THEM WAS WRONG.** `Vendor/TransactionReportController`'s six are gone --
 * three in the order chart and three in the expense chart, each of them `*_same_month`, `*_this_week` and `getFor*Today` -- so this register
 * now stands at **TWELVE statements across four controllers**. They were expected to be the harder half, "where a range can span a month and
 * the day ordinal stops being unique", and for these six that is FALSE: both dispatchers send a range to the month method only when
 * `$from_year == $to_year` AND `$from_month == $to_month`, a wider range going to `*_same_year` or `*_different_year` instead, and
 * `this_month` is built as `date('Y-m-01')` to `date('Y-m-t')`. The month branch never sees two months, so `YEAR/MONTH/DAY` groups exactly
 * as `'%D'` did. Measured by `VendorTransactionReportFiguresPerDateFilterTest`, which went from **six of its seven cases ERRORING** under
 * `DB_STRICT_TESTS=1` to seven of seven passing, with the same ten assertions answering identically on SQLite and MariaDB before and after.
 * That file also records the one real difference from the admin report: these consumers ASSIGN where the admin's accumulate, so the
 * single-month guarantee is load-bearing rather than incidental, and it was checked at the dispatcher rather than taken from a method name.
 *
 * **The twelve that remain still need a figure each**, and the prediction above has to be re-tested per controller rather than assumed for
 * the group -- it has now been wrong once. Reason 2 below is about them.
 *
 * **Why the remaining twelve are counted rather than fixed.** Three reasons, in order of weight:
 *
 *  1. **Nothing runs them.** Every report screen opens on `this_year`, and only `date_type=this_month`, `this_week` or `today` reaches
 *     these methods. Measured: `tests/Feature/Reports` is in the serial strict-mode job and green, so no test in this suite exercises one
 *     of these statements -- which also means a repair would be unproven code, and this register is what makes the gap visible instead.
 *  2. **The figures are NOT obviously safe, and the record of that is older than this file.** `docs/gcc/tracker/coverage-gaps.md`
 *     ("2026-11-25, D2-10/money reports, MEASURED, NOT FIXED") names all thirty-three and says why they were left: the dispatchers do
 *     route a range by span (`order_report_chart_filter`: different year to `*_different_year`, different month to `*_same_year`, otherwise
 *     `*_same_month`), so a `'%D'`-grouped method is single-month by contract -- but **several of these sites select the weekday NAME
 *     (`'%W'`) while grouping by the day of the month with its ordinal suffix (`'%D'`), and their consumers key on the weekday name**, so
 *     whether a given site merges anything differs site by site and each needs its own figure measured before and after. Thirty-three
 *     sites with thirty-three figure checks is a batch of its own, and it belongs to the money lane.
 *  3. The repair is mechanical and the measurement is not, so doing it without the second is the half that goes wrong.
 *
 * **A related defect this file does NOT count, because another guard already holds it:** two TaxModule report endpoints execute
 * `SET sql_mode=(SELECT REPLACE(@@sql_mode,'ONLY_FULL_GROUP_BY',''))` at request time, so hardening `config/database.php` would not even
 * make those two correct -- they would remove the protection again for their own session, and one is a seller-facing API.
 * `tests/Unit/Architecture/NoDirectSqlOutsideMigrationsTest` lists both, labelled "DEFECT, recorded not accepted".
 *
 * So this file is a register with teeth in both directions: a report written the old way tomorrow makes a count too high, and a repair
 * makes one too low -- and that is the moment to move the number here, in the audit and in the tracker, rather than to discover later
 * that "thirty-three" was true in November.
 */
class ReportsAStrictServerStillRefusesTest extends TestCase
{
    /** How many statements of the `'%D'` shape each file still holds. */
    private const STILL_GROUPED_BY_THE_DAY_ORDINAL = [
        // Repaired 2026-12-04: fifteen to zero. The key stays so the count cannot climb back unnoticed and so the second case
        // below still reads this file. See the repair paragraph in this class's docblock.
        'app/Http/Controllers/Admin/ReportController.php' => 0,
        // Repaired 2026-12-04: six to zero, measured by VendorTransactionReportFiguresPerDateFilterTest. The key stays so the
        // count cannot climb back unnoticed, and so the second case below still reads this file.
        'app/Http/Controllers/Vendor/TransactionReportController.php' => 0,
        'app/Http/Controllers/Admin/OrderReportController.php' => 3,
        'app/Http/Controllers/Admin/ProductReportController.php' => 3,
        'app/Http/Controllers/Admin/TransactionReportController.php' => 3,
        'app/Http/Controllers/Admin/VendorProductSaleReportController.php' => 3,
    ];

    private const DAY_ORDINAL_GROUPING = 'groupBy(DB::raw("DATE_FORMAT(created_at, \'%D\')"))';

    public function test_the_statements_a_strict_server_would_still_refuse_are_exactly_these(): void
    {
        $counted = [];

        foreach (array_keys(self::STILL_GROUPED_BY_THE_DAY_ORDINAL) as $file) {
            $counted[$file] = substr_count((string) file_get_contents(base_path($file)), self::DAY_ORDINAL_GROUPING);
        }

        $this->assertSame(
            self::STILL_GROUPED_BY_THE_DAY_ORDINAL,
            $counted,
            'A count that is HIGHER means a report was written the old way: group by the expressions the select uses, as the eleven call '
            . "sites of ReportGroupingMatchesWhatItSelectsTest do. A count that is LOWER means one was repaired, which is good news that "
            . 'has to be recorded here, in docs/gcc/audits/2026-11-30-strict-sql-staff-scope and in the tracker, with what it measured.',
        );
    }

    /**
     * The direction that matters more: the shape that DID take two directories out of strict mode may not come back.
     *
     * `select *` with an aggregate over a `GROUP BY` is error 1055 on every one of these engines, and it was in both transaction reports
     * until 2026-11-30. The fifteen and five remaining `selectRaw("*, …")` statements in these files are plain row selects with one
     * computed column and NO grouping, which a strict server accepts -- so the count that has to stay zero is the pair, not the `select *`.
     */
    public function test_no_report_selects_a_whole_row_with_an_aggregate_over_a_grouping(): void
    {
        $found = [];

        foreach (array_keys(self::STILL_GROUPED_BY_THE_DAY_ORDINAL) as $file) {
            $lines = file(base_path($file), FILE_IGNORE_NEW_LINES) ?: [];

            foreach ($lines as $number => $line) {
                if (!str_contains($line, 'selectRaw("*') || preg_match('/sum\(|count\(|SUM\(|COUNT\(/', $line) !== 1) {
                    continue;
                }

                if (preg_match('/groupBy|groupby/', implode("\n", array_slice($lines, $number, 5))) === 1) {
                    $found[] = $file . ':' . ($number + 1);
                }
            }
        }

        $this->assertSame([], $found, "A whole row selected over a GROUP BY is error 1055 on MySQL 8 and MariaDB:\n  " . implode("\n  ", $found));
    }

    /**
     * And the reachability claim this register rests on, read out of the dispatcher rather than asserted in prose: a range that spans two
     * months never reaches a `'%D'`-grouped method, so what they merge is latent.
     */
    public function test_a_range_that_spans_two_months_is_routed_away_from_the_day_grouped_methods(): void
    {
        $source = (string) file_get_contents(base_path('app/Http/Controllers/Admin/OrderReportController.php'));

        $this->assertMatchesRegularExpression(
            '/if \(\$from_year != \$to_year\) \{\s*return self::order_report_different_year/',
            $source,
            'a range of two years must still be routed to the year-grouped sibling',
        );
        $this->assertMatchesRegularExpression(
            '/\} elseif \(\$from_month != \$to_month\) \{\s*return self::order_report_same_year/',
            $source,
            'a range of two months must still be routed to the month-grouped sibling, or the day-ordinal grouping starts merging two months',
        );
    }

    /** The one engine fact the register assumes: the application connection is lenient, which is why none of these is a 500 today. */
    public function test_the_application_connection_is_still_the_lenient_one(): void
    {
        $this->assertStringContainsString(
            "'strict' => false",
            (string) file_get_contents(base_path('config/database.php')),
            'if the application connection is hardened, these thirty-three statements are thirty-three 500s and this register becomes urgent',
        );

        if (!in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $this->assertSame(
            getenv('DB_STRICT_TESTS') === '1',
            str_contains((string) DB::selectOne('SELECT @@SESSION.sql_mode AS mode')->mode, 'ONLY_FULL_GROUP_BY'),
            'the TEST connection is the strict one, and only under DB_STRICT_TESTS: both halves have to stay true for this register to mean anything',
        );
    }
}
