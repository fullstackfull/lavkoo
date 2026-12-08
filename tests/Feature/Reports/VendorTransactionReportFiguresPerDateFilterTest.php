<?php

namespace Tests\Feature\Reports;

use App\Http\Controllers\Vendor\TransactionReportController;
use App\Models\Seller;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\TeachesSqliteTheDateFunctionsOfMysql;
use Tests\TestCase;

/**
 * What a VENDOR's two transaction charts answer, for each date filter, written down before anything is repaired.
 *
 * The companion of {@see EarningReportFiguresPerDateFilterTest}, for the six statements of
 * `Vendor/TransactionReportController` that `ReportsAStrictServerStillRefusesTest` counts: they group by
 * `DATE_FORMAT(created_at, '%D')` while selecting date parts the grouping does not name, and sort by `created_at`, which no group
 * names -- error 1055 on a server with `ONLY_FULL_GROUP_BY`. Three are in the ORDER chart
 * (`order_transaction_same_month`, `order_transaction_this_week`, `getOrderTransactionForToday`) and three in the EXPENSE chart
 * (the same three shapes). This is a SELLER-facing screen, which is why these six come before the admin panel's remaining twelve.
 *
 * **WHY THE MERGING IS ONE FOR ONE HERE TOO, WHICH IS A CORRECTION.** `coverage-gaps.md` predicted that the eighteen outside
 * `Admin/ReportController` would be the harder half, "where a range can span a month and the day ordinal stops being unique". For
 * these six that is FALSE, and the dispatchers are why: `order_transaction_chart_filter` and `expense_transaction_chart_filter`
 * send a range to the month method only when `$from_year == $to_year` AND `$from_month == $to_month`; a wider range goes to
 * `*_same_year` or `*_different_year` instead, and `this_month` is built as `date('Y-m-01')` to `date('Y-m-t')`. So the month
 * branch never sees two months, the day ordinal is unique inside what it reads, and `YEAR/MONTH/DAY` groups exactly as `'%D'` did.
 *
 * **ONE REAL DIFFERENCE FROM THE ADMIN REPORT, MEASURED RATHER THAN ASSUMED.** These consumers ASSIGN where the admin's
 * accumulate: `$order_amount[$inc] = $match['order_amount']` against `$earnFromOrder[$inc] += ...`. So if a grouping ever split
 * one of the admin's buckets the figures would still add up, and here the last matching row would simply win. That makes the
 * single-month guarantee above load-bearing rather than incidental, and it is why it was checked at the dispatcher instead of
 * being taken from the method's name.
 *
 * The week and today statements select the weekday NAME and their consumers compare against the weekday NAME
 * (`$match['day'] == $day_name[$inc]`), so `'%W'` is the grouping those two already describe.
 */
class VendorTransactionReportFiguresPerDateFilterTest extends TestCase
{
    use TeachesSqliteTheDateFunctionsOfMysql;

    private const VENDOR = 31;

    protected function setUp(): void
    {
        parent::setUp();

        $this->teachSqliteTheDateFunctionsOfMysql();

        Schema::dropIfExists('orders');
        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->string('order_status')->default('delivered');
            $table->string('order_type')->default('default_type');
            $table->string('payment_status')->default('paid');
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->string('seller_is')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->decimal('order_amount', 24, 2)->default(0);
            $table->decimal('deliveryman_charge', 24, 2)->default(0);
            $table->decimal('discount_amount', 24, 2)->default(0);
            $table->decimal('extra_discount', 24, 2)->default(0);
            $table->string('extra_discount_type')->nullable();
            $table->string('coupon_code')->nullable();
            $table->string('coupon_discount_bearer')->nullable();
            $table->string('free_delivery_bearer')->nullable();
            $table->string('delivery_type')->nullable();
            $table->string('shipping_responsibility')->nullable();
            $table->timestamps();
        });

        Schema::dropIfExists('order_transactions');
        Schema::create('order_transactions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->string('status')->default('disburse');
            $table->timestamps();
        });

        Schema::dropIfExists('sellers');
        Schema::create('sellers', function (Blueprint $table): void {
            $table->id();
            $table->string('f_name')->nullable();
            $table->string('l_name')->nullable();
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->string('status')->default('approved');
            $table->timestamps();
            $table->softDeletes();
        });

        DB::table('sellers')->insert(['id' => self::VENDOR, 'f_name' => 'Vendor', 'l_name' => 'One']);

        $this->actingAs(Seller::findOrFail(self::VENDOR), 'seller');
    }

    protected function tearDown(): void
    {
        foreach (['sellers', 'order_transactions', 'orders'] as $table) {
            Schema::dropIfExists($table);
        }

        parent::tearDown();
    }

    /** The month filter of the ORDER chart: two sales of the same weekday, seven days apart, each kept on its own day. */
    public function test_the_order_chart_keeps_two_sales_of_the_same_weekday_on_their_own_days(): void
    {
        [$firstDay, $sameWeekdayLater] = $this->twoDaysOfThisMonthSharingAWeekday();

        $this->aVendorSale(on: $firstDay, amount: 100);
        $this->aVendorSale(on: $sameWeekdayLater, amount: 200);

        $this->assertSame(
            [$firstDay->day => 100.0, $sameWeekdayLater->day => 200.0],
            $this->orderChartFigures('this_month'),
        );
    }

    /** The week filter of the ORDER chart, whose seven groups are seven weekdays, keyed by name on both sides. */
    public function test_the_order_chart_reports_each_sale_against_its_weekday(): void
    {
        // Across a week's last midnight the write and the report query are in two different weeks, and the sale is outside the range.
        $this->freezeTime();

        $midweek = now()->startOfWeek()->addDays(2);

        $this->aVendorSale(on: $midweek, amount: 100);

        $this->assertSame([$midweek->format('l') => 100.0], $this->orderChartFigures('this_week'));
    }

    /** The day filter of the ORDER chart, whose single group cannot disagree with itself. */
    public function test_the_order_chart_reports_todays_sale_against_todays_weekday(): void
    {
        // Two `now()` calls with a write and a report query between them: across midnight they name two different days.
        $this->freezeTime();

        $this->aVendorSale(on: now(), amount: 100);

        $this->assertSame([now()->format('l') => 100.0], $this->orderChartFigures('today'));
    }

    /** The month filter of the EXPENSE chart: the seller's own coupon and free-shipping cost, per day. */
    public function test_the_expense_chart_keeps_two_days_of_seller_borne_discount_apart(): void
    {
        [$firstDay, $sameWeekdayLater] = $this->twoDaysOfThisMonthSharingAWeekday();

        $this->aSellerBorneDiscount(on: $firstDay, discount: 10);
        $this->aSellerBorneDiscount(on: $sameWeekdayLater, discount: 20);

        $this->assertSame(
            [$firstDay->day => 10.0, $sameWeekdayLater->day => 20.0],
            $this->expenseChartFigures('this_month'),
        );
    }

    /** The week filter of the EXPENSE chart. */
    public function test_the_expense_chart_reports_each_discount_against_its_weekday(): void
    {
        // Across a week's last midnight the write and the report query are in two different weeks, and the sale is outside the range.
        $this->freezeTime();

        $midweek = now()->startOfWeek()->addDays(2);

        $this->aSellerBorneDiscount(on: $midweek, discount: 10);

        $this->assertSame([$midweek->format('l') => 10.0], $this->expenseChartFigures('this_week'));
    }

    /** The day filter of the EXPENSE chart. */
    public function test_the_expense_chart_reports_todays_discount_against_todays_weekday(): void
    {
        $this->freezeTime();

        $this->aSellerBorneDiscount(on: now(), discount: 10);

        $this->assertSame([now()->format('l') => 10.0], $this->expenseChartFigures('today'));
    }

    /**
     * The year filter of both charts, which holds NONE of the six statements and is here as the control: it is the branch every
     * report screen opens on, it is already strict-conformant, and a repair of the other three must not touch what it answers.
     */
    public function test_the_year_filter_of_both_charts_reports_the_month_each_sale_was_made_in(): void
    {
        $this->aVendorSale(on: now(), amount: 100);
        $this->aSellerBorneDiscount(on: now(), discount: 10);

        $thisMonth = now()->format('M');

        $this->assertSame([$thisMonth => 100.0], $this->orderChartFigures('this_year'));
        $this->assertSame([$thisMonth => 10.0], $this->expenseChartFigures('this_year'));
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

    /** One delivered, paid sale of this vendor, with the disbursed transaction row both charts ask for. */
    private function aVendorSale(\DateTimeInterface $on, float $amount): void
    {
        $id = DB::table('orders')->insertGetId([
            'order_status' => 'delivered',
            'order_type' => 'default_type',
            'payment_status' => 'paid',
            'seller_id' => self::VENDOR,
            'seller_is' => 'seller',
            'order_amount' => $amount,
            'created_at' => $on,
            'updated_at' => $on,
        ]);

        DB::table('order_transactions')->insert(['order_id' => $id, 'status' => 'disburse', 'created_at' => $on, 'updated_at' => $on]);
    }

    /** One sale whose coupon the SELLER bore, which is what the expense chart counts. */
    private function aSellerBorneDiscount(\DateTimeInterface $on, float $discount): void
    {
        $id = DB::table('orders')->insertGetId([
            'order_status' => 'delivered',
            'order_type' => 'default_type',
            'payment_status' => 'paid',
            'seller_id' => self::VENDOR,
            'seller_is' => 'seller',
            'coupon_code' => 'SAVE10',
            'coupon_discount_bearer' => 'seller',
            'discount_amount' => $discount,
            'created_at' => $on,
            'updated_at' => $on,
        ]);

        DB::table('order_transactions')->insert(['order_id' => $id, 'status' => 'disburse', 'created_at' => $on, 'updated_at' => $on]);
    }

    /**
     * The non-zero figures of the order chart for one date filter. Zeroes are dropped because every bucket is pre-filled with a
     * zero for every day or month of the period, and what a repair could move is where the money LANDED.
     *
     * @return array<array-key, float>
     */
    private function orderChartFigures(string $dateFilter): array
    {
        $chart = app(TransactionReportController::class)->order_transaction_chart_filter(['date_type' => $dateFilter, 'from' => null, 'to' => null]);

        return $this->withoutZeroes($chart['order_amount']);
    }

    /** @return array<array-key, float> */
    private function expenseChartFigures(string $dateFilter): array
    {
        $chart = app(TransactionReportController::class)->expense_transaction_chart_filter(['date_type' => $dateFilter, 'from' => null, 'to' => null]);

        return $this->withoutZeroes($chart['discount_amount']);
    }

    /**
     * The figures as numbers, because the two engines RENDER the same number differently and that is not what this file is about:
     * SQLite's `sum()` hands back `100` where MariaDB's `decimal(24,2)` hands back `100.00`. Measured, not assumed -- the first
     * run of this file asserted the strings and all seven cases failed on that difference alone, with every figure and every
     * bucket already correct. What is still asserted exactly is the figure and the bucket it landed in, which is the whole claim:
     * a wrong sum, a merged pair of days or a figure against the wrong weekday all still fail.
     *
     * @param  array<array-key, mixed>  $bucket
     * @return array<array-key, float>
     */
    private function withoutZeroes(array $bucket): array
    {
        return array_map(
            static fn ($amount): float => (float) $amount,
            array_filter($bucket, static fn ($amount): bool => (float) $amount !== 0.0),
        );
    }
}
