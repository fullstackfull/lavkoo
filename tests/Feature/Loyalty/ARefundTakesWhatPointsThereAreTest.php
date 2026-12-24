<?php

namespace Tests\Feature\Loyalty;

use App\Events\OrderStatusEvent;
use App\Events\RefundEvent;
use App\Models\User;
use App\Services\Loyalty\WhenARefundWouldTakePointsBelowZero;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsReferralRewardWorld;
use Tests\Support\LoadsPassportKeys;
use Tests\Support\Loyalty\LoyaltyTables;
use Tests\Support\Refund\RefundTables;
use Tests\Support\Refund\SettlesARefundOnEveryStaffRoute;
use Tests\TestCase;

/**
 * "A refund returning more points than the balance follows a stated rule" (e:351), on the two doors a customer asks for a refund at and
 * the four routes the staff settle it on.
 *
 * The rule reached the writer and not the doors: each of them refused the whole refund before anything was written, so under the clamp a
 * customer who had spent the points of a line could never be given its money back. The clamp takes what is there, on every one of them.
 */
class ARefundTakesWhatPointsThereAreTest extends TestCase
{
    use BuildsReferralRewardWorld;
    use LoadsPassportKeys;
    use SettlesARefundOnEveryStaffRoute;

    private const ORDER = 400;

    private const REFUND = 400;

    private const CUSTOMER = 2;

    private const POINTS_OF_THE_LINE = 20.0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->loadPassportKeys();
        $this->setUpReferralRewardWorld();
        $this->migrateReferralRewardGrants();
        $this->createRefundTables();
        LoyaltyTables::create();
        RefundTables::createRefundTransactions();
        Event::fake([OrderStatusEvent::class, RefundEvent::class]);

        $this->setSetting(type: 'loyalty_point_status', value: '1');
        $this->setSetting(type: 'loyalty_point_item_purchase_point', value: '10');
        $this->makeOrder(self::ORDER, ['order_status' => 'delivered'] + $this->undeliveredVendorOrder());
        $this->makeRefundRequest(self::REFUND, self::ORDER, ['status' => 'approved']);
        DB::table('seller_wallets')->insert(['seller_id' => self::SELLER_ID, 'total_earning' => 1000]);
        DB::table('order_details')->where('id', self::REFUND)->update(['price' => 200, 'refund_request' => 2]);
        DB::table('order_details_rewards')->insert([
            'order_id' => self::ORDER, 'order_details_id' => self::REFUND, 'reward_type' => 'loyalty_point', 'reward_amount' => self::POINTS_OF_THE_LINE,
            'reward_delivered' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();
        $this->removePassportKeys();

        parent::tearDown();
    }

    #[DataProvider('staffRoutes')]
    public function test_under_the_clamp_the_refund_is_settled_and_takes_the_points_there_are(string $route): void
    {
        $this->refundUnder(WhenARefundWouldTakePointsBelowZero::CLAMP_TO_ZERO, held: 6.0, route: $route);

        $this->assertSame('refunded', $this->statusOfTheRefund());
        $this->assertSame([6.0], $this->debits());
        $this->assertSame(0.0, LoyaltyTables::loyaltyPointsOf(self::CUSTOMER));
    }

    #[DataProvider('staffRoutes')]
    public function test_under_the_clamp_a_customer_with_no_points_left_is_refunded_and_none_are_taken(string $route): void
    {
        $this->refundUnder(WhenARefundWouldTakePointsBelowZero::CLAMP_TO_ZERO, held: 0.0, route: $route);

        $this->assertSame('refunded', $this->statusOfTheRefund());
        $this->assertSame([], $this->debits());
        $this->assertSame(0.0, LoyaltyTables::loyaltyPointsOf(self::CUSTOMER));
    }

    #[DataProvider('staffRoutes')]
    public function test_under_the_two_other_rules_the_refund_is_refused_as_it_always_was(string $route): void
    {
        foreach ([WhenARefundWouldTakePointsBelowZero::ALLOW_AS_TODAY, WhenARefundWouldTakePointsBelowZero::REFUSE] as $rule) {
            $this->refundUnder($rule, held: 6.0, route: $route);

            $this->assertSame('approved', $this->statusOfTheRefund(), $rule);
            $this->assertSame([], $this->debits(), $rule);
            $this->assertSame(6.0, LoyaltyTables::loyaltyPointsOf(self::CUSTOMER), $rule);
        }
    }

    #[DataProvider('staffRoutes')]
    public function test_a_customer_who_holds_the_points_gives_back_all_of_them_whatever_the_rule(string $route): void
    {
        $this->refundUnder(WhenARefundWouldTakePointsBelowZero::CLAMP_TO_ZERO, held: 50.0, route: $route);

        $this->assertSame([self::POINTS_OF_THE_LINE], $this->debits());
        $this->assertSame(30.0, LoyaltyTables::loyaltyPointsOf(self::CUSTOMER));
    }

    #[DataProvider('customerDoors')]
    public function test_under_the_clamp_a_customer_who_used_the_points_can_ask_for_the_refund(string $door): void
    {
        $this->askForTheRefundUnder(WhenARefundWouldTakePointsBelowZero::CLAMP_TO_ZERO, held: 6.0, door: $door);

        $this->assertSame('pending', $this->statusOfTheRefund());
        $this->assertSame(6.0, LoyaltyTables::loyaltyPointsOf(self::CUSTOMER), 'asking takes nothing');
    }

    #[DataProvider('customerDoors')]
    public function test_under_the_two_other_rules_the_customer_is_refused_as_they_always_were(string $door): void
    {
        foreach ([WhenARefundWouldTakePointsBelowZero::ALLOW_AS_TODAY, WhenARefundWouldTakePointsBelowZero::REFUSE] as $rule) {
            $this->askForTheRefundUnder($rule, held: 6.0, door: $door);

            $this->assertSame('', $this->statusOfTheRefund(), $rule);
        }
    }

    /** @return array<string, array{string}> */
    public static function customerDoors(): array
    {
        return ['the app' => ['app'], 'the website' => ['website']];
    }

    /** The line as its customer finds it, delivered and not asked back yet, asked back through the page that opens the form and the form. */
    private function askForTheRefundUnder(string $rule, float $held, string $door): void
    {
        config(['gcc.loyalty.when_a_refund_would_take_points_below_zero' => $rule]);
        DB::table('refund_requests')->delete();
        DB::table('order_details')->where('id', self::REFUND)->update(['refund_request' => 0, 'delivery_status' => 'delivered', 'refund_started_at' => now()]);
        DB::table('users')->where('id', self::CUSTOMER)->update(['loyalty_point' => $held]);

        $customer = User::query()->findOrFail(self::CUSTOMER);
        $request = ['order_details_id' => self::REFUND, 'amount' => 1, 'refund_reason' => 'Damaged on arrival'];
        $isTaken = $rule === WhenARefundWouldTakePointsBelowZero::CLAMP_TO_ZERO;

        if ($door === 'app') {
            $this->actingAs($customer, 'api')->withHeader('Authorization', 'Bearer test-token');
            $this->getJson('/api/v1/customer/order/refund?order_details_id=' . self::REFUND)->assertStatus($isTaken ? 200 : 202);
            $this->postJson('/api/v1/customer/order/refund-store', $request)->assertOk();

            return;
        }

        $this->actingAs($customer, 'customer');
        $this->theFormOfTheWebsite();
        $this->get(route('refund-request', ['id' => self::REFUND]))->assertStatus($isTaken ? 200 : 302);
        $this->post(route('refund-store'), $request)->assertRedirect();
    }

    /** The page's own template needs the whole website; whether the customer is let through to it is what is asked here. */
    private function theFormOfTheWebsite(): void
    {
        $views = storage_path('framework/testing/refund-form-' . getmypid());
        File::ensureDirectoryExists($views . '/web-views/users-profile');
        File::put($views . '/web-views/users-profile/refund-request.blade.php', 'the form');
        $this->beforeApplicationDestroyed(static fn () => File::deleteDirectory($views));
        View::addLocation($views);
    }

    private function refundUnder(string $rule, float $held, string $route): void
    {
        config(['gcc.loyalty.when_a_refund_would_take_points_below_zero' => $rule]);
        DB::table('users')->where('id', self::CUSTOMER)->update(['loyalty_point' => $held]);

        $this->decideTheRefund(refundId: self::REFUND, route: $route);
    }

    private function statusOfTheRefund(): string
    {
        return (string) DB::table('refund_requests')->where('order_details_id', self::REFUND)->value('status');
    }

    /** @return list<float> */
    private function debits(): array
    {
        return DB::table('loyalty_point_transactions')->where('transaction_type', 'refund_order')->pluck('debit')->map(static fn (mixed $points): float => (float) $points)->all();
    }
}
