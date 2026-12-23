<?php

namespace Tests\Feature\Loyalty;

use App\Events\OrderStatusEvent;
use App\Events\RefundEvent;
use App\Services\Loyalty\PointsRecordedOnTheLines;
use App\Services\Loyalty\WhenADeliveryEarnsPoints;
use App\Utils\CustomerManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsReferralRewardWorld;
use Tests\Support\Loyalty\LoyaltyTables;
use Tests\Support\Refund\RefundTables;
use Tests\Support\Refund\SettlesARefundOnEveryStaffRoute;
use Tests\TestCase;

/**
 * "Delivery credits the points recorded per line and a refund debits the recorded points of that line" (e:353), through the channels that
 * deliver an order and the routes that settle a refund.
 *
 * The order is of three lines, one with a discount and one bought twice: goods of 90, 100 and 60, and 13 off the whole by a coupon. So 237
 * is paid, which at 10% is 23 points, and no line's part of them is a whole number: 8.28, 9.2 and 5.52 are recorded as 8, 9 and 6.
 */
class TheLinesRecordWhatAnOrderEarnsTest extends TestCase
{
    use BuildsReferralRewardWorld;
    use SettlesARefundOnEveryStaffRoute;

    private const ORDER = 700;

    private const CUSTOMER = 2;

    private const POINTS_HELD_BEFORE = 5.0;

    /** Goods of each line: price, quantity, discount of the line. */
    private const LINES = [701 => [100, 1, 10], 702 => [50, 2, 0], 703 => [60, 1, 0]];

    private const RECORDED = [701 => 8, 702 => 9, 703 => 6];

    private const POINTS_OF_THE_ORDER = 23.0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpReferralRewardWorld();
        $this->migrateReferralRewardGrants();
        $this->createRefundTables();
        LoyaltyTables::create();
        RefundTables::createRefundTransactions();
        // The panels put the stock of a line right when its order is delivered, and look the product of every line up for it.
        Schema::create('products', static function (Blueprint $table): void {
            $table->id();
            $table->tinyInteger('status')->default(1);
        });
        Event::fake([OrderStatusEvent::class, RefundEvent::class]);

        $this->setSetting(type: 'loyalty_point_status', value: '1');
        $this->setSetting(type: 'loyalty_point_for_each_order', value: '1');
        $this->setSetting(type: 'loyalty_point_item_purchase_point', value: '10');
        DB::table('users')->where('id', self::CUSTOMER)->update(['loyalty_point' => self::POINTS_HELD_BEFORE]);

        config([PointsRecordedOnTheLines::SETTING => true, WhenADeliveryEarnsPoints::SETTING => WhenADeliveryEarnsPoints::ONE_RULE]);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    public function test_the_lines_record_whole_points_that_add_up_to_the_orders(): void
    {
        $this->anOrderOfThreeLines();

        $this->assertSame(self::RECORDED, $this->recordedOnTheLines());
        $this->assertSame([0, 0, 0], $this->claims());
    }

    /** @return array<string, array{string}> */
    public static function channels(): array
    {
        return [
            'the admin panel' => ['deliverThroughAdminPanel'],
            'the vendor panel' => ['deliverThroughVendorPanel'],
            'seller API v2' => ['deliverThroughSellerApiV2'],
            'seller API v3 order-detail-status' => ['deliverThroughSellerApiV3OrderDetailStatus'],
            'seller API v3 order-detail-info-update' => ['deliverThroughSellerApiV3UpdateOrderDetails'],
            'the courier app' => ['deliverThroughDeliveryManApp'],
        ];
    }

    #[DataProvider('channels')]
    public function test_a_delivery_credits_the_sum_of_what_the_lines_record_and_claims_every_line(string $deliver): void
    {
        $this->anOrderOfThreeLines();

        $this->{$deliver}(self::ORDER);

        $this->assertSame([self::POINTS_OF_THE_ORDER], $this->credits());
        $this->assertSame([1, 1, 1], $this->claims());

        DB::table('orders')->where('id', self::ORDER)->update(['order_status' => 'processing']);
        $this->{$deliver}(self::ORDER);

        $this->assertSame([self::POINTS_OF_THE_ORDER], $this->credits(), 'a second delivery finds nothing left to claim');
    }

    /** One line, and then the rest: each takes back its own record, and the customer ends holding what they held before they bought. */
    #[DataProvider('staffRoutes')]
    public function test_refunding_every_line_takes_back_exactly_what_was_credited(string $route): void
    {
        $this->anOrderOfThreeLines();
        $this->deliverThroughSellerApiV3OrderDetailStatus(self::ORDER);

        $this->decideTheRefund(refundId: 702, route: $route);
        $this->assertSame([9.0], $this->debits());
        $this->assertSame(self::POINTS_HELD_BEFORE + 14, $this->pointsHeld());

        $this->decideTheRefund(refundId: 701, route: $route);
        $this->decideTheRefund(refundId: 703, route: $route);

        $this->assertSame([9.0, 8.0, 6.0], $this->debits());
        $this->assertSame(self::POINTS_HELD_BEFORE, $this->pointsHeld());
    }

    /** Points that were recorded and never credited are not the customer's, so there are none to take back. */
    #[DataProvider('staffRoutes')]
    public function test_a_refund_of_an_order_that_earned_nothing_takes_nothing(string $route): void
    {
        $this->anOrderOfThreeLines();
        $this->setSetting(type: 'loyalty_point_for_each_order', value: '0');
        $this->deliverThroughSellerApiV3OrderDetailStatus(self::ORDER);
        $this->assertSame([], $this->credits());

        $this->decideTheRefund(refundId: 701, route: $route);

        $this->assertSame('refunded', DB::table('refund_requests')->where('id', 701)->value('status'));
        $this->assertSame([], $this->debits());
        $this->assertSame(self::POINTS_HELD_BEFORE, $this->pointsHeld());
    }

    /** What the customer is asked to hold before they may ask for a refund is what that refund takes, and not a new count of the line. */
    public function test_the_customers_own_request_is_held_against_what_the_line_recorded(): void
    {
        $this->anOrderOfThreeLines();
        $this->assertSame(0, CustomerManager::countLoyaltyPointForAmount(701), 'nothing was credited yet');

        $this->deliverThroughSellerApiV3OrderDetailStatus(self::ORDER);
        $this->setSetting(type: 'loyalty_point_item_purchase_point', value: '50');

        $this->assertSame(8, CustomerManager::countLoyaltyPointForAmount(701));
    }

    /** An order placed while the setting was off holds the shares of that day, which add up to 10 points of the 23 it earns. */
    public function test_an_order_recorded_before_the_setting_is_counted_again_when_it_is_delivered(): void
    {
        $this->anOrderOfThreeLines(record: false);
        $this->theLinesHoldTheSharesOfThePlatformAsItShips();

        $this->deliverThroughAdminPanel(self::ORDER);

        $this->assertSame([self::POINTS_OF_THE_ORDER], $this->credits());
        $this->assertSame(self::RECORDED, $this->recordedOnTheLines());
    }

    /**
     * An order credited while the setting was off, by a channel that claimed nothing: its second delivery gives nothing more, and a refund
     * of a line takes back that line's part of what was really credited.
     */
    #[DataProvider('staffRoutes')]
    public function test_an_order_credited_before_the_setting_is_neither_credited_again_nor_refunded_short(string $route): void
    {
        config([PointsRecordedOnTheLines::SETTING => false, WhenADeliveryEarnsPoints::SETTING => WhenADeliveryEarnsPoints::AS_EACH_CHANNEL_DOES_TODAY]);
        $this->anOrderOfThreeLines(record: false);
        $this->theLinesHoldTheSharesOfThePlatformAsItShips();
        $this->deliverThroughSellerApiV3OrderDetailStatus(self::ORDER);
        $this->assertSame([self::POINTS_OF_THE_ORDER], $this->credits());
        $this->assertSame([0, 0, 0], $this->claims(), 'this channel claims nothing as the platform ships');

        config([PointsRecordedOnTheLines::SETTING => true, WhenADeliveryEarnsPoints::SETTING => WhenADeliveryEarnsPoints::ONE_RULE]);
        $this->decideTheRefund(refundId: 701, route: $route);
        $this->assertSame([8.0], $this->debits());

        DB::table('orders')->where('id', self::ORDER)->update(['order_status' => 'processing']);
        $this->deliverThroughAdminPanel(self::ORDER);

        $this->assertSame([self::POINTS_OF_THE_ORDER], $this->credits(), 'the ledger says the customer has them');
        $this->assertSame([1, 1, 1], $this->claims());
    }

    /** An edit whose difference is still to be paid or given back is recorded as the order it became, and never touches points already given. */
    public function test_recording_again_after_a_change_counts_the_order_it_became(): void
    {
        $this->anOrderOfThreeLines();
        DB::table('order_details')->where('id', 703)->update(['qty' => 3]);
        DB::table('orders')->where('id', self::ORDER)->update(['edit_due_amount' => 120]);

        app(PointsRecordedOnTheLines::class)->record(orderId: self::ORDER, surface: 'test');
        $this->assertSame([701 => 9, 702 => 9, 703 => 17], $this->recordedOnTheLines(), '357 is 35 points, over goods of 90, 100 and 180');

        $this->deliverThroughAdminPanel(self::ORDER);
        $this->assertSame([35.0], $this->credits());
        DB::table('order_details')->where('id', 703)->update(['qty' => 1]);
        DB::table('orders')->where('id', self::ORDER)->update(['edit_due_amount' => 0]);

        app(PointsRecordedOnTheLines::class)->record(orderId: self::ORDER, surface: 'test');
        $this->assertSame(35, array_sum($this->recordedOnTheLines()), 'what the customer was given is shared over the lines there are');
        $this->assertSame([1, 1, 1], $this->claims());
    }

    /** With the setting as it ships a delivery reads no line's record but the first, and a refund takes back the share as it stands. */
    public function test_as_the_platform_ships_nothing_of_this_happens(): void
    {
        config([PointsRecordedOnTheLines::SETTING => false, WhenADeliveryEarnsPoints::SETTING => WhenADeliveryEarnsPoints::AS_EACH_CHANNEL_DOES_TODAY]);
        $this->anOrderOfThreeLines(record: false);
        $this->theLinesHoldTheSharesOfThePlatformAsItShips();

        $this->deliverThroughAdminPanel(self::ORDER);
        $this->assertSame([self::POINTS_OF_THE_ORDER], $this->credits());
        $this->assertSame([1, 0, 0], $this->claims());

        $this->decideTheRefund(refundId: 702, route: 'v3');
        $this->assertSame([4.0], $this->debits());
    }

    private function anOrderOfThreeLines(bool $record = true): void
    {
        $this->makeOrder(self::ORDER, ['payment_status' => 'paid', 'order_amount' => 252, 'shipping_cost' => 15, 'delivery_man_id' => self::DELIVERY_MAN_ID] + $this->undeliveredVendorOrder());

        foreach (self::LINES as $id => [$price, $quantity, $discount]) {
            $this->makeRefundRequest($id, self::ORDER, ['status' => 'approved']);
            DB::table('order_details')->where('id', $id)->update(['price' => $price, 'qty' => $quantity, 'discount' => $discount, 'product_details' => json_encode(['product_type' => 'physical'])]);
        }

        if ($record) {
            app(PointsRecordedOnTheLines::class)->record(orderId: self::ORDER, surface: 'test');
        }
    }

    /** Each line's 10% scaled by the line's part of the order a second time, as `OrderManager::addOrderDetailsRewardData()` writes it. */
    private function theLinesHoldTheSharesOfThePlatformAsItShips(): void
    {
        foreach ([701 => 90, 702 => 100, 703 => 60] as $line => $goods) {
            DB::table('order_details_rewards')->insert([
                'order_id' => self::ORDER, 'order_details_id' => $line, 'reward_type' => 'loyalty_point', 'reward_amount' => $goods * 0.1 * $goods / 250,
                'reward_details' => json_encode(['loyalty_point_status' => '1']), 'reward_delivered' => 0, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    /** @return array<int, int> */
    private function recordedOnTheLines(): array
    {
        return DB::table('order_details_rewards')->orderBy('order_details_id')->pluck('reward_amount', 'order_details_id')->map(static fn (mixed $points): int => (int) $points)->all();
    }

    /** @return list<int> */
    private function claims(): array
    {
        return DB::table('order_details_rewards')->orderBy('order_details_id')->pluck('reward_delivered')->map(static fn (mixed $claimed): int => (int) $claimed)->all();
    }

    /** @return list<float> */
    private function credits(): array
    {
        return $this->movements(type: 'order_place', column: 'credit');
    }

    /** @return list<float> */
    private function debits(): array
    {
        return $this->movements(type: 'refund_order', column: 'debit');
    }

    /** @return list<float> */
    private function movements(string $type, string $column): array
    {
        return DB::table('loyalty_point_transactions')->where('transaction_type', $type)->orderBy('id')->pluck($column)->map(static fn (mixed $points): float => (float) $points)->all();
    }

    private function pointsHeld(): float
    {
        return (float) DB::table('users')->where('id', self::CUSTOMER)->value('loyalty_point');
    }
}
