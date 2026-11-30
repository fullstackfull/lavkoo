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
 * (`test_the_chart_of_one_month_still_puts_a_whole_weekdays_takings_under_one_date`): correcting it moves a figure a reader is
 * shown, so it is written up for the owner in docs/gcc/audits/2026-11-30-strict-sql-staff-scope/README.md and not decided here.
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
     * THE CHARACTERISATION, and the one thing in this file that is pinned because it is WRONG.
     *
     * The chart of a month looks its figure up by `day`, and `day` is not grouped by: one date of each weekday group carries
     * that weekday's whole takings and every other date of the month reads zero. `MIN(DAY(created_at))` is what the statement
     * now says, which makes the value legal under `ONLY_FULL_GROUP_BY` and deterministic -- the earliest such date -- without
     * changing any sum, and measured on MariaDB 10.11.14 it is the value the lenient server already answered.
     *
     * Correcting the chart means grouping by the day as well, which MOVES figures a reader is shown, so it is the owner's
     * decision and not this track's: docs/gcc/audits/2026-11-30-strict-sql-staff-scope/README.md. Until it is taken, this is
     * what the screen does, and a change to it will fail here and be read rather than slip through.
     */
    public function test_the_chart_of_one_month_still_puts_a_whole_weekdays_takings_under_one_date(): void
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

        $this->assertEqualsWithDelta(40.00, $byDay[4], 0.0001, 'the 4th carries its own 10 and the 11th\'s 30, because the group is the weekday');
        $this->assertEqualsWithDelta(0.00, $byDay[11], 0.0001, 'and the 11th, which took 30, reads nothing');
        $this->assertEqualsWithDelta(40.00, array_sum($byDay), 0.0001, 'the month total is right, which is why this has gone unnoticed');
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

    /** And the repair is where the defect was: one row per owner, the sum, and a sort the grouping can answer. */
    public function test_the_vendor_earning_report_groups_four_sums_by_their_owner_and_sorts_by_the_newest_of_each_group(): void
    {
        $source = (string) file_get_contents(base_path('app/Http/Controllers/Admin/ReportController.php'));

        $this->assertSame(
            4,
            preg_match_all("/orderByRaw\\('max\\(created_at\\) desc'\\)/", $source),
            'the four statements grouped by seller_id or payer_id sort by the newest row of each group; `latest()` sorted by an arbitrary one',
        );
        $this->assertSame(
            0,
            preg_match_all("/as discount_amount, seller_id, YEAR\\(created_at\\)/", $source),
            'a figure grouped by seller may not also select the year and month of one of that seller\'s orders',
        );
    }

    /** The day of the order chart is the group's own, which is the half of the 1055 that could not be removed by deleting a column. */
    public function test_the_order_chart_selects_the_day_as_an_aggregate_of_its_group(): void
    {
        $this->assertStringContainsString(
            'MIN(DAY(created_at)) day',
            (string) file_get_contents(base_path('app/Repositories/OrderRepository.php')),
            'a bare DAY(created_at) is not in this statement\'s GROUP BY, so a strict server refuses it',
        );
    }
}
