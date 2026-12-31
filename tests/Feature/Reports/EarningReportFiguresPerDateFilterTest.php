<?php

namespace Tests\Feature\Reports;

use App\Http\Controllers\Admin\ReportController;
use Illuminate\Http\Request;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\TeachesSqliteTheDateFunctionsOfMysql;
use Tests\TestCase;

/**
 * What the admin earning report's figures ARE, for each date filter, written down before anything is repaired.
 *
 * **THIS FILE EXISTS TO REMOVE THE REASON THE REPAIR HAS NOT HAPPENED.** `ReportsAStrictServerStillRefusesTest` counts thirty-three
 * statements that group by `DATE_FORMAT(created_at, '%D')` while selecting date parts the grouping does not name, and orders by
 * `created_at`, which no group names either -- error 1055 on a server with `ONLY_FULL_GROUP_BY`. Fifteen of them are in
 * `ReportController`, five each in `getEarningDataForToday`, `earningReportThisWeek` and `earningReportSameMonth`. That register gives
 * three reasons for counting rather than fixing them, and the first is that **nothing runs them**, so "a repair would be unproven code".
 * The second is that the figures are not obviously safe and each site needs its figure measured before and after.
 *
 * So this is the measurement, and the apparatus for it: `earningReportCommonFilter()` is called directly, once per date filter, and every
 * non-zero figure in all eight of its buckets is asserted. No session, no blade, no chart -- the eight buckets are what both the screen
 * and the Excel export are built from, so a repair that leaves these figures alone leaves the report alone.
 *
 * **THE FIXTURE IS BUILT TO CATCH THE HAZARD THE REGISTER NAMES.** It puts two delivered orders in the current month SEVEN DAYS APART, so
 * they fall on the same weekday with different amounts. A statement grouped by the day ordinal keeps them apart; one grouped by the weekday
 * name merges them. Measured here, so a repair that chooses the wrong one of those cannot pass.
 *
 * **WHAT A FIGURE FROM THIS ENGINE IS AND IS NOT.** SQLite has no `ONLY_FULL_GROUP_BY`, so it ANSWERS these statements rather than
 * refusing them -- which is exactly why they can be measured here at all. What the engine chooses freely is the value of a selected column
 * the grouping does not name; what it does not choose is the GROUPS, which the `GROUP BY` fixes. These figures are therefore the groups and
 * the sums, and those are what a repair must not move. {@see TeachesSqliteTheDateFunctionsOfMysql} says the same from the other side.
 */
class EarningReportFiguresPerDateFilterTest extends TestCase
{
    use TeachesSqliteTheDateFunctionsOfMysql;

    private const ADMIN_SOLD = 'admin';

    protected function setUp(): void
    {
        parent::setUp();

        $this->teachSqliteTheDateFunctionsOfMysql();

        Schema::dropIfExists('orders');
        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->string('order_status')->default('pending');
            $table->string('order_type')->default('default_type');
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->string('seller_is')->nullable();
            $table->unsignedBigInteger('delivery_man_id')->nullable();
            $table->decimal('order_amount', 24, 2)->default(0);
            $table->decimal('shipping_cost', 24, 2)->default(0);
            $table->decimal('extra_discount', 24, 2)->default(0);
            $table->decimal('discount_amount', 24, 2)->default(0);
            $table->decimal('admin_commission', 24, 2)->default(0);
            $table->decimal('total_tax_amount', 24, 2)->default(0);
            $table->decimal('refer_and_earn_discount', 24, 2)->default(0);
            $table->decimal('deliveryman_charge', 24, 2)->default(0);
            $table->string('shipping_responsibility')->nullable();
            $table->string('delivery_type')->nullable();
            $table->boolean('is_shipping_free')->default(0);
            $table->string('free_delivery_bearer')->nullable();
            $table->string('coupon_discount_bearer')->nullable();
            $table->string('discount_type')->nullable();
            $table->timestamps();
        });

        Schema::dropIfExists('order_transactions');
        Schema::create('order_transactions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->string('seller_is')->nullable();
            $table->string('status')->default('disburse');
            $table->decimal('tax', 24, 2)->default(0);
            $table->timestamps();
        });

        Schema::dropIfExists('refund_transactions');
        Schema::create('refund_transactions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('payer_id')->nullable();
            $table->string('paid_by')->nullable();
            $table->string('payment_status')->default('paid');
            $table->decimal('amount', 24, 2)->default(0);
            $table->timestamps();
        });

        Schema::dropIfExists('delivery_men');
        Schema::create('delivery_men', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seller_id')->default(0);
            $table->string('f_name')->nullable();
            $table->string('l_name')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        // The two COUNTS beside the report's money -- how many in-house products, how many approved stores. They are not figures a date
        // grouping can move, so this file never needed them; `getInhouseEarningFormattedData` runs them unconditionally, so a case that
        // reads the totals it returns does.
        Schema::dropIfExists('products');
        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->string('added_by')->nullable();
            $table->timestamps();
        });

        Schema::dropIfExists('sellers');
        Schema::create('sellers', function (Blueprint $table): void {
            $table->id();
            $table->string('status')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    protected function tearDown(): void
    {
        foreach (['sellers', 'products', 'delivery_men', 'refund_transactions', 'order_transactions', 'orders'] as $table) {
            Schema::dropIfExists($table);
        }

        parent::tearDown();
    }

    /**
     * The month filter, which is the one with something to lose: two orders seven days apart are the same weekday, and the figures below
     * keep them on their own days. A grouping by the weekday name would report 300 against one day and nothing against the other.
     */
    public function test_the_month_filter_keeps_two_orders_of_the_same_weekday_on_their_own_days(): void
    {
        [$firstDay, $sameWeekdayLater] = $this->twoDaysOfThisMonthSharingAWeekday();

        $this->anAdminSale(on: $firstDay, amount: 100, tax: 10);
        $this->anAdminSale(on: $sameWeekdayLater, amount: 200, tax: 20);
        $this->aVendorSale(on: $firstDay, commission: 1);
        $this->aVendorSale(on: $sameWeekdayLater, commission: 2);

        $this->assertSame([
            'earn_from_order' => [$firstDay->day => 90.0, $sameWeekdayLater->day => 180.0],
            'commission' => [$firstDay->day => 1.0, $sameWeekdayLater->day => 2.0],
            'total_tax' => [$firstDay->day => 10.0, $sameWeekdayLater->day => 20.0],
        ], $this->figuresOf('this_month', ['earn_from_order', 'commission', 'total_tax']));
    }

    /** The day filter, whose single group means the day ordinal and the weekday name cannot disagree. */
    public function test_the_day_filter_reports_todays_figures_against_todays_weekday(): void
    {
        $this->anAdminSale(on: now(), amount: 100, tax: 10);
        $this->aVendorSale(on: now(), commission: 1);

        $today = now()->format('l');

        $this->assertSame([
            'earn_from_order' => [$today => 90.0],
            'commission' => [$today => 1.0],
            'total_tax' => [$today => 10.0],
        ], $this->figuresOf('today', ['earn_from_order', 'commission', 'total_tax']));
    }

    /** The week filter, whose seven groups are seven distinct weekdays, so the ordinal and the name agree one for one here too. */
    public function test_the_week_filter_reports_each_days_figures_against_that_weekday(): void
    {
        // Across a week's last midnight the write and the report query are in two different weeks, and the sale is outside the range.
        $this->freezeTime();

        $midweek = now()->startOfWeek()->addDays(2);

        $this->anAdminSale(on: $midweek, amount: 100, tax: 10);
        $this->aVendorSale(on: $midweek, commission: 1);

        $this->assertSame([
            'earn_from_order' => [$midweek->format('l') => 90.0],
            'commission' => [$midweek->format('l') => 1.0],
            'total_tax' => [$midweek->format('l') => 10.0],
        ], $this->figuresOf('this_week', ['earn_from_order', 'commission', 'total_tax']));
    }

    /**
     * The year filter, which holds NONE of the fifteen statements and is here as the control: it is the branch every report screen opens
     * on, it is already strict-conformant, and a repair of the other three must not touch what it answers.
     */
    public function test_the_year_filter_reports_the_month_each_sale_was_made_in(): void
    {
        $this->anAdminSale(on: now(), amount: 100, tax: 10);
        $this->aVendorSale(on: now(), commission: 1);

        $thisMonth = now()->format('M');

        $this->assertSame([
            'earn_from_order' => [$thisMonth => 90.0],
            'commission' => [$thisMonth => 1.0],
            'total_tax' => [$thisMonth => 10.0],
        ], $this->figuresOf('this_year', ['earn_from_order', 'commission', 'total_tax']));
    }

    /**
     * The TOTALS line of the report, where the courier's pay and the shipping the shop charged for are two different sums of money.
     *
     * The report's own table has a column for each: `earn_from_shipping` is what the customer paid to have the order carried,
     * `deliveryman_incentive` is what the platform's courier was paid for carrying it. Nothing makes them equal -- the whole point of the
     * pair is the margin between them -- and the fixture below sets them 20 and 7 apart so a total that confuses one for the other cannot
     * read as right.
     *
     * Measured against the per-row column in the same assertion, because that column is built from the same bucket and is the thing the
     * Excel export prints: a total that disagrees with the column above it is wrong whichever of the two one trusts.
     */
    public function test_the_totals_line_tells_the_couriers_pay_apart_from_the_shipping_the_shop_charged(): void
    {
        $this->anInHouseSaleCarriedByThePlatformsOwnCourier(shippingCost: 20, deliverymanCharge: 7);

        $report = $this->theReportFor('today');
        $today = now()->format('l');

        $this->assertSame(20.0, (float) $report['formatted_data'][0]['earn_from_shipping'], 'the shop charged 20 to carry it');
        $this->assertSame(7.0, (float) $report['formatted_data'][0]['deliveryman_incentive'], 'and paid its courier 7 of that');
        $this->assertSame($today, $report['formatted_data'][0]['duration']);

        $this->assertSame(20.0, (float) $report['statistics']['total_shipping_earn'], 'the shipping total is the shipping column');
        $this->assertSame(
            7.0,
            (float) $report['statistics']['total_deliveryman_incentive'],
            'and the incentive total is the incentive column -- it was being added up out of the shipping one',
        );
    }

    /**
     * The table read over months and over years: the courier's pay stands in its own column and comes off the total of its row, as it does for a day. An order
     * whose customer was not charged for the carrying was carried all the same.
     *
     * @param array{0: string, 1: ?string, 2: ?string} $period
     */
    #[DataProvider('longPeriods')]
    public function test_the_couriers_pay_is_a_figure_of_its_own_over_a_longer_period(array $period): void
    {
        $this->travelTo(Carbon::parse(($period[0] === 'this_year' ? date('Y') : '2026') . '-06-15 12:00:00'));
        $this->anInHouseSaleCarriedByThePlatformsOwnCourier(shippingCost: 20, deliverymanCharge: 7);
        $this->anInHouseSaleCarriedByThePlatformsOwnCourier(shippingCost: 0, deliverymanCharge: 3);
        DB::table('orders')->where('shipping_cost', 0)->update(['is_shipping_free' => 1]);

        $controller = app(ReportController::class);
        $report = $controller->getInhouseEarningFormattedData(
            new Request(['date_type' => $period[0]]),
            $controller->earningReportCommonFilter(self::ADMIN_SOLD, ...$period),
        );
        $row = collect($report['formatted_data'])->sole(static fn (array $row): bool => (float) $row['in_house_earning'] !== 0.0);

        $this->assertSame([20.0, 10.0], [(float) $row['earn_from_shipping'], (float) $row['deliveryman_incentive']]);
        $this->assertSame(10.0, (float) $report['statistics']['total_deliveryman_incentive']);
        $this->assertSame((float) $row['in_house_earning'] + 20.0 - 10.0, (float) $row['total_earning'], 'the courier is paid out of what the row earned');
    }

    /** @return array<string, array{array{0: string, 1: ?string, 2: ?string}}> */
    public static function longPeriods(): array
    {
        return [
            'the year' => [['this_year', null, null]],
            'months of one year' => [['custom_date', '2026-03-01', '2026-08-31']],
            'two years' => [['custom_date', '2025-11-01', '2026-08-31']],
        ];
    }

    /** Both figures at zero still have to come out as zero, so the repair cannot be a constant. */
    public function test_a_sale_nobody_was_paid_to_carry_totals_nothing_on_either_line(): void
    {
        $this->anInHouseSaleCarriedByThePlatformsOwnCourier(shippingCost: 0, deliverymanCharge: 0);

        $report = $this->theReportFor('today');

        $this->assertSame(0.0, (float) $report['statistics']['total_shipping_earn']);
        $this->assertSame(0.0, (float) $report['statistics']['total_deliveryman_incentive']);
    }

    /**
     * One delivered in-house sale, carried by the PLATFORM's own courier -- which is what the incentive statement asks for: a courier whose
     * `seller_id` is 0, `self_delivery`, and the shop bearing the shipping.
     */
    private function anInHouseSaleCarriedByThePlatformsOwnCourier(float $shippingCost, float $deliverymanCharge): void
    {
        $courier = DB::table('delivery_men')->insertGetId([
            'seller_id' => 0,
            'f_name' => 'Platform',
            'l_name' => 'Courier',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('orders')->insert([
            'order_status' => 'delivered',
            'order_type' => 'default_type',
            'seller_id' => 0,
            'seller_is' => self::ADMIN_SOLD,
            'delivery_man_id' => $courier,
            'order_amount' => 100,
            'shipping_cost' => $shippingCost,
            'deliveryman_charge' => $deliverymanCharge,
            'delivery_type' => 'self_delivery',
            'shipping_responsibility' => 'inhouse_shipping',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * The report as the screen and the export are handed it: the eight buckets of one date filter, formatted into rows and totals.
     *
     * @return array{formatted_data: list<array<string, mixed>>, statistics: array<string, mixed>}
     */
    private function theReportFor(string $dateFilter): array
    {
        $controller = app(ReportController::class);

        return $controller->getInhouseEarningFormattedData(
            new Request(['date_type' => $dateFilter]),
            $controller->earningReportCommonFilter(self::ADMIN_SOLD, $dateFilter, null, null),
        );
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

    /** One delivered VENDOR sale, which is the only thing the commission statement counts. */
    private function aVendorSale(\DateTimeInterface $on, float $commission): void
    {
        DB::table('orders')->insert([
            'order_status' => 'delivered',
            'order_type' => 'default_type',
            'seller_id' => 11,
            'seller_is' => 'seller',
            'order_amount' => 50,
            'admin_commission' => $commission,
            'created_at' => $on,
            'updated_at' => $on,
        ]);
    }

    /** One delivered in-house sale, with the tax row it produced. Its `admin_commission` is deliberately not set: see {@see figuresOf}. */
    private function anAdminSale(\DateTimeInterface $on, float $amount, float $tax): void
    {
        DB::table('orders')->insert([
            'order_status' => 'delivered',
            'order_type' => 'default_type',
            'seller_id' => 0,
            'seller_is' => self::ADMIN_SOLD,
            'order_amount' => $amount,
            'total_tax_amount' => $tax,
            'created_at' => $on,
            'updated_at' => $on,
        ]);

        DB::table('order_transactions')->insert([
            'seller_id' => 0,
            'seller_is' => self::ADMIN_SOLD,
            'status' => 'disburse',
            'tax' => $tax,
            'created_at' => $on,
            'updated_at' => $on,
        ]);
    }

    /**
     * The non-zero figures of the named buckets, for one date filter. Zeroes are dropped because every bucket is pre-filled with a zero
     * for every day or month of the period, and what a repair could move is where the money LANDED.
     *
     * MEASURED, not assumed: the commission statement asks for `seller_is => 'seller'` whatever the report's own type is, so an in-house
     * sale contributes NOTHING to that bucket however large its `admin_commission` column. The platform's commission is what it takes from
     * VENDOR sales, so the fixture below makes both kinds of sale and this file's first reading of it -- that an admin sale's commission
     * would show up -- was wrong.
     *
     * @param  list<string>  $buckets
     * @return array<string, array<array-key, float>>
     */
    private function figuresOf(string $dateFilter, array $buckets): array
    {
        $filtered = app(ReportController::class)->earningReportCommonFilter(self::ADMIN_SOLD, $dateFilter, null, null);

        $figures = [];

        foreach ($buckets as $bucket) {
            $figures[$bucket] = array_map(
                static fn ($amount): float => (float) $amount,
                array_filter($filtered[$bucket], static fn ($amount): bool => (float) $amount !== 0.0),
            );
        }

        return $figures;
    }
}
