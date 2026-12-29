<?php

namespace Tests\Feature\Marketplace;

use App\Models\CommissionRule;
use App\Utils\OrderManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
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

    private function theProductIsCharged(int $productId, float $percentage): void
    {
        (require database_path('installation-tables/2026_08_09_400001_create_commission_rules_table.php'))->up();
        CommissionRule::query()->create([
            'scope_type' => 'product', 'scope_id' => $productId, 'rate_type' => 'percentage', 'percentage' => $percentage, 'is_active' => 1, 'priority' => 1,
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
