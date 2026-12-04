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
 * **ALL THIRTY-THREE ARE NOW REPAIRED, 2026-12-04, AND THE REASONS BELOW ARE WHY EACH TOOK A MEASUREMENT FIRST.** The census this file
 * keeps is **zero in every one of the six files**, and the six keys stay so a report written the old way tomorrow makes a count too high.
 * What makes the number trustworthy is not the repair, which is mechanical, but that every one of the thirty-three now has a figure
 * measured on both sides of it, by four files that did not exist before the repair:
 *
 *  - `EarningReportFiguresPerDateFilterTest` -- the fifteen in `Admin/ReportController` (five each in `getEarningDataForToday`,
 *    `earningReportThisWeek`, `earningReportSameMonth`). **Three of its four cases ERRORED under `DB_STRICT_TESTS=1` on MariaDB 10.11.14
 *    before, all four pass after**, figures identical on SQLite and MariaDB either side.
 *  - `VendorTransactionReportFiguresPerDateFilterTest` -- the six in `Vendor/TransactionReportController` (the order chart and the expense
 *    chart, each `*_same_month`, `*_this_week`, `getFor*Today`). **Six of seven cases ERRORED before, seven of seven pass after**, the same
 *    ten assertions answering identically on SQLite and MariaDB.
 *  - `AdminChartFiguresPerDateFilterTest` -- the remaining twelve, three each in `Admin/OrderReportController`,
 *    `Admin/ProductReportController`, `Admin/TransactionReportController` and `Admin/VendorProductSaleReportController`. Measured in two
 *    passes: **five of six cases ERRORED before the order-report three were repaired**, then **six of twelve ERRORED before the other nine
 *    were** -- the six belonging to the three unrepaired controllers, while the already-repaired six passed -- and **twelve of twelve pass
 *    after, with 19 assertions identical on SQLite, MariaDB and MariaDB strict.**
 *  - `MoneyReportsGroupOnlyWhatTheySelectTest` counts the sort half of the repair.
 *
 * The repair was figure-preserving by construction, and the construction is what the measurement checked. Two shapes, both grouping by the
 * day ordinal while selecting something else:
 *
 *  - twenty-one statements (today, this_week) selected `DATE_FORMAT(created_at, '%W')` -- the weekday NAME, which their consumers key on --
 *    so the grouping became `'%W'`. Within one day there is one group, and within one week seven distinct weekdays, so nothing merges.
 *  - twelve statements (this_month) selected `YEAR(created_at), MONTH(created_at), DAY(created_at)`, and their consumers key on the day
 *    NUMBER, so the grouping became those three expressions. Within one month the day number and the day ordinal are one for one, so
 *    nothing merges there either.
 *
 * All thirty-three now also order by `max(created_at) desc` instead of `latest('created_at')`, which named a column no group named.
 *
 * **THE PREDICTION ABOUT THE EIGHTEEN OUTSIDE `Admin/ReportController` WAS WRONG, AND THAT IS WHY EACH WAS RE-TESTED.** They were called
 * the harder half, "where a range can span a month and the day ordinal stops being unique". Measured FALSE for all eighteen: every one of
 * the five dispatchers sends a range to its month method only when `$from_year == $to_year` AND `$from_month == $to_month`, a wider range
 * going to `*_same_year` or `*_different_year` instead, and `this_month` is built as `date('Y-m-01')` to `date('Y-m-t')`. The month branch
 * never sees two months, so `YEAR/MONTH/DAY` groups exactly as `'%D'` did. It was checked at each dispatcher rather than taken from a method
 * name, because a prediction about this group had already been wrong once.
 *
 * One real difference from the admin earning report, recorded because it changes what the guarantee is worth: the consumers of the
 * eighteen ASSIGN (`$bucket[$key] = $match['amount']`) where the admin earning report's accumulate (`+=`), so for them the single-month
 * routing is load-bearing rather than incidental -- two rows in one bucket would silently keep the last, not the sum. The month cases of
 * `AdminChartFiguresPerDateFilterTest` put two sales of one day in one fixture for exactly that reason.
 *
 * **Why the thirty-three were counted here for a week before being fixed.** Three reasons, recorded because they are the reasons the
 * register existed and the standard any future entry has to clear:
 *
 *  1. **Nothing ran them.** Every report screen opens on `this_year`, and only `date_type=this_month`, `this_week` or `today` reaches these
 *     methods. `tests/Feature/Reports` was in the serial strict-mode job and green, which proved no test exercised one of them -- so a
 *     repair would have been unproven code, and the register is what made the gap visible instead of invisible.
 *  2. **The figures were NOT obviously safe.** `docs/gcc/tracker/coverage-gaps.md` ("2026-11-25, D2-10/money reports, MEASURED, NOT
 *     FIXED") named all thirty-three and said why: several of them select the weekday NAME (`'%W'`) while grouping by the day of the month
 *     with its ordinal suffix (`'%D'`), and their consumers key on the weekday name, so whether a given site merged anything differed site
 *     by site and each needed its own figure. Thirty-three sites meant thirty-three figure checks, which is a batch of its own.
 *  3. The repair is mechanical and the measurement is not, so doing it without the second is the half that goes wrong.
 *
 * **A related defect this file did NOT count, now also repaired, 2026-12-04:** two TaxModule report endpoints executed
 * `SET sql_mode=(SELECT REPLACE(@@sql_mode,'ONLY_FULL_GROUP_BY',''))` at request time, so hardening `config/database.php` would not even
 * have made those two correct -- they would have removed the protection again for their own session, and one is a seller-facing API. Both
 * statements are deleted, and `tests/Feature/StaffScope/TaxReportsNeedNoLooseSqlModeTest` drives both endpoints with rows to prove the
 * queries never needed them: identical figures on SQLite, MariaDB and MariaDB under `DB_STRICT_TESTS=1`. It also holds the register they
 * may not come back, which `NoDirectSqlOutsideMigrationsTest` used to carry as "DEFECT, recorded not accepted".
 *
 * So this file is now a register at zero, and its teeth point one way: a report written the old way tomorrow makes a count too high. The
 * other direction has been exercised three times this day and the rule it taught is written into the failure message below -- a count that
 * drops is good news that still has to be moved here, in the audit and in the tracker, with what it measured.
 */
class ReportsAStrictServerStillRefusesTest extends TestCase
{
    /**
     * How many statements of the `'%D'` shape each file still holds. All six were repaired on 2026-12-04 -- fifteen, then six, then
     * three, then nine -- and every key stays at zero so a count cannot climb back unnoticed, and so the second case below still has
     * these six files to read.
     */
    private const STILL_GROUPED_BY_THE_DAY_ORDINAL = [
        // Fifteen to zero, measured by EarningReportFiguresPerDateFilterTest.
        'app/Http/Controllers/Admin/ReportController.php' => 0,
        // Six to zero, measured by VendorTransactionReportFiguresPerDateFilterTest.
        'app/Http/Controllers/Vendor/TransactionReportController.php' => 0,
        // Three each to zero, all four measured by AdminChartFiguresPerDateFilterTest.
        'app/Http/Controllers/Admin/OrderReportController.php' => 0,
        'app/Http/Controllers/Admin/ProductReportController.php' => 0,
        'app/Http/Controllers/Admin/TransactionReportController.php' => 0,
        'app/Http/Controllers/Admin/VendorProductSaleReportController.php' => 0,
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
            'Every one of these is ZERO as of 2026-12-04. A count that is HIGHER means a report was written the old way: group by the '
            . 'expressions the select uses, as the eleven call sites of ReportGroupingMatchesWhatItSelectsTest do, and sort by '
            . "max(created_at) rather than latest('created_at'). Before changing this number, measure the figures the statement answers "
            . 'on both sides of the change -- the four files named in this class docblock are the pattern -- and record it here, in '
            . 'docs/gcc/audits/2026-11-30-strict-sql-staff-scope and in the tracker.',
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
     * The routing the repair rests on, read out of a dispatcher rather than asserted in prose: a range that spans two months never reaches
     * a month-grouped method, so grouping that method by `YEAR, MONTH, DAY` cannot merge two months into one bucket. This was the latent
     * safety of the old `'%D'` grouping and it is now the correctness of the new one, which is why the case outlives the repair.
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
            'the application connection is still lenient. Both reasons it had to stay that way are gone as of 2026-12-04: the '
            . 'thirty-three statements this register was opened for are repaired, and the two TaxModule endpoints that stripped '
            . 'ONLY_FULL_GROUP_BY from their own session at request time are deleted (TaxReportsNeedNoLooseSqlModeTest). What is NOT '
            . 'established is that the whole application is strict-conformant: the strict CI jobs run named directories, not every suite. '
            . 'So hardening this is now an owner decision with a full strict-mode run as its evidence, and this assertion exists so it '
            . 'cannot happen silently instead.',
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
