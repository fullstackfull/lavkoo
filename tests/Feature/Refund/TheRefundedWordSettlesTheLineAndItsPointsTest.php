<?php

namespace Tests\Feature\Refund;

use App\Events\OrderStatusEvent;
use App\Events\RefundEvent;
use App\Http\Controllers\RestAPI\v2\seller\RefundController as SellerApiV2RefundController;
use App\Http\Controllers\RestAPI\v3\seller\RefundController as SellerApiV3RefundController;
use App\Models\Seller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsReferralRewardWorld;
use Tests\Support\Loyalty\LoyaltyTables;
use Tests\TestCase;

/**
 * `refunded` is the fourth word of `RefundRequest::STATUSES`, and on the two routes the seller app takes it settled nothing.
 *
 * `ARefundRequestsStatusIsOneOfTheFourTest` bounded the word and named these two gaps in its own docblock as work it deliberately
 * left: neither route had the `'refunded' => 4` branch both panels have, and neither returned the points. Both are closed here, and
 * both were measured on this fixture before anything was changed:
 *
 *  - `order_details.refund_request` was LEFT WHERE IT WAS. The `if`/`elseif` chain covered `pending`, `approved` and `rejected`
 *    only, so a line a seller settled through the app went on reading 1 or 2 -- pending or approved -- on every screen and report
 *    that asks that column, while the refund request beside it said `refunded`. Both panels have mapped the word to 4 since the
 *    first commit: `Vendor/RefundController`'s `$statusMapping`, and the admin panel through
 *    `RefundStatusService::getRefundStatusProcessData()`.
 *  - the points the refund takes back were never taken. `refund_order` is in `CustomerPointsWriter::DEBITS`, so the panels' call
 *    DEBITS the customer; the API routes made no call at all, and a customer refunded through the seller app kept the points the
 *    order had earned them. Posted now through the same one writer, which holds the customer's row lock, and
 *    `WhenARefundWouldTakePointsBelowZero` already keeps the balance off the floor -- so this is the decision the vendor panel
 *    already takes for the same actor, on the surface that was missing it, and not a new money decision.
 *
 * The third finding is the figure itself, and it is the one worth reading twice. Both panels read the grant ON RECORD --
 * `order_details_rewards` for the refund's own `order_details_id`, through `OrderDetailsRewardRepository`. Both API routes instead
 * called `CustomerManager::countLoyaltyPointForAmount()`, which RECOMPUTES the line from today's
 * `loyalty_point_item_purchase_point`. Those two agree only until the setting changes. `test_the_figure_is_the_grant_on_record`
 * measures the divergence on this fixture: the line was granted 20 points and the recomputation answers 30, so the old code judged
 * the customer against 30 and would have taken 30 back -- ten points the order never earned. The grant is what must be reversible,
 * so the read is now the grant, through `TheOrdersLoyaltyReward::rowForOrderLine()` -- the service that already existed for exactly
 * this asymmetry, extended with the line grain a refund works at rather than copied into two controllers.
 *
 * The guard moved with it: the panels refuse on `refunded` as well as `approved`, and the API routes asked only about `approved`
 * even though `refunded` is the word that actually moves the points.
 */
class TheRefundedWordSettlesTheLineAndItsPointsTest extends TestCase
{
    use BuildsReferralRewardWorld;

    private const SELLERS_ORDER = 401;

    private const REFUND = 401;

    private const CUSTOMER = 2;

    /** What `order_details_rewards` says the line earned. */
    private const POINTS_GRANTED = 20.0;

    /** What `countLoyaltyPointForAmount()` answers for the same line: 10% of a 300 line. */
    private const POINTS_RECOMPUTED = 30.0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpReferralRewardWorld();
        $this->migrateReferralRewardGrants();
        $this->createRefundTables();
        LoyaltyTables::create();

        Event::fake([OrderStatusEvent::class, RefundEvent::class]);

        $this->makeOrder(self::SELLERS_ORDER, $this->undeliveredVendorOrder());
        $this->makeRefundRequest(self::REFUND, self::SELLERS_ORDER, ['status' => 'approved']);

        DB::table('order_details')->where('id', self::REFUND)->update(['price' => 300, 'qty' => 1, 'refund_request' => 2]);
        DB::table('order_details_rewards')->insert([
            'order_id' => self::SELLERS_ORDER,
            'order_details_id' => self::REFUND,
            'reward_type' => 'loyalty_point',
            'reward_amount' => self::POINTS_GRANTED,
            'reward_delivered' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->setSetting('loyalty_point_status', '1');
        $this->setSetting('loyalty_point_item_purchase_point', '10');
        $this->pointsHeldAre(100.0);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /** @return iterable<string, array{string}> */
    public static function theTwoRoutesTheSellerAppTakes(): iterable
    {
        yield 'the seller app route' => ['v3'];
        yield 'the older seller API' => ['v2'];
    }

    #[DataProvider('theTwoRoutesTheSellerAppTakes')]
    public function test_the_refunded_word_moves_the_line_to_the_fourth_value(string $route): void
    {
        $this->settleThrough($route);

        $this->assertSame('refunded', $this->statusOfTheRefund());
        $this->assertSame(4, $this->refundRequestOnTheLine(),
            'the line still reads as approved while the request beside it says refunded');
    }

    #[DataProvider('theTwoRoutesTheSellerAppTakes')]
    public function test_the_refunded_word_takes_back_the_points_the_line_was_granted(string $route): void
    {
        $this->settleThrough($route);

        $movement = DB::table('loyalty_point_transactions')->first();

        $this->assertNotNull($movement, 'the refund took no points back at all');
        $this->assertSame('refund_order', $movement->transaction_type);
        $this->assertSame((string) self::SELLERS_ORDER, (string) $movement->reference, 'the movement names the order it reverses');
        $this->assertEqualsWithDelta(self::POINTS_GRANTED, (float) $movement->debit, 0.0001);
        $this->assertEqualsWithDelta(0.0, (float) $movement->credit, 0.0001, 'a refund debits points, it does not credit them');
        $this->assertEqualsWithDelta(80.0, $this->pointsHeld(), 0.0001, 'and the customer kept the points the order earned them');
    }

    #[DataProvider('theTwoRoutesTheSellerAppTakes')]
    public function test_the_figure_is_the_grant_on_record_and_not_a_recomputation_from_todays_setting(string $route): void
    {
        // The divergence, measured rather than argued: this line's grant is 20 and the recomputation is 30, because the setting
        // moved after the order. Taking 30 back would take ten points the order never earned.
        $this->assertEqualsWithDelta(
            self::POINTS_RECOMPUTED,
            (float) \App\Utils\CustomerManager::countLoyaltyPointForAmount(self::REFUND),
            0.0001,
            'the fixture no longer demonstrates the divergence, so this test proves nothing',
        );

        $this->settleThrough($route);

        $this->assertEqualsWithDelta(self::POINTS_GRANTED, (float) DB::table('loyalty_point_transactions')->value('debit'), 0.0001);
    }

    #[DataProvider('theTwoRoutesTheSellerAppTakes')]
    public function test_a_customer_who_no_longer_holds_the_granted_points_is_refused_on_refunded(string $route): void
    {
        $this->pointsHeldAre(5.0);

        $this->settleThrough($route);

        $this->assertSame('approved', $this->statusOfTheRefund(), 'the refund settled anyway');
        $this->assertSame(2, $this->refundRequestOnTheLine());
        $this->assertSame(0, DB::table('loyalty_point_transactions')->count());
        $this->assertEqualsWithDelta(5.0, $this->pointsHeld(), 0.0001);
    }

    #[DataProvider('theTwoRoutesTheSellerAppTakes')]
    public function test_a_customer_who_holds_the_granted_points_but_not_the_recomputed_ones_is_now_allowed(string $route): void
    {
        // 25 is over the grant and under the recomputation, so the old reading refused a refund the order's own record allows.
        $this->pointsHeldAre(25.0);

        $this->settleThrough($route);

        $this->assertSame('refunded', $this->statusOfTheRefund());
        $this->assertEqualsWithDelta(5.0, $this->pointsHeld(), 0.0001);
    }

    #[DataProvider('theTwoRoutesTheSellerAppTakes')]
    public function test_a_line_with_no_recorded_grant_settles_and_moves_no_points(string $route): void
    {
        DB::table('order_details_rewards')->delete();

        $this->settleThrough($route);

        $this->assertSame('refunded', $this->statusOfTheRefund());
        $this->assertSame(4, $this->refundRequestOnTheLine());
        $this->assertSame(0, DB::table('loyalty_point_transactions')->count(), 'points the order never earned cannot be taken back');
        $this->assertEqualsWithDelta(100.0, $this->pointsHeld(), 0.0001);
    }

    #[DataProvider('theTwoRoutesTheSellerAppTakes')]
    public function test_approving_a_refund_still_moves_no_points(string $route): void
    {
        DB::table('refund_requests')->where('id', self::REFUND)->update(['status' => 'pending']);
        DB::table('order_details')->where('id', self::REFUND)->update(['refund_request' => 1]);

        $this->settleThrough($route, 'approved');

        $this->assertSame('approved', $this->statusOfTheRefund());
        $this->assertSame(2, $this->refundRequestOnTheLine());
        $this->assertSame(0, DB::table('loyalty_point_transactions')->count(), 'approval is not settlement');
    }

    #[DataProvider('theTwoRoutesTheSellerAppTakes')]
    public function test_the_points_are_left_alone_when_the_shop_has_loyalty_switched_off(string $route): void
    {
        $this->setSetting('loyalty_point_status', '0');

        $this->settleThrough($route);

        $this->assertSame('refunded', $this->statusOfTheRefund());
        $this->assertSame(4, $this->refundRequestOnTheLine(), 'the line still settles: the mapping is not a loyalty decision');
        $this->assertSame(0, DB::table('loyalty_point_transactions')->count());
    }

    public function test_both_routes_read_the_one_service_and_hold_no_query_of_their_own(): void
    {
        foreach ([
            'app/Http/Controllers/RestAPI/v2/seller/RefundController.php',
            'app/Http/Controllers/RestAPI/v3/seller/RefundController.php',
        ] as $path) {
            $source = (string) file_get_contents(base_path($path));

            $this->assertStringContainsString('rowForOrderLine($refund->order_details_id)', $source,
                $path . ' does not read the grant on record');
            // The CALL, not the word: both files still NAME the old read in a comment, which is where the reason for the change
            // belongs. What must be gone is the import that makes the call possible and the assignment that made it.
            $this->assertStringNotContainsString('use App\Utils\CustomerManager;', $source,
                $path . ' still imports the recomputation');
            $this->assertStringNotContainsString('= CustomerManager::countLoyaltyPointForAmount', $source,
                $path . ' still recomputes the figure from today\'s setting');
            $this->assertStringNotContainsString("table('order_details_rewards')", $source,
                $path . ' grew its own query of the table the service owns');
            $this->assertStringContainsString("'refunded'", $source, $path . ' has no branch for the word that settles a refund');
        }
    }

    public function test_the_service_asks_by_line_and_not_by_order(): void
    {
        // The two grains are different questions: an order earns its points once, a refund is per line. A second line of the same
        // order with its own grant must not be answered the first line's figure.
        DB::table('order_details_rewards')->insert([
            'order_id' => self::SELLERS_ORDER,
            'order_details_id' => self::REFUND + 1,
            'reward_type' => 'loyalty_point',
            'reward_amount' => 999,
            'reward_delivered' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $reward = app(\App\Services\Loyalty\TheOrdersLoyaltyReward::class);

        $this->assertEqualsWithDelta(
            self::POINTS_GRANTED,
            $reward->pointsOfTheLine($reward->rowForOrderLine(self::REFUND)),
            0.0001,
        );
        $this->assertEqualsWithDelta(999.0, $reward->pointsOfTheLine($reward->rowForOrderLine(self::REFUND + 1)), 0.0001);
        $this->assertSame(0.0, $reward->pointsOfTheLine($reward->rowForOrderLine(self::REFUND + 99)));
    }

    private function settleThrough(string $route, string $word = 'refunded'): void
    {
        $route === 'v3' ? $this->decideThroughSellerApiV3($word) : $this->decideThroughSellerApiV2($word);
    }

    private function decideThroughSellerApiV3(string $word): void
    {
        $request = Request::create('/api/v3/seller/refund-status-update', 'PUT', [
            'refund_status' => $word, 'refund_request_id' => self::REFUND, 'note' => 'the parcel came back',
        ]);
        $request['seller'] = Seller::find(5);

        app(SellerApiV3RefundController::class)->refund_status_update($request);
    }

    private function decideThroughSellerApiV2(string $word): void
    {
        $request = Request::create('/api/v2/seller/refund-status-update', 'PUT', [
            'refund_status' => $word, 'refund_request_id' => self::REFUND, 'note' => 'the parcel came back',
        ], server: ['HTTP_AUTHORIZATION' => 'Bearer characterization-fixture-seller-token-0001']);

        app(SellerApiV2RefundController::class)->refund_status_update($request);
    }

    private function statusOfTheRefund(): string
    {
        return (string) DB::table('refund_requests')->where('id', self::REFUND)->value('status');
    }

    private function refundRequestOnTheLine(): int
    {
        return (int) DB::table('order_details')->where('id', self::REFUND)->value('refund_request');
    }

    private function pointsHeld(): float
    {
        return (float) DB::table('users')->where('id', self::CUSTOMER)->value('loyalty_point');
    }

    private function pointsHeldAre(float $points): void
    {
        DB::table('users')->where('id', self::CUSTOMER)->update(['loyalty_point' => $points]);
    }
}
