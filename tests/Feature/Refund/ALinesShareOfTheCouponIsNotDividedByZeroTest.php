<?php

namespace Tests\Feature\Refund;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Address\ApiAddressTestCase;

/**
 * What share of the order's coupon a single line carries is worked out as
 * `(order.discount_amount x line subtotal) / SUM(qty x price + tax - discount)`.
 *
 * That divisor is zero for an order whose lines are fully discounted -- a free item, or a line whose own discount equals its
 * price. The coupon on such an order is not refused: `OrderManager::getTotalCouponAmount()` turns a coupon away only when
 * `min_purchase > eligible total`, so a coupon whose `min_purchase` is 0 applies to a cart that totals 0 and writes
 * `orders.discount_amount`. The order is then stored with a discount and a line total of zero, and every reader that
 * divides by that total raises `DivisionByZeroError`.
 *
 * `OrderManager::getRefundDetailsForSingleOrderDetails()` is the one reader that asks (`$totalProductPrice > 0 ? ... : 0`),
 * and `RestAPI/v3/seller/RefundController::refund_details` already takes the figure from it. The two customer endpoints
 * driven here, seller API v2 and the two panel screens each kept a hand-rolled copy of the same arithmetic without the
 * question -- the two panels guard the *numerator* (`$order->discount_amount > 0`), which does not stop the division.
 *
 * Both customer endpoints already call that helper for `total_refundable_amount`, and then threw its `coupon_discount`
 * away in favour of the unguarded copy. They now take both figures from the one reader.
 */
class ALinesShareOfTheCouponIsNotDividedByZeroTest extends ApiAddressTestCase
{
    private const CUSTOMER = 7;

    /** One line, price 10 and its own discount 10: the line is free, so the order's product total is 0. */
    private const FREE_ORDER = 901;
    private const FREE_LINE = 911;

    /** Two lines of 100 and 300, so the first line carries a quarter of the order's coupon. */
    private const PRICED_ORDER = 902;
    private const PRICED_LINE = 912;
    private const PRICED_SECOND_LINE = 913;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createOrderPipelineTables();
        $this->createRefundReadTables();

        $this->customer = $this->makeCustomer(['id' => self::CUSTOMER]);

        $this->insertOrder(self::FREE_ORDER, [
            'customer_id' => self::CUSTOMER, 'is_guest' => 0, 'order_status' => 'pending', 'payment_method' => 'cash_on_delivery',
            'order_amount' => 0, 'discount_amount' => 5, 'coupon_code' => 'FREEBIE', 'discount_type' => 'coupon_discount',
        ]);
        $this->insertLine(self::FREE_LINE, self::FREE_ORDER, price: 10, discount: 10);

        $this->insertOrder(self::PRICED_ORDER, [
            'customer_id' => self::CUSTOMER, 'is_guest' => 0, 'order_status' => 'pending', 'payment_method' => 'cash_on_delivery',
            'order_amount' => 360, 'discount_amount' => 40, 'coupon_code' => 'FORTY', 'discount_type' => 'coupon_discount',
        ]);
        $this->insertLine(self::PRICED_LINE, self::PRICED_ORDER, price: 100, discount: 0);
        $this->insertLine(self::PRICED_SECOND_LINE, self::PRICED_ORDER, price: 300, discount: 0);
    }

    public function test_the_refund_details_of_a_free_line_are_answered_and_its_share_of_the_coupon_is_nothing(): void
    {
        $response = $this->refundDetails(self::FREE_LINE);

        $response->assertOk();
        $this->assertEqualsWithDelta(0.0, (float) $response->json('coupon_discount'), 0.0001);
        $this->assertEqualsWithDelta(0.0, (float) $response->json('subtotal'), 0.0001);
    }

    public function test_the_refund_request_for_a_free_line_is_answered_and_its_share_of_the_coupon_is_nothing(): void
    {
        $response = $this->refundRequest(self::FREE_LINE);

        $response->assertOk();
        $this->assertEqualsWithDelta(0.0, (float) $response->json('refund.coupon_discount'), 0.0001);
        $this->assertEqualsWithDelta(0.0, (float) $response->json('refund.refund_amount'), 0.0001);
    }

    public function test_an_ordinary_lines_share_of_the_coupon_is_still_its_share_of_the_orders_product_total(): void
    {
        $details = $this->refundDetails(self::PRICED_LINE);
        $details->assertOk();
        $this->assertEqualsWithDelta(10.0, (float) $details->json('coupon_discount'), 0.0001);
        $this->assertEqualsWithDelta(100.0, (float) $details->json('subtotal'), 0.0001);
        $this->assertEqualsWithDelta(90.0, (float) $details->json('refund_amount'), 0.0001);

        $request = $this->refundRequest(self::PRICED_LINE);
        $request->assertOk();
        $this->assertEqualsWithDelta(10.0, (float) $request->json('refund.coupon_discount'), 0.0001);
        $this->assertEqualsWithDelta(90.0, (float) $request->json('refund.refund_amount'), 0.0001);
    }

    /**
     * The same reader's other share: what the line carries of the discount a referred customer was given on the order.
     *
     * Two units sold at 100 with 10 off each are a line of 180, and the checkout stores the 20 for the line. The 20 came off each unit again, so the line
     * counted as 160 beside the 120 of the other: it carried 17.14 of a referral discount of 30 where its share is 18, and gave back 0.86 too much.
     */
    public function test_a_lines_share_of_the_referral_discount_takes_the_lines_own_discount_off_once(): void
    {
        $this->insertOrder(903, [
            'customer_id' => self::CUSTOMER, 'is_guest' => 0, 'order_status' => 'pending', 'payment_method' => 'cash_on_delivery',
            'order_amount' => 270, 'refer_and_earn_discount' => 30,
        ]);
        $this->insertLine(914, 903, price: 100, discount: 20, quantity: 2);
        $this->insertLine(915, 903, price: 120, discount: 0);

        $shares = array_map(fn (int $line): array => $this->refundRequest($line)->json('refund'), [914, 915]);

        $this->assertEqualsWithDelta(18.0, $shares[0]['referral_discount'], 0.0001);
        $this->assertEqualsWithDelta(12.0, $shares[1]['referral_discount'], 0.0001);
        $this->assertEqualsWithDelta(162.0, $shares[0]['refund_amount'], 0.0001);
        $this->assertEqualsWithDelta(270.0, $shares[0]['refund_amount'] + $shares[1]['refund_amount'], 0.0001, 'the two lines give back what the order cost');
    }

    /** The two endpoints answer the same share for the same line: one reader, not two copies of one formula. */
    public function test_both_customer_endpoints_report_the_same_share_for_the_same_line(): void
    {
        foreach ([self::FREE_LINE, self::PRICED_LINE] as $line) {
            $this->assertEqualsWithDelta(
                (float) $this->refundDetails($line)->json('coupon_discount'),
                (float) $this->refundRequest($line)->json('refund.coupon_discount'),
                0.0001,
                'line ' . $line . ': refund-details and refund disagree about the line\'s share of the coupon',
            );
        }
    }

    private function refundDetails(int $lineId): TestResponse
    {
        return $this->asCustomer($this->customer)->getJson('/api/v1/customer/order/refund-details?id=' . $lineId);
    }

    private function refundRequest(int $lineId): TestResponse
    {
        return $this->asCustomer($this->customer)->getJson('/api/v1/customer/order/refund?order_details_id=' . $lineId);
    }

    /** A delivered line, because `refund_request` answers anything else with "you can request for refund after order delivered". */
    private function insertLine(int $id, int $orderId, float $price, float $discount, int $quantity = 1): void
    {
        DB::table('order_details')->insert([
            'id' => $id, 'order_id' => $orderId, 'qty' => $quantity, 'price' => $price, 'discount' => $discount, 'tax' => 0,
            'delivery_status' => 'delivered', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** What the two refund reads need over the order pipeline: the loyalty switch, the two refund columns and the request table. */
    private function createRefundReadTables(): void
    {
        DB::table('business_settings')->insert(['type' => 'loyalty_point_status', 'value' => '0']);

        Schema::table('order_details', function (Blueprint $table): void {
            $table->integer('refund_request')->default(0);
            $table->dateTime('refund_started_at')->nullable();
        });

        // Production's own nullability: `2022_02_14_114359_create_refund_requests_table` leaves only `images` empty-able, and
        // `FixturesKeepProductionsNullabilityTest` measured six columns here that a live database would refuse to leave empty.
        Schema::create('refund_requests', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_details_id');
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('product_id');
            $table->string('status');
            $table->decimal('amount', 40, 20)->default(0);
            $table->longText('refund_reason');
            $table->text('images')->nullable();
            $table->timestamps();
        });
    }
}
