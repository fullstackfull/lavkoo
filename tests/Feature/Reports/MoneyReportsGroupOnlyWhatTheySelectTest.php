<?php

namespace Tests\Feature\Reports;

use App\Contracts\Repositories\OrderRepositoryInterface;
use App\Contracts\Repositories\OrderTransactionRepositoryInterface;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The SECOND family of money statements a strict server refuses: ones that select more than they group by.
 *
 * {@see ReportGroupingMatchesWhatItSelectsTest} is the first family -- `group by DATE_FORMAT(created_at, '%M')` with an
 * `order by created_at` neither the select nor the grouping names -- and was repaired across eleven call sites. This family is
 * the other direction: the grouping is fine and the SELECT names date parts, whole rows or correlated subqueries that are not
 * in it. On a server with `ONLY_FULL_GROUP_BY` each one is error 1055 and the screen is a 500; without it, the engine answers
 * with a value picked from an arbitrary row of the group.
 *
 * Measured on MariaDB 10.11.14 with `DB_STRICT_TESTS=1`: `tests/Feature/StaffScope` was **14 failures in 50 tests** of its
 * three report files, every one error 1055, which is why that directory was declared BLOCKED in
 * {@see \Tests\Unit\Ci\CiStrictModeCoverageIsDeclaredTest}. Eight statements carried it:
 *
 *  1. `OrderTransactionRepository::getListWhereBetween` -- selected year, month, day and the day's name whatever it grouped by.
 *  2. `OrderRepository::getListWhereBetween` -- selected `DAY(created_at)` while grouping by year, month and the day's name.
 *  3. and 4. `Admin\TransactionReportController` and `Vendor\TransactionReportController` -- `select *` over `group by order_id`.
 *  5. `Admin\VendorProductSaleReportController::exportVendorReport` -- `withSum('details', 'tax')`, whose subquery correlates on
 *     `orders`.`id` while the statement groups by `seller_id`; nothing read the column.
 *  6. to 8. `Admin\ReportController`'s vendor earning report -- three more statements, one per seller or payer, each selecting
 *     the year and month of an arbitrary order and sorting by an arbitrary order's date.
 *
 * **What this file does NOT claim.** Only the figures of 1 and 2 are measured here, because those two are reachable from a
 * repository without building a world. The other six are proved end to end by `tests/Feature/StaffScope`, which visits the
 * screens that hold them, and they are guarded here against the shape coming back. And the per-day chart of 2 is still wrong
 * (`test_the_chart_of_one_month_puts_each_days_takings_under_its_own_date`): the owner took option 8A of
 * docs/gcc/OPEN-FINANCIAL-DECISIONS.md on 2026-11-30, the statement groups by the day as well, and each date of a month now
 * carries its own takings while every total is the one it always was.
 */
class MoneyReportsGroupOnlyWhatTheySelectTest extends TestCase
{
    /** Where the repaired shapes live, and what each file may no longer say. */
    private const SHAPES_THAT_MAY_NOT_COME_BACK = [
        'app/Http/Controllers/Admin/TransactionReportController.php' => 'selectRaw("*, sum(qty*price) as order_details_sum_price',
        'app/Http/Controllers/Vendor/TransactionReportController.php' => 'selectRaw("*, sum(qty*price) as order_details_sum_price',
        'app/Http/Controllers/Admin/VendorProductSaleReportController.php' => "withSum('details', 'tax')",
    ];

    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('orders');
        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->string('order_status')->default('pending');
            $table->string('payment_status')->default('paid');
            $table->decimal('order_amount', 24, 2)->default(0);
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->string('seller_is')->nullable();
            $table->timestamps();
        });

        Schema::dropIfExists('order_transactions');
        Schema::create('order_transactions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->string('seller_is')->nullable();
            $table->string('status')->default('disburse');
            $table->decimal('seller_amount', 24, 2)->default(0);
            $table->decimal('admin_commission', 24, 2)->default(0);
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('order_transactions');
        Schema::dropIfExists('orders');

        parent::tearDown();
    }

    /**
     * Both repositories select `YEAR()`, `MONTH()` and `DAYNAME()`, which SQLite does not have, so the behavioural half is
     * MySQL-family only and says so rather than quietly proving nothing on the engine CI runs most often.
     */
    private function skipUnlessTheEngineHasTheseFunctions(): void
    {
        if (!in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('these reports select YEAR(), MONTH() and DAYNAME(), which SQLite does not have');
        }
    }

    private function aDisbursedTransaction(string $at, float $sellerAmount, float $commission): void
    {
        DB::table('order_transactions')->insert([
            'order_id' => 1,
            'seller_id' => 1,
            'seller_is' => 'admin',
            'status' => 'disburse',
            'seller_amount' => $sellerAmount,
            'admin_commission' => $commission,
            'created_at' => $at,
            'updated_at' => $at,
        ]);
    }

    private function aPaidOrder(string $at, float $amount): void
    {
        DB::table('orders')->insert([
            'order_status' => 'delivered',
            'payment_status' => 'paid',
            'order_amount' => $amount,
            'seller_id' => 1,
            'seller_is' => 'admin',
            'created_at' => $at,
            'updated_at' => $at,
        ]);
    }

    /** @return \Illuminate\Support\Collection<int, object> the rows the admin and seller dashboards are built from */
    private function theEarningRows(string $groupBy, string $from, string $to)
    {
        return app(OrderTransactionRepositoryInterface::class)->getListWhereBetween(
            filters: ['seller_is' => 'admin', 'status' => 'disburse'],
            selectColumn: 'seller_amount',
            whereBetween: 'created_at',
            groupBy: $groupBy,
            whereBetweenFilters: [$from, $to],
        );
    }

    // ---------------------------------------------------------------- the earning report, one grouping at a time

    /**
     * The year chart. Two Januaries are two rows -- the grouping always had the year in it -- and the two January transactions
     * are one figure.
     */
    public function test_the_year_chart_of_the_earning_report_runs_and_sums_each_month_of_its_own_year(): void
    {
        $this->skipUnlessTheEngineHasTheseFunctions();
        $this->aDisbursedTransaction('2026-01-10 10:00:00', 60.00, 6.00);
        $this->aDisbursedTransaction('2026-01-20 10:00:00', 40.00, 4.00);
        $this->aDisbursedTransaction('2026-03-05 10:00:00', 250.00, 25.00);

        $rows = $this->theEarningRows(groupBy: 'month', from: '2026-01-01', to: '2026-12-31');

        $this->assertSame(
            ['sums', 'year', 'month'],
            array_keys($rows->first()->getAttributes()),
            'the select of this grouping is its own aggregate and its own date parts, and nothing else: anything else is error 1055',
        );
        $this->assertCount(2, $rows, 'January and March');
        $this->assertSame([2026, 2026], array_map('intval', $rows->pluck('year')->all()), 'the year is the group\'s own');
        $this->assertEqualsWithDelta(100.00, (float) $this->figureOf($rows, 'month', 1), 0.0001, 'the two January transactions are one January figure');
        $this->assertEqualsWithDelta(250.00, (float) $this->figureOf($rows, 'month', 3), 0.0001);
        $this->assertNull($this->figureOf($rows, 'month', 2), 'a month with no transaction has no row, and the chart reads zero for it');
    }

    /** What the dashboard does with these rows: look one up by the key it grouped by ({@see \App\Services\DashboardService::getDateWiseAmount()}). */
    private function figureOf(mixed $rows, string $key, mixed $value): ?string
    {
        $row = $rows->firstWhere($key, $value);

        return $row === null ? null : (string) $row->sums;
    }

    /** The month chart: one row per day of the month, and the day is the day of its own group. */
    public function test_the_month_chart_of_the_earning_report_runs_and_sums_each_day(): void
    {
        $this->skipUnlessTheEngineHasTheseFunctions();
        $this->aDisbursedTransaction('2026-01-04 08:00:00', 10.00, 1.00);
        $this->aDisbursedTransaction('2026-01-04 20:00:00', 15.00, 1.50);
        $this->aDisbursedTransaction('2026-01-09 08:00:00', 70.00, 7.00);

        $rows = $this->theEarningRows(groupBy: 'day', from: '2026-01-01', to: '2026-01-31');

        $this->assertSame(['sums', 'month', 'day'], array_keys($rows->first()->getAttributes()));
        $this->assertEqualsWithDelta(25.00, (float) $this->figureOf($rows, 'day', 4), 0.0001, 'both transactions of the fourth');
        $this->assertEqualsWithDelta(70.00, (float) $this->figureOf($rows, 'day', 9), 0.0001);
        $this->assertNull($this->figureOf($rows, 'day', 5), 'a day with no transaction has no row');
    }

    /** The week chart: one row per weekday name, which is the one thing it groups by. */
    public function test_the_week_chart_of_the_earning_report_runs_and_sums_each_weekday(): void
    {
        $this->skipUnlessTheEngineHasTheseFunctions();
        $this->aDisbursedTransaction('2026-01-04 08:00:00', 10.00, 1.00);
        $this->aDisbursedTransaction('2026-01-05 08:00:00', 30.00, 3.00);

        $rows = $this->theEarningRows(groupBy: 'day_of_week', from: '2026-01-01', to: '2026-01-10');

        $this->assertSame(['sums', 'day_of_week'], array_keys($rows->first()->getAttributes()));
        $this->assertEqualsWithDelta(10.00, (float) $this->figureOf($rows, 'day_of_week', 'Sunday'), 0.0001, '2026-01-04 is a Sunday');
        $this->assertEqualsWithDelta(30.00, (float) $this->figureOf($rows, 'day_of_week', 'Monday'), 0.0001);
        $this->assertNull($this->figureOf($rows, 'day_of_week', 'Tuesday'), 'a weekday with no transaction has no row');
    }

    /** The commission chart reads the other money column through the same shape, so it needs its own case. */
    public function test_the_commission_chart_runs_through_the_same_shape(): void
    {
        $this->skipUnlessTheEngineHasTheseFunctions();
        $this->aDisbursedTransaction('2026-02-10 10:00:00', 100.00, 12.50);

        $rows = app(OrderTransactionRepositoryInterface::class)->getListWhereBetween(
            filters: ['seller_is' => 'admin', 'status' => 'disburse'],
            selectColumn: 'admin_commission',
            whereBetween: 'created_at',
            groupBy: 'month',
            whereBetweenFilters: ['2026-01-01', '2026-12-31'],
        );

        $this->assertSame(['sums', 'year', 'month'], array_keys($rows->first()->getAttributes()));
        $this->assertEqualsWithDelta(12.50, (float) $rows->first()->sums, 0.0001);
    }

    /** A grouping the method does not know asks for no date part at all, because a part it did not group by is not a figure. */
    public function test_an_unknown_grouping_selects_the_sum_alone_rather_than_a_part_of_a_date_it_did_not_group_by(): void
    {
        $this->skipUnlessTheEngineHasTheseFunctions();
        $this->aDisbursedTransaction('2026-02-10 10:00:00', 100.00, 10.00);

        $rows = $this->theEarningRows(groupBy: 'quarter', from: '2026-01-01', to: '2026-12-31');

        $this->assertSame(['sums'], array_keys($rows->first()->getAttributes()));
        $this->assertEqualsWithDelta(100.00, (float) $rows->first()->sums, 0.0001);
    }

    // ---------------------------------------------------------------- the order statistics of the admin dashboard

    /** @return \Illuminate\Support\Collection<int, object> the rows the admin dashboard's order chart is built from */
    private function theOrderRows(string $from, string $to)
    {
        return app(OrderRepositoryInterface::class)->getListWhereBetween(
            filters: ['seller_is' => 'admin', 'payment_status' => 'paid'],
            selectColumn: 'order_amount',
            whereBetween: 'created_at',
            whereBetweenFilters: [$from, $to],
        );
    }

    /**
     * This one query feeds all three of the dashboard's order charts and is grouped by year, month and the day's NAME, whatever
     * the chart; the caller then adds up the rows it wants in PHP. So the month and the weekday figures are sums of whole groups
     * and are right, which is what this case measures.
     */
    public function test_the_order_chart_runs_and_the_month_and_weekday_figures_are_sums_of_whole_groups(): void
    {
        $this->skipUnlessTheEngineHasTheseFunctions();
        $this->aPaidOrder('2026-01-04 10:00:00', 10.00);
        $this->aPaidOrder('2026-01-05 10:00:00', 20.00);
        $this->aPaidOrder('2026-01-11 10:00:00', 30.00);
        $this->aPaidOrder('2026-02-02 10:00:00', 40.00);

        $rows = $this->theOrderRows(from: '2026-01-01', to: '2026-12-31');

        $this->assertEqualsWithDelta(60.00, (float) $rows->where('month', 1)->sum('sums'), 0.0001, 'the three January orders');
        $this->assertEqualsWithDelta(40.00, (float) $rows->where('month', 2)->sum('sums'), 0.0001);
        $this->assertEqualsWithDelta(40.00, (float) $rows->where('day_of_week', 'Sunday')->sum('sums'), 0.0001, 'the 4th and the 11th are Sundays');
        $this->assertEqualsWithDelta(
            60.00,
            (float) $rows->where('day_of_week', 'Monday')->sum('sums'),
            0.0001,
            'January the 5th and February the 2nd are both Mondays, and the week chart adds the rows of both months: the grouping is '
            . 'by year, month and weekday, so a weekday figure is the sum of one row per month, which is what makes it right',
        );
    }

    /**
     * The chart of a month puts each date's takings under that date.
     *
     * **This was the characterisation of a figure that was wrong, and it now asserts the fix.** The statement looked
     * its figure up by `day` while grouping by `year, month, day_of_week`, so one date of each weekday carried that
     * whole weekday's takings and every other date of the month read zero: 10.00 on Sunday the 4th and 30.00 on
     * Sunday the 11th came back as 40.00 and 0.00. The month TOTAL was right, which is why it was never reported.
     *
     * The strict-SQL repair made it `MIN(DAY(created_at))` -- legal under `ONLY_FULL_GROUP_BY`, deterministic, and
     * deliberately still wrong, because correcting a figure a reader is shown was the owner's decision rather than
     * that track's. Taken on 2026-11-30 as option 8A of docs/gcc/OPEN-FINANCIAL-DECISIONS.md: group by the day too.
     *
     * The month total is asserted alongside each date, because the instruction was to put every day on its own date
     * WITHOUT changing the financial total -- and a test that only checked the dates could not tell the difference
     * between moving a figure and inventing one.
     */
    public function test_the_chart_of_one_month_puts_each_days_takings_under_its_own_date(): void
    {
        $this->skipUnlessTheEngineHasTheseFunctions();
        $this->aPaidOrder('2026-01-04 10:00:00', 10.00);
        $this->aPaidOrder('2026-01-11 10:00:00', 30.00);

        $rows = $this->theOrderRows(from: '2026-01-01', to: '2026-01-31');
        $byDay = [];

        foreach (range(1, 31) as $day) {
            $matching = $rows->where('day', $day);
            $byDay[$day] = $matching->count() > 0 ? (float) $matching->sum('sums') : 0.0;
        }

        $this->assertEqualsWithDelta(10.00, $byDay[4], 0.0001, 'the 4th took 10 and reads 10');
        $this->assertEqualsWithDelta(30.00, $byDay[11], 0.0001, 'the 11th took 30 and reads 30, where it used to read nothing');
        $this->assertEqualsWithDelta(40.00, array_sum($byDay), 0.0001, 'and the month total is the same 40 it always was');
        $this->assertSame(
            [4, 11],
            array_values(array_keys(array_filter($byDay))),
            'and no other date of the month carries anything, so nothing was duplicated into a second group',
        );
    }

    /**
     * The year and the week charts are arithmetically unchanged by grouping one level finer.
     *
     * They add up whole groups, and finer groups sum to the same figure -- which is the claim option 8A rests on, so
     * it is asserted rather than reasoned about. Two Sundays in one month: the week chart's Sunday is still their
     * sum, where the month chart now keeps them apart.
     */
    public function test_grouping_by_the_day_leaves_the_weekday_total_alone(): void
    {
        $this->skipUnlessTheEngineHasTheseFunctions();
        $this->aPaidOrder('2026-01-04 10:00:00', 10.00);
        $this->aPaidOrder('2026-01-11 10:00:00', 30.00);

        $rows = $this->theOrderRows(from: '2026-01-01', to: '2026-01-31');

        $this->assertEqualsWithDelta(
            40.00,
            (float) $rows->where('day_of_week', 'Sunday')->sum('sums'),
            0.0001,
            'both Sundays together, which is what the week chart adds up',
        );
        $this->assertEqualsWithDelta(40.00, (float) $rows->sum('sums'), 0.0001, 'and the year chart sums every group to the same total');
    }

    // ---------------------------------------------------------------- the shapes, on every engine

    /** The source half: the four statements no behavioural case here reaches may not go back to the shape a strict server refuses. */
    public function test_no_report_selects_a_whole_row_or_a_dead_subquery_over_a_grouping(): void
    {
        $found = [];

        foreach (self::SHAPES_THAT_MAY_NOT_COME_BACK as $file => $shape) {
            if (str_contains((string) file_get_contents(base_path($file)), $shape)) {
                $found[$file] = $shape;
            }
        }

        $this->assertSame([], $found, 'these statements name columns their GROUP BY does not, which is error 1055 on a strict server');
    }

    /**
     * And the repair is where the defect was: one row per owner or per day, the sum, and a sort the grouping can answer.
     *
     * Nineteen, not four. Four are the vendor earning report's tables, grouped by `seller_id` or `payer_id`. The other fifteen are the
     * admin earning report's day-grouped statements, repaired on 2026-12-04 together with their groupings -- five each in
     * `getEarningDataForToday`, `earningReportThisWeek` and `earningReportSameMonth`, measured figure for figure by
     * `EarningReportFiguresPerDateFilterTest` and proven under `DB_STRICT_TESTS=1`. All nineteen had sorted by `latest('created_at')`,
     * which names a column no group names.
     */
    public function test_every_grouped_statement_of_this_file_sorts_by_the_newest_row_of_its_group(): void
    {
        $source = (string) file_get_contents(base_path('app/Http/Controllers/Admin/ReportController.php'));

        $this->assertSame(
            19,
            preg_match_all("/orderByRaw\\('max\\(created_at\\) desc'\\)/", $source),
            'every statement of this file that groups sorts by the newest row of each group; `latest()` sorted by an arbitrary one',
        );
        $this->assertSame(
            0,
            preg_match_all("/as discount_amount, seller_id, YEAR\\(created_at\\)/", $source),
            'a figure grouped by seller may not also select the year and month of one of that seller\'s orders',
        );
    }

    /**
     * The same sort, in the five report controllers this file does not otherwise drive, so a revert of any of the eighteen is caught here.
     *
     * The thirty-three `'%D'`-grouped statements were all repaired on 2026-12-04 and `ReportsAStrictServerStillRefusesTest` holds the
     * grouping half of that at zero per file. This is the sort half for the eighteen outside `Admin/ReportController`: each of them had
     * sorted by `latest('created_at')`, a column no group names, and now sorts by `max(created_at)`, which every group can answer.
     *
     * A count here is a census of a repair, not of a behaviour, so it is deliberately separate from the cases above that run a chart and
     * read its figures. The figures of all eighteen are measured by `VendorTransactionReportFiguresPerDateFilterTest` (six) and
     * `AdminChartFiguresPerDateFilterTest` (twelve); what this guard adds is that nobody puts `latest('created_at')` back without them.
     */
    public function test_the_eighteen_repaired_sorts_of_the_other_report_controllers_are_still_there(): void
    {
        $expected = [
            // The page of the shop's transactions draws its days from its settlements now and has no grouped statement left to sort.
            'app/Http/Controllers/Vendor/TransactionReportController.php' => 0,
            'app/Http/Controllers/Admin/OrderReportController.php' => 3,
            'app/Http/Controllers/Admin/ProductReportController.php' => 3,
            'app/Http/Controllers/Admin/TransactionReportController.php' => 3,
            'app/Http/Controllers/Admin/VendorProductSaleReportController.php' => 3,
        ];

        $counted = [];

        foreach (array_keys($expected) as $file) {
            $counted[$file] = preg_match_all(
                "/orderByRaw\\('max\\(created_at\\) desc'\\)/",
                (string) file_get_contents(base_path($file)),
            );
        }

        $this->assertSame(
            $expected,
            $counted,
            "A count that is LOWER means a grouped statement went back to sorting by a column its grouping does not name, which is error "
            . '1055 on a strict server. A count that is HIGHER is a new grouped statement, which is welcome, but its figures have to be '
            . 'measured before and after the way the two files named in this docblock measure theirs, and then the number moved here.',
        );
    }

    /**
     * The day of the order chart is GROUPED BY, which is what makes a bare `DAY(created_at)` both legal and right.
     *
     * This guard used to require `MIN(DAY(created_at))`, because `day` was not grouped and a bare selection of it is
     * error 1055 on a strict server. Option 8A removed that premise: grouping by the day makes the aggregate
     * unnecessary, and keeping it would put the month chart back under one date per weekday. So the invariant is now
     * the grouping, and both halves are asserted -- the aggregate must be gone AND the group must be there, because
     * either one alone would let the other slip back.
     */
    public function test_the_order_chart_groups_by_the_day_it_selects(): void
    {
        $source = (string) file_get_contents(base_path('app/Repositories/OrderRepository.php'));

        $this->assertStringContainsString("groupby('year', 'month', 'day', 'day_of_week')", $source, 'the day is one of the grouped expressions');
        $this->assertStringContainsString('DAY(created_at) day,DAYNAME(created_at) day_of_week', $source, 'and it is selected plainly, which a grouped expression may be');
        // The ALIASED form, which is the code: `MIN(DAY(created_at)) day`. The bare expression also appears in that
        // method's comment, where it records why the aggregate was there and why it went -- and that history is the
        // thing most likely to stop somebody reinstating it, so the guard is narrowed rather than the comment cut.
        $this->assertStringNotContainsString(
            'MIN(DAY(created_at)) day',
            $source,
            'the aggregate was only ever a way to be legal while ungrouped, and it reported a whole weekday under one date',
        );
    }
}
