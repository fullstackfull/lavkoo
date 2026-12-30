<?php

namespace Tests\Feature\Marketplace;

use App\Models\CommissionRule;
use App\Services\Marketplace\TheLedgerFollowsAnEdit;
use App\Utils\OrderManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\FollowsASaleThroughTheSellersAccounts;

/**
 * What the order says the platform takes is what the commission rules took of its lines, and the seller is paid the rest.
 *
 * The order was charged the percentage of its seller whatever a rule said of the product, while each line was charged by the rule: the seller's books and
 * the payment that was made to them named two different figures of one sale.
 */
class AnOrderIsChargedWhatItsLinesAreChargedTest extends ApiAddressTestCase
{
    use FollowsASaleThroughTheSellersAccounts;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheWorldOfASellersSale(commissionPercentage: '10');
        DB::table('products')->update(['current_stock' => 1000]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_the_order_and_its_payment_follow_the_rule_of_the_product(): void
    {
        $this->theProductIsCharged(productId: self::KUWAITI_PRODUCT, percentage: 20);

        $order = $this->sellThroughTheCheckout(country: 'KW', productId: self::KUWAITI_PRODUCT, price: 12.345);
        $this->deliverTheOrder($order);

        $this->assertEqualsWithDelta(2.469, $this->chargedOnTheLines(orderId: $order->id), 0.00001, 'the rule charges a fifth of the line, to the fils');
        $this->assertEqualsWithDelta(2.469, $this->commissionOf(orderId: $order->id), 0.00001);

        $payment = DB::table('order_transactions')->where('order_id', $order->id)->first();
        $this->assertEqualsWithDelta(2.469, (float) $payment->admin_commission, 0.00001);
        $this->assertEqualsWithDelta(9.876, (float) $payment->seller_amount, 0.00001);
    }

    public function test_a_line_with_a_rule_beside_one_without_are_both_in_the_sum(): void
    {
        $this->theProductIsCharged(productId: self::SAUDI_PRODUCT, percentage: 20);

        $order = $this->sellSeveralThroughTheCheckout(country: 'SA', productId: self::SAUDI_PRODUCT, lines: [['price' => 100], ['price' => 50]]);

        $this->assertSame([20.0, 5.0], DB::table('order_item_commissions')->where('order_id', $order->id)->orderBy('id')->pluck('commission_amount')
            ->map(static fn (mixed $amount): float => round((float) $amount, 4))->all());
        $this->assertEqualsWithDelta(25.0, $this->commissionOf(orderId: $order->id), 0.00001);
    }

    public function test_without_a_rule_the_order_is_charged_the_percentage_it_always_was(): void
    {
        $order = $this->sellThroughTheCheckout(country: 'SA', productId: self::SAUDI_PRODUCT, price: 200);
        DB::table('order_item_commissions')->where('order_id', $order->id)->update(['commission_amount' => 19]);

        OrderManager::syncOrderCommissionFromLines(orderId: $order->id);

        $this->assertEqualsWithDelta(20.0, $this->commissionOf(orderId: $order->id), 0.00001);
    }

    public function test_an_order_whose_lines_recorded_nothing_keeps_the_figure_it_has(): void
    {
        $this->theProductIsCharged(productId: self::SAUDI_PRODUCT, percentage: 20);
        $order = $this->sellThroughTheCheckout(country: 'SA', productId: self::SAUDI_PRODUCT, price: 200);
        DB::table('order_item_commissions')->where('order_id', $order->id)->delete();
        DB::table('orders')->where('id', $order->id)->update(['admin_commission' => 17]);

        OrderManager::syncOrderCommissionFromLines(orderId: $order->id);

        $this->assertEqualsWithDelta(17.0, $this->commissionOf(orderId: $order->id), 0.00001);
    }

    /** The same rate leaves a seller the same money, whether it is written on the seller or in a rule. */
    public function test_a_coupon_lowers_what_a_rule_takes_as_it_lowers_the_percentage(): void
    {
        $this->aCouponOfNineTenthsPaidByTheSeller();

        $byThePercentage = $this->sellThroughTheCheckout(country: 'SA', productId: self::SAUDI_PRODUCT, price: 200, coupon: 'NINETY');
        $this->theProductIsCharged(productId: self::SAUDI_PRODUCT, percentage: 10);
        $byTheRule = $this->sellThroughTheCheckout(country: 'SA', productId: self::SAUDI_PRODUCT, price: 200, coupon: 'NINETY');

        $this->assertEqualsWithDelta(180.0, (float) $byTheRule->discount_amount, 0.00001);
        $this->assertEqualsWithDelta(2.0, $this->commissionOf(orderId: $byThePercentage->id), 0.00001);
        $this->assertEqualsWithDelta(2.0, $this->commissionOf(orderId: $byTheRule->id), 0.00001);
    }

    public function test_a_fixed_amount_is_not_lowered_and_never_takes_more_than_the_goods_brought(): void
    {
        $this->aCouponOfNineTenthsPaidByTheSeller();
        $this->theProductIsCharged(productId: self::SAUDI_PRODUCT, percentage: 0, fixedAmount: 15);
        $this->assertEqualsWithDelta(15.0, $this->commissionOf(orderId: $this->sellThroughTheCheckout(
            country: 'SA', productId: self::SAUDI_PRODUCT, price: 200, coupon: 'NINETY',
        )->id), 0.00001);

        $this->assertEqualsWithDelta(10.0, $this->commissionOf(orderId: $this->sellThroughTheCheckout(
            country: 'SA', productId: self::SAUDI_PRODUCT, price: 100, coupon: 'NINETY',
        )->id), 0.00001, 'the customer paid ten for the goods');
    }

    public function test_an_order_whose_books_miss_a_line_keeps_the_figure_it_has(): void
    {
        $this->theProductIsCharged(productId: self::SAUDI_PRODUCT, percentage: 20);
        $order = $this->sellSeveralThroughTheCheckout(country: 'SA', productId: self::SAUDI_PRODUCT, lines: [['price' => 100], ['price' => 50]]);
        DB::table('order_item_commissions')->where('order_id', $order->id)->latest('id')->limit(1)->delete();
        DB::table('orders')->where('id', $order->id)->update(['admin_commission' => 15]);

        OrderManager::syncOrderCommissionFromLines(orderId: $order->id);

        $this->assertEqualsWithDelta(15.0, $this->commissionOf(orderId: $order->id), 0.00001);
    }

    /** An edit put the percentage of the seller back in the place of the rule, and paid the seller by it, whatever the edit changed. */
    public function test_an_edit_goes_on_charging_by_the_rule(): void
    {
        $this->theProductIsCharged(productId: self::SAUDI_PRODUCT, percentage: 20);
        $order = $this->sellThroughTheCheckout(country: 'SA', productId: self::SAUDI_PRODUCT, price: 200);

        $this->saveTheOrderFromTheSellerApp($order);
        $this->assertEqualsWithDelta(40.0, $this->commissionOf(orderId: $order->id), 0.00001, 'an edit that changes nothing charges nothing else');

        CommissionRule::query()->update(['percentage' => 30]);
        $this->saveTheOrderFromTheSellerApp($order, quantity: 2);
        $this->assertEqualsWithDelta(80.0, $this->commissionOf(orderId: $order->id), 0.00001, 'at the rate it was sold under');

        $this->deliverTheOrder($order);
        $payment = DB::table('order_transactions')->where('order_id', $order->id)->first();
        $this->assertEqualsWithDelta(80.0, (float) $payment->admin_commission, 0.00001);
        $this->assertEqualsWithDelta(320.0, (float) $payment->seller_amount, 0.00001);
    }

    /** The days of a return are counted from the delivery: an order edited weeks before it arrived was past them on the day it came. */
    public function test_an_edit_does_not_start_the_days_of_a_return(): void
    {
        $order = $this->sellThroughTheCheckout(country: 'SA', productId: self::SAUDI_PRODUCT, price: 200);
        $this->saveTheOrderFromTheSellerApp($order);
        $this->assertNull(DB::table('order_details')->where('order_id', $order->id)->value('refund_started_at'));

        DB::table('order_details')->where('order_id', $order->id)->update(['refund_started_at' => now()]);
        Carbon::setTestNow(now()->addDays(20));
        $this->deliverTheOrder($order);

        $this->assertSame(now()->toDateTimeString(), Carbon::parse(DB::table('order_details')->where('order_id', $order->id)->value('refund_started_at'))->toDateTimeString(),
            'also where an edit of the past had written a day of its own');
    }

    public function test_an_edit_and_the_ledger_that_follows_it_say_one_figure(): void
    {
        config([TheLedgerFollowsAnEdit::SETTING => true]);
        (require database_path('migrations/2027_03_02_101500_create_order_item_commission_edits_table.php'))->up();
        if (!Schema::hasColumn('products', 'category_id')) {
            Schema::table('products', static fn (Blueprint $table) => $table->unsignedBigInteger('category_id')->nullable());
        }
        $this->theProductIsCharged(productId: self::SAUDI_PRODUCT, percentage: 20);
        $order = $this->sellThroughTheCheckout(country: 'SA', productId: self::SAUDI_PRODUCT, price: 200);

        CommissionRule::query()->update(['percentage' => 30]);
        $this->saveTheOrderFromTheSellerApp($order, quantity: 2);

        $this->assertEqualsWithDelta(120.0, $this->commissionOf(orderId: $order->id), 0.00001);
        $this->assertEqualsWithDelta(120.0, $this->chargedOnTheLines(orderId: $order->id), 0.00001);
    }

    private function aCouponOfNineTenthsPaidByTheSeller(): void
    {
        DB::table('coupons')->insert(array_intersect_key([
            'code' => 'NINETY', 'title' => 'Nine tenths', 'coupon_type' => 'discount_on_purchase', 'coupon_bearer' => 'seller', 'seller_id' => 0, 'customer_id' => 0,
            'start_date' => '2026-01-01', 'expire_date' => '2027-12-31', 'min_purchase' => 0, 'max_discount' => 100000, 'discount' => 90,
            'discount_type' => 'percentage', 'status' => 1, 'limit' => 100, 'created_at' => now(), 'updated_at' => now(),
        ], array_flip(Schema::getColumnListing('coupons'))));
    }

    private function theProductIsCharged(int $productId, float $percentage, float $fixedAmount = 0): void
    {
        (require database_path('installation-tables/2026_08_09_400001_create_commission_rules_table.php'))->up();
        CommissionRule::query()->create([
            'scope_type' => 'product', 'scope_id' => $productId, 'rate_type' => $fixedAmount > 0 ? 'fixed' : 'percentage', 'percentage' => $percentage,
            'fixed_amount' => $fixedAmount, 'is_active' => 1, 'priority' => 1,
        ]);
    }

    private function commissionOf(int $orderId): float
    {
        return (float) DB::table('orders')->where('id', $orderId)->value('admin_commission');
    }

    private function chargedOnTheLines(int $orderId): float
    {
        return (float) DB::table('order_item_commissions')->where('order_id', $orderId)->sum('commission_amount');
    }
}
