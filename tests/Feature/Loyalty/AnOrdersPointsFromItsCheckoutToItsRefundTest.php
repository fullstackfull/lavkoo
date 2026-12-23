<?php

namespace Tests\Feature\Loyalty;

use App\Services\Loyalty\PointsRecordedOnTheLines;
use App\Services\Loyalty\WhenADeliveryEarnsPoints;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\FollowsASaleThroughTheSellersAccounts;
use Tests\Support\Loyalty\LoyaltyTables;

/**
 * The points of one order through the application's own routes: bought in the app, saved again by its seller with another line, delivered,
 * and every line of it asked back by its customer and refunded at the returns desk (e:353). A customer who keeps nothing ends with what they
 * held before they bought, in riyals and in dinars.
 */
class AnOrdersPointsFromItsCheckoutToItsRefundTest extends ApiAddressTestCase
{
    use FollowsASaleThroughTheSellersAccounts;

    private const HELD_BEFORE = 3.0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheWorldOfASellersSale();
        $this->createTheLedgerOfTheCustomersWallet();
        if (!Schema::hasColumn('users', 'loyalty_point')) {
            Schema::table('users', static fn (Blueprint $table) => $table->decimal('loyalty_point', 40, 20)->nullable()->default(0));
        }
        LoyaltyTables::create();
        $this->setSetting(type: 'currency_model', value: 'single_currency');
        foreach (['loyalty_point_status' => '1', 'loyalty_point_for_each_order' => '1', 'loyalty_point_item_purchase_point' => '10', 'wallet_status' => '1'] as $setting => $value) {
            $this->setSetting(type: $setting, value: $value);
        }

        config([PointsRecordedOnTheLines::SETTING => true, WhenADeliveryEarnsPoints::SETTING => WhenADeliveryEarnsPoints::ONE_RULE]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** @return array<string, array{string, int, string}> */
    public static function sales(): array
    {
        return [
            'in riyals, delivered at the panel' => ['SA', self::SAUDI_PRODUCT, 'deliverTheOrder'],
            'in dinars, delivered at the panel' => ['KW', self::KUWAITI_PRODUCT, 'deliverTheOrder'],
            'in dinars, delivered in the seller app' => ['KW', self::KUWAITI_PRODUCT, 'deliverAsTheSeller'],
        ];
    }

    #[DataProvider('sales')]
    public function test_a_customer_who_returns_everything_holds_what_they_held_before_they_bought(string $country, int $product, string $deliver): void
    {
        LoyaltyTables::adoptTheProgrammeIn(country: 'KW', currency: 'KWD');
        $order = $this->sellSeveralThroughTheCheckout(country: $country, productId: $product, lines: [['price' => 130.5], ['price' => 45.25, 'quantity' => 2]]);
        DB::table('users')->where('id', $order->customer->id)->update(['loyalty_point' => self::HELD_BEFORE]);
        $this->assertTheLinesRecordTheOrders($order, points: 22, lines: 2, when: 'at the checkout: 221 of goods');

        $second = (int) DB::table('order_details')->where('order_id', $order->id)->orderByDesc('id')->value('product_id');
        $this->saveTheOrderAs($order, [$product => 130.5, $second => 45.25, $this->anotherProductLike($product, 77.0) => 77.0]);
        $this->assertTheLinesRecordTheOrders($order, points: 25, lines: 3, when: 'after the edit: 252.75 of goods');

        $this->{$deliver}($order);
        $this->assertSame([25.0], $this->movements('credit'));

        foreach (DB::table('order_details')->where('order_id', $order->id)->orderBy('id')->pluck('id') as $line) {
            $this->returnTheLine(order: $order, line: $line);
        }

        $this->assertSame(25.0, array_sum($this->movements('debit')));
        $this->assertCount(3, $this->movements('debit'));
        $this->assertSame(self::HELD_BEFORE, LoyaltyTables::loyaltyPointsOf($order->customer->id));
    }

    /** E-02: the order of a market that has adopted no programme records nothing, earns nothing and has nothing taken back. */
    public function test_an_order_of_a_market_that_has_adopted_no_programme_moves_no_points(): void
    {
        $order = $this->sellSeveralThroughTheCheckout(country: 'KW', productId: self::KUWAITI_PRODUCT, lines: [['price' => 130.5]]);
        DB::table('users')->where('id', $order->customer->id)->update(['loyalty_point' => self::HELD_BEFORE]);

        $this->deliverTheOrder($order);
        $this->returnTheLine(order: $order, line: (int) DB::table('order_details')->where('order_id', $order->id)->value('id'));

        $this->assertSame(0, DB::table('order_details_rewards')->count());
        $this->assertSame(0, DB::table('loyalty_point_transactions')->count());
        $this->assertSame(self::HELD_BEFORE, LoyaltyTables::loyaltyPointsOf($order->customer->id));
    }

    private function assertTheLinesRecordTheOrders(object $order, int $points, int $lines, string $when): void
    {
        $recorded = DB::table('order_details_rewards')->where(['order_id' => $order->id, 'reward_type' => 'loyalty_point'])->pluck('reward_amount');

        $this->assertCount($lines, $recorded, $when);
        $this->assertSame((float) $points, (float) $recorded->sum(), $when);
        $recorded->each(fn (mixed $share) => $this->assertSame(floor((float) $share), (float) $share, 'a line records whole points'));
    }

    /** Asked for in the customer's app, approved and paid at the panel's returns desk. */
    private function returnTheLine(object $order, int $line): void
    {
        app('auth')->forgetGuards();
        $this->asCustomer($order->customer->fresh())
            ->postJson('/api/v1/customer/order/refund-store', ['order_details_id' => $line, 'amount' => 1, 'refund_reason' => 'Damaged on arrival'])
            ->assertOk();
        $this->flushHeaders();
        $refund = DB::table('refund_requests')->where('order_details_id', $line)->first();
        $this->assertNotNull($refund, 'the customer could not ask for it back');

        $this->openTheAdminPanel();
        $this->postJson(route('admin.refund-section.refund.refund-status-update'), [
            'id' => $refund->id, 'refund_status' => 'approved', 'approved_note' => 'The customer is sending it back',
        ])->assertOk();
        $this->approveTheRefund($refund);
        $this->flushHeaders();

        $this->assertSame('refunded', DB::table('refund_requests')->where('id', $refund->id)->value('status'));
    }

    /** @return list<float> */
    private function movements(string $side): array
    {
        return DB::table('loyalty_point_transactions')->where($side, '>', 0)->orderBy('id')->pluck($side)->map(static fn (mixed $points): float => (float) $points)->all();
    }
}
