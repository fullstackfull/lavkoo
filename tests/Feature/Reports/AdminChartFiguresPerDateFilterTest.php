<?php

namespace Tests\Feature\Reports;

use App\Http\Controllers\Admin\OrderReportController;
use App\Http\Controllers\Admin\ProductReportController;
use App\Http\Controllers\Admin\TransactionReportController;
use App\Http\Controllers\Admin\VendorProductSaleReportController;
use App\Services\DashboardService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\BuildsProductCatalog;
use Tests\Support\TeachesSqliteTheDateFunctionsOfMysql;
use Tests\TestCase;

/**
 * What the admin charts answer, for each date filter, written down before anything is repaired.
 *
 * The third of these files, after {@see EarningReportFiguresPerDateFilterTest} (fifteen statements in
 * `Admin/ReportController`) and {@see VendorTransactionReportFiguresPerDateFilterTest} (six in
 * `Vendor/TransactionReportController`). It covers `Admin/OrderReportController`'s three, which
 * {@see ReportsAStrictServerStillRefusesTest} counts: they group by `DATE_FORMAT(created_at, '%D')` while selecting date parts
 * the grouping does not name, and sort by `created_at`, which no group names -- error 1055 under `ONLY_FULL_GROUP_BY`. It then
 * covers the same three in `Admin/ProductReportController`, `Admin/TransactionReportController` and
 * `Admin/VendorProductSaleReportController`, which are the last of the thirty-three: all four controllers hold exactly the month,
 * week and today shapes, and all four dispatchers carry the same single-month guard, read one by one rather than assumed.
 *
 * **THE PATTERN IS NOW MEASURED ACROSS THREE CONTROLLERS AND IT IS THE SAME ONE.** `order_report_chart_filter` sends a range to
 * the month method only when `$from_year == $to_year` AND `$from_month == $to_month` -- a wider range goes to
 * `order_report_same_year` -- and `this_month` is built as `date('Y-m-01')` to `date('Y-m-t')`. So the month branch never sees
 * two months, the day ordinal is unique inside what it reads, and `YEAR/MONTH/DAY` groups exactly as `'%D'` did. The week and
 * today statements select the weekday NAME and their consumer compares against the weekday NAME, so `'%W'` is the grouping they
 * already describe.
 *
 * The consumer ASSIGNS rather than accumulates (`$order_amount[$inc] = $match['order_amount']`), as the vendor charts do and
 * unlike `Admin/ReportController`'s, so the single-month guarantee is load-bearing rather than incidental and was read at the
 * dispatcher rather than taken from the method's name.
 */
class AdminChartFiguresPerDateFilterTest extends TestCase
{
    use BuildsProductCatalog;
    use TeachesSqliteTheDateFunctionsOfMysql;

    private int $productsAdded = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->teachSqliteTheDateFunctionsOfMysql();

        // MEASURED, not assumed: the product chart counts rows through the `Product` MODEL, whose global scopes eager-load translations and
        // reviews and whose locale comes from a business setting -- so a bare `products` table answers with "no such table:
        // business_settings". The catalog builder that the storefront visibility tests already use builds exactly that world, so it is reused
        // here rather than copied. The three money charts need none of it and keep their own two tables below.
        $this->buildCatalogTables();

        Schema::dropIfExists('orders');
        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->string('order_status')->default('delivered');
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->string('seller_is')->nullable();
            $table->string('payment_status')->default('paid');
            $table->decimal('order_amount', 24, 2)->default(0);
            $table->decimal('deliveryman_charge', 24, 2)->default(0);
            $table->string('delivery_type')->nullable();
            $table->string('shipping_responsibility')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->timestamps();
        });

        Schema::dropIfExists('order_transactions');
        Schema::create('order_transactions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->string('status')->default('disburse');
            $table->timestamps();
        });

    }

    protected function tearDown(): void
    {
        foreach (array_merge(['order_transactions', 'orders'], self::CATALOG_TABLES) as $table) {
            Schema::dropIfExists($table);
        }

        parent::tearDown();
    }

    /** The month filter: two sales of the same weekday, seven days apart, each kept on its own day. */
    public function test_the_order_chart_keeps_two_sales_of_the_same_weekday_on_their_own_days(): void
    {
        [$firstDay, $sameWeekdayLater] = $this->twoDaysOfThisMonthSharingAWeekday();

        $this->aDeliveredSale(on: $firstDay, amount: 100);
        $this->aDeliveredSale(on: $sameWeekdayLater, amount: 200);

        $this->assertSame(
            [$firstDay->day => 100.0, $sameWeekdayLater->day => 200.0],
            $this->orderChartFigures('this_month'),
        );
    }

    /** The week filter, whose seven groups are seven weekdays, keyed by name on both sides. */
    public function test_the_order_chart_reports_each_sale_against_its_weekday(): void
    {
        // Across a week's last midnight the write and the report query are in two different weeks, and the sale is outside the range.
        $this->freezeTime();

        $midweek = now()->startOfWeek()->addDays(2);

        $this->aDeliveredSale(on: $midweek, amount: 100);

        $this->assertSame([$midweek->format('l') => 100.0], $this->orderChartFigures('this_week'));
    }

    /** The day filter, whose single group cannot disagree with itself. */
    public function test_the_order_chart_reports_todays_sale_against_todays_weekday(): void
    {
        // Two `now()` calls with a write and a report query between them: across midnight they name two different days.
        $this->freezeTime();

        $this->aDeliveredSale(on: now(), amount: 100);

        $this->assertSame([now()->format('l') => 100.0], $this->orderChartFigures('today'));
    }

    /**
     * Two sales on the SAME day of one month, which is the case the month grouping could lose: `'%D'` put them in one group and
     * so does `YEAR/MONTH/DAY`, and the consumer assigns rather than adds, so the figure is the GROUP's sum either way. Written
     * down because an assigning consumer over a split group is exactly how this repair could have gone wrong.
     */
    public function test_two_sales_of_one_day_are_one_figure_and_not_the_last_of_them(): void
    {
        // Across a month's last midnight the fixture day and the month the report asks for are two different months.
        $this->freezeTime();

        $day = now()->startOfMonth()->setTime(9, 0);

        $this->aDeliveredSale(on: $day, amount: 100);
        $this->aDeliveredSale(on: $day->copy()->setTime(17, 0), amount: 25);

        $this->assertSame([$day->day => 125.0], $this->orderChartFigures('this_month'));
    }

    /** A sale that was never delivered is in no chart, which is the one condition the shared query adds. */
    public function test_an_undelivered_sale_is_in_no_figure(): void
    {
        DB::table('orders')->insert([
            'order_status' => 'pending',
            'order_amount' => 500,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertSame([], $this->orderChartFigures('today'));
    }

    /**
     * The year filter, which holds NONE of the three statements and is here as the control: it is the branch every report screen
     * opens on, it is already strict-conformant, and a repair of the other three must not touch what it answers.
     */
    public function test_the_year_filter_reports_the_month_each_sale_was_made_in(): void
    {
        // Same hazard a month wide: `format('M')` on either side of a month's last midnight names two months.
        $this->freezeTime();

        $this->aDeliveredSale(on: now(), amount: 100);

        $this->assertSame([now()->format('M') => 100.0], $this->orderChartFigures('this_year'));
    }


    /** The PRODUCT chart counts rows rather than summing money, and its month grouping has the same hazard. */
    public function test_the_product_chart_keeps_two_days_of_new_products_apart(): void
    {
        [$firstDay, $sameWeekdayLater] = $this->twoDaysOfThisMonthSharingAWeekday();

        $this->aProductAddedOn($firstDay);
        $this->aProductAddedOn($sameWeekdayLater);
        $this->aProductAddedOn($sameWeekdayLater);

        $this->assertSame(
            [$firstDay->day => 1.0, $sameWeekdayLater->day => 2.0],
            $this->chartFigures(app(ProductReportController::class)->all_product_chart_filter($this->ask('this_month')), 'total_product'),
        );
    }

    /** The product chart's week and today branches, keyed by weekday name on both sides. */
    public function test_the_product_chart_reports_each_day_against_its_weekday(): void
    {
        $this->pinTodayToTheFridayOfThisWeek();

        $midweek = now()->startOfWeek()->addDays(2);

        $this->aProductAddedOn($midweek);

        $this->assertSame(
            [$midweek->format('l') => 1.0],
            $this->chartFigures(app(ProductReportController::class)->all_product_chart_filter($this->ask('this_week')), 'total_product'),
        );
        $this->aProductAddedOn(now());
        $this->assertSame(
            [now()->format('l') => 1.0],
            $this->chartFigures(app(ProductReportController::class)->all_product_chart_filter($this->ask('today')), 'total_product'),
        );
    }

    /** The in-house TRANSACTION chart, which is the admin-side twin of the vendor chart already repaired. */
    public function test_the_transaction_chart_keeps_two_paid_days_apart(): void
    {
        [$firstDay, $sameWeekdayLater] = $this->twoDaysOfThisMonthSharingAWeekday();

        $this->aPaidSale(on: $firstDay, amount: 100);
        $this->aPaidSale(on: $sameWeekdayLater, amount: 200);

        $this->assertSame(
            [$firstDay->day => 100.0, $sameWeekdayLater->day => 200.0],
            $this->chartFigures(app(TransactionReportController::class)->order_transaction_chart_filter($this->ask('this_month')), 'order_amount'),
        );
    }

    /** The transaction chart's week and today branches. */
    public function test_the_transaction_chart_reports_each_payment_against_its_weekday(): void
    {
        $this->pinTodayToTheFridayOfThisWeek();

        $midweek = now()->startOfWeek()->addDays(2);

        $this->aPaidSale(on: $midweek, amount: 100);

        $this->assertSame(
            [$midweek->format('l') => 100.0],
            $this->chartFigures(app(TransactionReportController::class)->order_transaction_chart_filter($this->ask('this_week')), 'order_amount'),
        );
        $this->assertSame(
            [],
            $this->chartFigures(app(TransactionReportController::class)->order_transaction_chart_filter($this->ask('today')), 'order_amount'),
            'the midweek sale is not today unless today is that weekday, and this case exists to keep the two branches apart',
        );
    }

    /** The VENDOR PRODUCT SALE chart, the last of the four, which counts only a vendor's delivered sales. */
    public function test_the_vendor_sale_chart_keeps_two_days_apart_and_ignores_an_in_house_sale(): void
    {
        [$firstDay, $sameWeekdayLater] = $this->twoDaysOfThisMonthSharingAWeekday();

        $this->aVendorDeliveredSale(on: $firstDay, amount: 100);
        $this->aVendorDeliveredSale(on: $sameWeekdayLater, amount: 200);
        $this->aDeliveredSale(on: $firstDay, amount: 999);

        $this->assertSame(
            [$firstDay->day => 100.0, $sameWeekdayLater->day => 200.0],
            $this->chartFigures(app(VendorProductSaleReportController::class)->seller_report_chart_filter($this->ask('this_month')), 'order_amount'),
        );
    }

    /** The vendor sale chart's week and today branches. */
    public function test_the_vendor_sale_chart_reports_each_sale_against_its_weekday(): void
    {
        $this->pinTodayToTheFridayOfThisWeek();

        $midweek = now()->startOfWeek()->addDays(2);

        $this->aVendorDeliveredSale(on: $midweek, amount: 100);

        $this->assertSame(
            [$midweek->format('l') => 100.0],
            $this->chartFigures(app(VendorProductSaleReportController::class)->seller_report_chart_filter($this->ask('this_week')), 'order_amount'),
        );
        $this->aVendorDeliveredSale(on: now(), amount: 50);
        $this->assertSame(
            [now()->format('l') => 50.0],
            $this->chartFigures(app(VendorProductSaleReportController::class)->seller_report_chart_filter($this->ask('today')), 'order_amount'),
        );
    }

    /** A sale in the evening of the last day of a month, or of a year, is a sale of that month and of that year in all four charts. The reports read the clock of the server, so the days are those of today. */
    #[TestWith(['this_month'])]
    #[TestWith(['this_year'])]
    public function test_the_last_day_of_a_period_is_in_its_chart(string $dateFilter): void
    {
        $evening = ($dateFilter === 'this_month' ? now()->endOfMonth() : now()->endOfYear())->setTime(18, 30);
        $bucket = $dateFilter === 'this_month' ? $evening->day : 'Dec';
        $this->aVendorDeliveredSale(on: $evening, amount: 40);
        $this->aPaidSale(on: $evening, amount: 60);
        $this->aProductAddedOn($evening);
        $asked = $this->ask($dateFilter);

        $this->assertSame([$bucket => 100.0], $this->orderChartFigures($dateFilter));
        $this->assertSame([$bucket => 40.0], $this->chartFigures(app(VendorProductSaleReportController::class)->seller_report_chart_filter($asked), 'order_amount'));
        $this->assertSame([$bucket => 100.0], $this->chartFigures(app(TransactionReportController::class)->order_transaction_chart_filter($asked), 'order_amount'));
        $this->assertSame([1.0], array_values($this->chartFigures(app(ProductReportController::class)->all_product_chart_filter($asked), 'total_product')));
    }

    /** The bounds the two dashboards and the seller app ask the money records with; the week of a dashboard ends on a Saturday. */
    public function test_the_last_evening_is_inside_the_period_a_dashboard_asks_for(): void
    {
        $lastEvenings = ['yearEarn' => now()->endOfYear(), 'MonthEarn' => now()->endOfMonth(), 'WeekEarn' => now()->endOfWeek(Carbon::SATURDAY)];

        foreach ($lastEvenings as $dateFilter => $evening) {
            $bounds = app(DashboardService::class)->getDateTypeData(dateType: $dateFilter);

            $this->assertTrue($evening->setTime(18, 30)->between(Carbon::parse($bounds['from']), Carbon::parse($bounds['to'])), $dateFilter);
        }
    }

    /**
     * Pin the clock to the Friday of the week it is already in, so that TODAY is never the midweek day the cases above file a
     * fixture on.
     *
     * Three of those cases report a midweek fixture through the week filter and a `now()` fixture through the day filter, and then
     * check that the two land in different groups. That holds on six days of the week and collapses on the seventh: when today IS
     * the midweek day, the two fixtures are one group and the day filter counts both. It collapsed in CI on 2026-12-08 (run
     * 48115559158, job 147652499494) and all three failed by exactly one fixture -- `'Wednesday' => 2.0` for 1.0, `100.0` for an
     * empty day, `150.0` for 50.0. The engine was incidental: `config('app.timezone')` is Asia/Dhaka, so the job crossed into
     * Wednesday six hours before UTC did, and the jobs that had finished before 18:00 UTC were all green on the same commit.
     *
     * Friday because it is in the same week as the midweek day, behind nothing the week filter asks for, and two days clear of it.
     * Pinning rather than choosing a different fixture day: a fixture chosen from the clock would make the case mean something
     * different on Wednesdays, which is how this hid for a fortnight.
     */
    private function pinTodayToTheFridayOfThisWeek(): void
    {
        $this->travelTo(now()->startOfWeek()->addDays(4)->setTime(9, 0));
    }

    /**
     * Two days of the current month that fall on the same weekday, chosen so both exist in every month: the 1st and the 8th.
     *
     * @return array{0: \Illuminate\Support\Carbon, 1: \Illuminate\Support\Carbon}
     */
    private function twoDaysOfThisMonthSharingAWeekday(): array
    {
        $this->freezeTime();

        $first = now()->startOfMonth()->setTime(9, 0);
        $later = $first->copy()->addDays(7);

        $this->assertSame($first->format('l'), $later->format('l'), 'the two fixture days must share a weekday for this case to mean anything');

        return [$first, $later];
    }

    private function aDeliveredSale(\DateTimeInterface $on, float $amount): void
    {
        DB::table('orders')->insert([
            'order_status' => 'delivered',
            'seller_id' => 1,
            'seller_is' => 'admin',
            'order_amount' => $amount,
            'created_at' => $on,
            'updated_at' => $on,
        ]);
    }

    /**
     * The non-zero figures of the order chart for one date filter, as numbers: the two engines RENDER the same number
     * differently (SQLite's `sum()` gives `100`, MariaDB's `decimal(24,2)` gives `100.00`) and that is not what this file is
     * about. The figure and the bucket it landed in are still asserted exactly, which is the whole claim.
     *
     * @return array<array-key, float>
     */
    private function orderChartFigures(string $dateFilter): array
    {
        $chart = app(OrderReportController::class)->order_report_chart_filter(['date_type' => $dateFilter, 'from' => null, 'to' => null]);

        return array_map(
            static fn ($amount): float => (float) $amount,
            array_filter($chart['order_amount'], static fn ($amount): bool => (float) $amount !== 0.0),
        );
    }

    /** @return array<string, string|null> the request shape every one of these four dispatchers reads */
    private function ask(string $dateFilter): array
    {
        return ['date_type' => $dateFilter, 'from' => null, 'to' => null];
    }

    private function aProductAddedOn(\DateTimeInterface $on): void
    {
        $this->insertProduct(
            id: ++$this->productsAdded,
            name: 'Thing ' . $this->productsAdded,
            extra: ['created_at' => $on, 'updated_at' => $on],
        );
    }

    private function aPaidSale(\DateTimeInterface $on, float $amount): void
    {
        $id = DB::table('orders')->insertGetId([
            'order_status' => 'delivered',
            'payment_status' => 'paid',
            'seller_id' => 1,
            'seller_is' => 'admin',
            'order_amount' => $amount,
            'created_at' => $on,
            'updated_at' => $on,
        ]);

        DB::table('order_transactions')->insert(['order_id' => $id, 'status' => 'disburse', 'created_at' => $on, 'updated_at' => $on]);
    }

    private function aVendorDeliveredSale(\DateTimeInterface $on, float $amount): void
    {
        DB::table('orders')->insert([
            'order_status' => 'delivered',
            'payment_status' => 'paid',
            'seller_id' => 7,
            'seller_is' => 'seller',
            'order_amount' => $amount,
            'created_at' => $on,
            'updated_at' => $on,
        ]);
    }

    /**
     * One chart's non-zero figures out of whichever bucket it names.
     *
     * @param  array<string, array<array-key, mixed>>  $chart
     * @return array<array-key, float>
     */
    private function chartFigures(array $chart, string $bucket): array
    {
        return array_map(
            static fn ($amount): float => (float) $amount,
            array_filter($chart[$bucket], static fn ($amount): bool => (float) $amount !== 0.0),
        );
    }
}
