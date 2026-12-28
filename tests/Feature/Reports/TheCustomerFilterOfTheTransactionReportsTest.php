<?php

namespace Tests\Feature\Reports;

use App\Http\Controllers\Admin\TransactionReportController as AdminTransactionReport;
use App\Http\Controllers\Vendor\TransactionReportController as VendorTransactionReport;
use App\Models\Order;
use App\Models\Seller;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The customer picker of the two transaction reports answers for ONE customer: their own orders, never a guest's (A2-10).
 *
 * Both reports -- the operator's and the vendor's own -- let a customer be picked from a list of registered customers, and then filtered
 * by `where('customer_id', $customer_id)` in four queries each: the order COUNT, the payment PIE CHART's sums, the date-grouped CHART and
 * the transaction TABLE. A guest checkout files its order under an id taken from `guest_users`' own auto-increment counter, whose floor is
 * 1 exactly as the customers' is, so that integer names a registered customer AND a guest. Eight filters therefore answered for two
 * people at once: a vendor reading what one of their customers had spent was shown a stranger's money as well.
 *
 * Six of the eight are queries of `orders` and ask `Order::ownedByCustomer()`. The other two are queries of `order_transactions`, whose
 * own `customer_id` carries a guest's id just as readily and which has NO `is_guest` column, so they ask the question of the order each
 * transaction belongs to ({@see \App\Models\OrderTransaction::scopeOfTheCustomersOwnOrders()}).
 *
 * The figures here are deliberately far apart -- 100 against 500 -- so a sum that still carries the guest's order cannot be mistaken for
 * a rounding difference between the engines.
 */
class TheCustomerFilterOfTheTransactionReportsTest extends TestCase
{
    private const VENDOR = 31;

    /** One integer, two people: customer 7 of `users`, and the seventh guest of `guest_users`. */
    private const THE_CUSTOMER = 7;

    private const THEIR_OWN_MONEY = 100.0;

    private const THE_GUESTS_MONEY = 500.0;

    protected function setUp(): void
    {
        parent::setUp();

        // The fixtures are written here and the reports are asked for a calendar YEAR below; across one midnight of the year those are
        // two different years and the chart query reads none of these sales.
        $this->freezeTime();

        Schema::dropIfExists('orders');
        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->tinyInteger('is_guest')->default(0);
            $table->string('customer_type')->default('customer');
            $table->string('order_status')->default('delivered');
            $table->string('order_type')->default('default_type');
            $table->string('payment_status')->default('paid');
            $table->string('payment_method')->default('cash_on_delivery');
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->string('seller_is')->nullable();
            $table->decimal('order_amount', 24, 2)->default(0);
            $table->decimal('init_order_amount', 24, 2)->default(0);
            $table->decimal('deliveryman_charge', 24, 2)->default(0);
            $table->decimal('discount_amount', 24, 2)->default(0);
            $table->string('delivery_type')->nullable();
            $table->string('shipping_responsibility')->nullable();
            $table->timestamps();
        });

        Schema::dropIfExists('order_transactions');
        Schema::create('order_transactions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->string('seller_is')->nullable();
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

        $this->aSale(byAGuest: false, amount: self::THEIR_OWN_MONEY);
        $this->aSale(byAGuest: true, amount: self::THE_GUESTS_MONEY);
    }

    protected function tearDown(): void
    {
        foreach (['sellers', 'order_transactions', 'orders'] as $table) {
            Schema::dropIfExists($table);
        }

        parent::tearDown();
    }

    public function test_the_vendors_report_counts_sums_charts_and_lists_only_the_customers_own_orders(): void
    {
        $this->actingAs(Seller::findOrFail(self::VENDOR), 'seller');

        $this->assertSame(
            $this->whatTheCustomerSpentAndWhereItIsRead(),
            $this->theFourFiguresOf(app(VendorTransactionReport::class)),
        );
    }

    public function test_the_operators_report_counts_sums_charts_and_lists_only_the_customers_own_orders(): void
    {
        $this->assertSame(
            $this->whatTheCustomerSpentAndWhereItIsRead(),
            $this->theFourFiguresOf(app(AdminTransactionReport::class)),
        );
    }

    /**
     * The four readers of one panel, answered in one array so that ONE assertion exercises all four.
     *
     * Asserted together rather than one `assertSame` after another because a failing assertion ends the test: four in a row would prove
     * the first reader and leave the other three unmeasured, which is exactly how three of these eight filters could have been missed.
     *
     * Each figure is read the way the screen reads it -- the count and the chart rows as counts, the pie slice as a sum of
     * `init_order_amount`, the table as a count of `order_transactions` -- and the transaction table is the one that cannot ask the
     * question of its own table.
     *
     * @return array<string, float|int>
     */
    private function theFourFiguresOf(AdminTransactionReport|VendorTransactionReport $report): array
    {
        $request = $this->theReportAskedAboutThatCustomer();

        return [
            'the order count' => $report->order_transaction_count_query(Order::where(['seller_is' => 'seller']), $request)->count(),
            'the cash slice of the payment pie chart' => (float) $report
                ->order_transaction_piechart_query($request, Order::whereIn('payment_method', ['cash', 'cash_on_delivery']))
                ->sum('init_order_amount'),
            // The shop's page draws its days from its settlements, asked without the words of the search box.
            'the rows the date-grouped chart figures are summed from' => $report instanceof VendorTransactionReport
                ? $report->order_transaction_table_data_filter([...$request, 'search' => null])->count()
                : $report->order_transaction_date_common_query($request, now()->startOfYear(), now()->endOfYear())->count(),
            'the transaction table, a query of order_transactions' => $report->order_transaction_table_data_filter($request)->count(),
        ];
    }

    /** @return array<string, float|int> what each of the four must answer for the picked customer: their own order, and only it */
    private function whatTheCustomerSpentAndWhereItIsRead(): array
    {
        return [
            'the order count' => 1,
            'the cash slice of the payment pie chart' => self::THEIR_OWN_MONEY,
            'the rows the date-grouped chart figures are summed from' => 1,
            'the transaction table, a query of order_transactions' => 1,
        ];
    }

    /**
     * With no customer picked the reports are not narrowed at all, which is what the screens do today and what the filter is for.
     *
     * Both orders are counted and both sums are added, guest included: a report of the whole shop is a report of everything sold, and
     * nothing in this change touches that.
     */
    public function test_with_no_customer_picked_the_reports_count_every_sale_as_before(): void
    {
        $this->actingAs(Seller::findOrFail(self::VENDOR), 'seller');
        $report = app(VendorTransactionReport::class);
        $request = ['customer_id' => 'all', 'status' => 'all', 'date_type' => 'this_year', 'from' => null, 'to' => null, 'search' => null];

        $this->assertSame(2, $report->order_transaction_count_query(Order::where(['seller_is' => 'seller']), $request)->count());
        $this->assertSame(
            self::THEIR_OWN_MONEY + self::THE_GUESTS_MONEY,
            (float) $report->order_transaction_piechart_query($request, Order::whereIn('payment_method', ['cash', 'cash_on_delivery']))
                ->sum('init_order_amount'),
        );
        $this->assertSame(2, $report->order_transaction_table_data_filter($request)->count());
    }

    /** @return array<string, mixed> the report's own request, as its screens build it when a customer has been picked */
    private function theReportAskedAboutThatCustomer(): array
    {
        return [
            'customer_id' => self::THE_CUSTOMER,
            'seller_id' => 'all',
            'status' => 'all',
            'date_type' => 'this_year',
            'from' => null,
            'to' => null,
            'search' => null,
        ];
    }

    /** One delivered, paid sale of this vendor with its disbursed transaction row, placed either by the customer or by the guest. */
    private function aSale(bool $byAGuest, float $amount): void
    {
        $orderId = DB::table('orders')->insertGetId([
            'customer_id' => self::THE_CUSTOMER,
            'is_guest' => $byAGuest ? 1 : 0,
            'seller_id' => self::VENDOR,
            'seller_is' => 'seller',
            'order_amount' => $amount,
            'init_order_amount' => $amount,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('order_transactions')->insert([
            'order_id' => $orderId,
            // The transaction carries the same integer the order does, which is why its own column cannot answer the question.
            'customer_id' => self::THE_CUSTOMER,
            'seller_id' => self::VENDOR,
            'seller_is' => 'seller',
            'status' => 'disburse',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
