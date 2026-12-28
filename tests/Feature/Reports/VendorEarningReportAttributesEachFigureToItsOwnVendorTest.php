<?php

namespace Tests\Feature\Reports;

use App\Http\Controllers\Admin\ReportController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\CountsQueries;
use Tests\TestCase;

/**
 * Every figure of the vendor earning report belongs to the vendor it is printed against.
 *
 * **ONE COLUMN OF THE EIGHT DID NOT, AND THIS IS THE MEASUREMENT OF IT.** `ReportController::seller_earning_query_table()` builds eight
 * tables, each keyed by the id of the vendor whose money it is. Seven key on the row they are reading. The shipping one keys on
 * `$sellerId` -- a variable bound ONLY inside the FIRST loop of the method, over a different query, and never rebound in the shipping
 * loop -- so every vendor's shipping earnings were added to whichever vendor happened to come last out of that first query, and every
 * other vendor was shown nothing. MEASURED, before the fix: two vendors earning 10 and 20 of shipping were reported as one vendor
 * earning 30.
 *
 * **WHAT IT IS NOT, checked rather than assumed:** it is never an undefined variable. The shipping statement asks for
 * `order_type = default_type` on top of the first statement's conditions, so its rows are a SUBSET of the first statement's, and
 * `$sellerId` is therefore always set by the time this loop can run. The figure is attributed to a real vendor -- just not the one who
 * earned it -- which is why nothing has ever raised a warning about it.
 *
 * Which vendor receives everyone's earnings is an artefact of `orderBy('created_at', 'desc')` on an unrelated query: it is the OLDEST
 * delivered vendor order of the period. It is money attributed to the wrong vendor in an administrator's financial report, on today's
 * single-market platform as much as on a six-market one, so it is measured here before the currency work on this method touches it.
 */
class VendorEarningReportAttributesEachFigureToItsOwnVendorTest extends TestCase
{
    use CountsQueries;

    private const FIRST_VENDOR = 11;

    private const SECOND_VENDOR = 22;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('orders');
        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->string('order_status')->default('pending');
            $table->string('order_type')->default('default_type');
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->string('seller_is')->nullable();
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

        Schema::dropIfExists('sellers');
        Schema::create('sellers', function (Blueprint $table): void {
            $table->id();
            $table->string('f_name')->nullable();
            $table->string('l_name')->nullable();
            $table->string('status')->default('approved');
            $table->timestamps();
            $table->softDeletes();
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

        DB::table('sellers')->insert([
            ['id' => self::FIRST_VENDOR, 'f_name' => 'First', 'l_name' => 'Vendor', 'status' => 'approved'],
            ['id' => self::SECOND_VENDOR, 'f_name' => 'Second', 'l_name' => 'Vendor', 'status' => 'approved'],
        ]);
    }

    protected function tearDown(): void
    {
        foreach (['refund_transactions', 'order_transactions', 'sellers', 'orders'] as $table) {
            Schema::dropIfExists($table);
        }

        parent::tearDown();
    }

    public function test_each_vendors_shipping_earnings_are_printed_against_that_vendor(): void
    {
        $this->aDeliveredVendorOrderThatEarnedShipping(vendor: self::FIRST_VENDOR, shipping: 10, at: '-3 days');
        $this->aDeliveredVendorOrderThatEarnedShipping(vendor: self::SECOND_VENDOR, shipping: 20, at: '-1 day');

        $shipping = $this->theVendorEarningTables()['shipping_earn_table'];

        $this->assertSame(
            [self::FIRST_VENDOR => 10.0, self::SECOND_VENDOR => 20.0],
            $this->amountPerVendorIn($shipping),
            'the shipping earnings of both vendors are added to one of them: the shipping loop keys on a variable the FIRST loop of the '
                . 'method left behind instead of on the order it is reading',
        );
    }

    /**
     * The other branch of the same `if`: a vendor who bore free shipping earns `extra_discount` instead of `shipping_cost`, and that
     * figure was added under the same wrong key. A case of its own because one fix has to put both branches right, and because a vendor
     * earning nothing from shipping must not acquire a figure from a vendor who did.
     */
    public function test_shipping_a_vendor_gave_away_is_earned_by_that_vendor_and_not_by_another(): void
    {
        $this->aDeliveredVendorOrderThatEarnedShipping(vendor: self::FIRST_VENDOR, shipping: 0, at: '-3 days', freeShipping: 7.5);
        $this->aDeliveredVendorOrderThatEarnedShipping(vendor: self::SECOND_VENDOR, shipping: 20, at: '-1 day');

        $shipping = $this->theVendorEarningTables()['shipping_earn_table'];

        $this->assertSame(
            [self::FIRST_VENDOR => 7.5, self::SECOND_VENDOR => 20.0],
            $this->amountPerVendorIn($shipping),
            'the free-shipping branch keys on the same stale variable, so one vendor is credited with 27.5 and the other with nothing',
        );
    }

    /**
     * All eight columns of one vendor's row, from a single order and its two money rows, measured before the per-currency work goes
     * anywhere near this method. Seven of the eight have no other test in this tree, and the formula that combines them lives in a
     * commented-out line's shadow (`getEarnFormOrderAmount` still carries `// $amount -= $order['admin_commission'];`), so what the
     * report prints today is worth writing down in figures before it is rearranged.
     *
     * The order: 100 sold, 15 of it tax, 10 of shipping the vendor bore, 5 of commission, 3 of courier charge on the vendor's own
     * delivery, and a 4 coupon the vendor paid for. Its two money rows: 15 of tax disbursed and 6 refunded by the vendor.
     */
    public function test_one_vendors_eight_columns_are_the_figures_this_report_has_always_printed(): void
    {
        $this->aVendorOrderExercisingEveryColumn(vendor: self::FIRST_VENDOR);

        $row = $this->theOneRowOf($this->vendorEarningRows());

        $this->assertSame([
            'earn_from_order' => 79.0,        // 100 + 0 refer-and-earn - 15 tax - 10 shipping, + 4 for the coupon the vendor bore
            'earn_from_shipping' => 10.0,     // the shipping it was not free of
            'deliveryman_incentive' => 3.0,   // its own delivery, its own courier charge
            'commission_given' => 5.0,
            'discount_given' => 4.0,          // the same coupon, counted again as what the vendor gave away
            'tax_collected' => 15.0,
            'refund_given' => 6.0,
            'total_earning' => 86.0,          // 79 + 10 + 15 - 4 - 6 - 5 - 3
        ], [
            'earn_from_order' => (float) $row['earn_from_order'],
            'earn_from_shipping' => (float) $row['earn_from_shipping'],
            'deliveryman_incentive' => (float) $row['deliveryman_incentive'],
            'commission_given' => (float) $row['commission_given'],
            'discount_given' => (float) $row['discount_given'],
            'tax_collected' => (float) $row['tax_collected'],
            'refund_given' => (float) $row['refund_given'],
            'total_earning' => (float) $row['total_earning'],
        ]);

        $this->assertSame(self::FIRST_VENDOR, (int) $row['vendor_id']);
        $this->assertSame('First Vendor', $row['vendor_info']);
    }

    /**
     * A vendor whose only row in a period is a refund it paid. That is money, it belongs in this report, and the report HAS the vendor:
     * the back-fill loop that adds the row looks the seller up by id a few lines earlier and stores its name.
     *
     * It then stores the row WITHOUT `seller_id`, and both surfaces read that absence rather than the name beside it:
     *
     *  - the export's `vendor_info` is `isset($seller_earn['seller_id']) && isset($seller_earn['name']) ? ... : 'vendor_not_found'`,
     *    so the download names a vendor it knows as not found;
     *  - the screen's `@if($seller_earn['vendor_id'])` is false, so the page drops the row entirely -- while the badge above the table
     *    prints `count($seller_earn_table)` and still counts it, so the heading and the table disagree.
     *
     * The period here has an order so the refund statement's `whereHas('order')` is satisfied, and that order is NOT delivered, so the
     * method's first loop runs zero times and the only row in any of the eight tables is the refund.
     */
    public function test_a_vendor_whose_only_row_is_a_refund_is_named_and_counted(): void
    {
        $this->aRefundTheVendorPaidOnAnUndeliveredOrder(vendor: self::FIRST_VENDOR, amount: 6);

        $row = $this->theOneRowOf($this->vendorEarningRows());

        $this->assertSame(6.0, (float) $row['refund_given'], 'the refund did not reach the report at all');
        $this->assertSame(self::FIRST_VENDOR, (int) $row['vendor_id'], 'the row the screen prints is dropped by `@if($seller_earn[\'vendor_id\'])`');
        $this->assertSame('First Vendor', $row['vendor_info'], 'the export names a vendor whose name the back-fill loop had in hand');
    }

    /**
     * What the defect did NOT touch, so that no later change to this column quietly moves it. Because the shipping statement's rows are
     * a subset of the first statement's, the stale key was always a vendor the report already had a row for -- so the platform's grand
     * total of shipping earnings was correct all along, and it was only the split between vendors that was wrong. The fix redistributes
     * that total; it must not change it.
     */
    public function test_the_platforms_total_shipping_earnings_are_the_same_figure_split_correctly(): void
    {
        $this->aDeliveredVendorOrderThatEarnedShipping(vendor: self::FIRST_VENDOR, shipping: 10, at: '-3 days');
        $this->aDeliveredVendorOrderThatEarnedShipping(vendor: self::SECOND_VENDOR, shipping: 20, at: '-1 day');

        $rows = app(ReportController::class)
            ->getSellerEarningFormattedData($this->theVendorEarningTables())['sellerEarnFormattedData'];

        $printed = collect($rows)
            ->sortBy('vendor_id')
            ->mapWithKeys(static fn (array $row): array => [$row['vendor_id'] => (float) $row['earn_from_shipping']])
            ->all();

        $this->assertSame(
            [self::FIRST_VENDOR => 10.0, self::SECOND_VENDOR => 20.0],
            $printed,
            'the column the report actually prints still carries the wrong vendor',
        );
        $this->assertSame(30.0, array_sum($printed), 'the fix changed the platform total instead of only its split between vendors');
    }

    /**
     * Which figure belongs to which vendor, which is the whole of the claim here. The ORDER the vendors come out in is decided by
     * `orderBy('created_at', 'desc')` on an unrelated statement -- the vendor of the newest earning order first -- and these cases
     * establish nothing about it, so it is sorted away rather than asserted. A wrong figure, a missing vendor, or two vendors' money
     * on one key, all still fail.
     *
     * @param  array<int, array{name: string, amount: float|int}>  $table
     * @return array<int, float>
     */
    private function amountPerVendorIn(array $table): array
    {
        $amounts = array_map(static fn (array $row): float => (float) $row['amount'], $table);
        ksort($amounts);

        return $amounts;
    }

    /**
     * One order carrying a figure for every column at once, so that a change which moves one column cannot hide behind the others.
     * `whereHas('order')` on the refund statement is why the refund row names this order rather than an invented id.
     */
    private function aVendorOrderExercisingEveryColumn(int $vendor): void
    {
        $orderId = DB::table('orders')->insertGetId([
            'order_status' => 'delivered',
            'order_type' => 'default_type',
            'seller_id' => $vendor,
            'seller_is' => 'seller',
            'order_amount' => 100,
            'total_tax_amount' => 15,
            'shipping_cost' => 10,
            'admin_commission' => 5,
            'deliveryman_charge' => 3,
            'delivery_type' => 'self_delivery',
            'shipping_responsibility' => 'sellerwise_shipping',
            'is_shipping_free' => 0,
            'discount_type' => 'coupon_discount',
            'coupon_discount_bearer' => 'seller',
            'discount_amount' => 4,
            'created_at' => now()->subDay(),
            'updated_at' => now()->subDay(),
        ]);

        DB::table('order_transactions')->insert([
            'seller_id' => $vendor,
            'seller_is' => 'seller',
            'status' => 'disburse',
            'tax' => 15,
            'created_at' => now()->subDay(),
            'updated_at' => now()->subDay(),
        ]);

        DB::table('refund_transactions')->insert([
            'order_id' => $orderId,
            'payer_id' => $vendor,
            'paid_by' => 'seller',
            'payment_status' => 'paid',
            'amount' => 6,
            'created_at' => now()->subDay(),
            'updated_at' => now()->subDay(),
        ]);
    }

    /**
     * A refund this vendor paid, on an order that exists but was never delivered: the refund statement's `whereHas('order')` is
     * satisfied while the statement that builds the vendor's own row finds nothing, which is the only way to reach the back-fill.
     */
    private function aRefundTheVendorPaidOnAnUndeliveredOrder(int $vendor, float $amount): void
    {
        $orderId = DB::table('orders')->insertGetId([
            'order_status' => 'pending',
            'order_type' => 'default_type',
            'seller_id' => $vendor,
            'seller_is' => 'seller',
            'order_amount' => 100,
            'created_at' => now()->subDay(),
            'updated_at' => now()->subDay(),
        ]);

        DB::table('refund_transactions')->insert([
            'order_id' => $orderId,
            'payer_id' => $vendor,
            'paid_by' => 'seller',
            'payment_status' => 'paid',
            'amount' => $amount,
            'created_at' => now()->subDay(),
            'updated_at' => now()->subDay(),
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function vendorEarningRows(): array
    {
        return app(ReportController::class)
            ->getSellerEarningFormattedData($this->theVendorEarningTables())['sellerEarnFormattedData'];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private function theOneRowOf(array $rows): array
    {
        $this->assertCount(1, $rows, 'the report printed more rows than the one vendor this case created');

        return $rows[0];
    }

    private function aDeliveredVendorOrderThatEarnedShipping(int $vendor, float $shipping, string $at, float $freeShipping = 0): void
    {
        DB::table('orders')->insert([
            'order_status' => 'delivered',
            'order_type' => 'default_type',
            'seller_id' => $vendor,
            'seller_is' => 'seller',
            'order_amount' => 100,
            'shipping_cost' => $shipping,
            'extra_discount' => $freeShipping,
            'shipping_responsibility' => 'sellerwise_shipping',
            'is_shipping_free' => $freeShipping > 0 ? 1 : 0,
            'free_delivery_bearer' => $freeShipping > 0 ? 'seller' : null,
            'created_at' => now()->modify($at),
            'updated_at' => now()->modify($at),
        ]);
    }

    /** @return array<string, array<int|string, array<string, mixed>>> */
    public function test_the_report_asks_no_more_for_many_vendors_than_for_two(): void
    {
        foreach ([self::FIRST_VENDOR, self::SECOND_VENDOR] as $vendor) {
            $this->aVendorOrderExercisingEveryColumn(vendor: $vendor);
        }
        $this->theVendorEarningTables();
        $ofTwo = $this->queriesOf(fn (): array => $this->theVendorEarningTables());

        foreach (range(31, 42) as $vendor) {
            DB::table('sellers')->insert(['id' => $vendor, 'f_name' => 'Vendor', 'l_name' => (string) $vendor, 'status' => 'approved']);
            $this->aVendorOrderExercisingEveryColumn(vendor: $vendor);
        }

        $this->assertSame($ofTwo, $this->queriesOf(fn (): array => $this->theVendorEarningTables()));
        $this->assertCount(14, $this->vendorEarningRows());
    }

    private function theVendorEarningTables(): array
    {
        return app(ReportController::class)->seller_earning_query_table(
            now()->subMonth()->toDateTimeString(),
            now()->addDay()->toDateTimeString(),
        );
    }
}
