<?php

namespace Tests\Feature\Refund;

use App\Events\OrderStatusEvent;
use App\Events\RefundEvent;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsReferralRewardWorld;
use Tests\Support\LoadsPassportKeys;
use Tests\Support\Loyalty\LoyaltyTables;
use Tests\Support\Refund\RefundTables;
use Tests\Support\Refund\SettlesARefundOnEveryStaffRoute;
use Tests\TestCase;

/**
 * Paying a refund was claimed, and approving or refusing it was not: a decision that had read the request before it was paid wrote its own
 * word over `refunded`, and a request that no longer says it was paid can be paid again. Nor did the customer's two doors claim the line, or
 * their two cancellations the order. On MariaDB with real requests: tests/Browser/validation/m-races-refunds.js.
 */
class ARefundIsDecidedByOneHandAtATimeTest extends TestCase
{
    use BuildsReferralRewardWorld;
    use LoadsPassportKeys;
    use SettlesARefundOnEveryStaffRoute;

    private const ORDER = 400;

    private const REFUND = 400;

    private const CUSTOMER = 2;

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

        $this->makeOrder(self::ORDER, ['order_status' => 'delivered'] + $this->undeliveredVendorOrder());
        $this->makeRefundRequest(self::REFUND, self::ORDER, ['status' => 'approved']);
        DB::table('order_details')->where('id', self::REFUND)->update(['price' => 200, 'refund_request' => 2]);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();
        $this->removePassportKeys();

        parent::tearDown();
    }

    /** @return iterable<string, array{string, string}> */
    public static function lateWords(): iterable
    {
        foreach (self::staffRoutes() as $name => [$route]) {
            foreach (['approved', 'rejected', 'pending'] as $word) {
                yield "{$word} on {$name}" => [$route, $word];
            }
        }
    }

    #[DataProvider('lateWords')]
    public function test_a_word_that_comes_after_the_payment_leaves_the_refund_paid(string $route, string $word): void
    {
        $this->betweenTheReadingAndTheWriting(static fn () => DB::table('refund_requests')->where('id', self::REFUND)->update(['status' => 'refunded']));

        $this->decideTheRefund(refundId: self::REFUND, route: $route, word: $word);

        $this->assertSame('refunded', DB::table('refund_requests')->where('id', self::REFUND)->value('status'));
        $this->assertSame(2, (int) DB::table('order_details')->where('id', self::REFUND)->value('refund_request'), 'the line follows a decision that was not taken');
        Event::assertNotDispatched(RefundEvent::class);
    }

    /** @return array<string, array{string}> */
    public static function doorsOfAShop(): array
    {
        return array_diff_key(self::staffRoutes(), ['the admin panel' => true]);
    }

    #[DataProvider('doorsOfAShop')]
    public function test_a_shop_does_not_pay_what_the_platform_refused_in_the_same_moment(string $route): void
    {
        $this->betweenTheReadingAndTheWriting(static fn () => DB::table('refund_requests')->where('id', self::REFUND)->update(['status' => 'rejected', 'change_by' => 'admin']));

        $this->decideTheRefund(refundId: self::REFUND, route: $route);

        $this->assertSame('rejected', DB::table('refund_requests')->where('id', self::REFUND)->value('status'));
    }

    /** @return array<string, array{string}> */
    public static function doorsOfACustomer(): array
    {
        return ['the app' => ['app'], 'the website' => ['website']];
    }

    #[DataProvider('doorsOfACustomer')]
    public function test_a_line_that_was_asked_back_in_the_same_moment_is_not_asked_back_twice(string $door): void
    {
        DB::table('refund_requests')->delete();
        DB::table('order_details')->where('id', self::REFUND)->update(['refund_request' => 0]);
        $this->betweenTheReadingAndTheWriting(static fn () => DB::table('order_details')->where('id', self::REFUND)->update(['refund_request' => 1]));

        $this->askForTheRefund($door);

        $this->assertSame(0, DB::table('refund_requests')->count());
        Event::assertNotDispatched(RefundEvent::class);
    }

    #[DataProvider('doorsOfACustomer')]
    public function test_a_line_whose_refund_was_paid_is_not_asked_back_again(string $door): void
    {
        DB::table('order_details')->where('id', self::REFUND)->update(['refund_request' => 4]);

        $this->askForTheRefund($door);

        $this->assertSame(1, DB::table('refund_requests')->count());
        $this->assertSame(4, (int) DB::table('order_details')->where('id', self::REFUND)->value('refund_request'));
    }

    /** The shop hands the parcel over while its customer presses "cancel": what was delivered stays delivered and its goods stay sold. */
    #[DataProvider('doorsOfACustomer')]
    public function test_an_order_that_left_pending_in_the_same_moment_is_not_cancelled_by_its_customer(string $door): void
    {
        DB::table('orders')->where('id', self::ORDER)->update(['order_status' => 'pending', 'payment_method' => 'cash_on_delivery']);
        $this->betweenTheReadingAndTheWriting(static fn () => DB::table('orders')->where('id', self::ORDER)->update(['order_status' => 'delivered']), 'from `orders`');

        $door === 'app'
            ? $this->signedIn($door)->getJson('/api/v1/order/cancel-order?order_id=' . self::ORDER)->assertForbidden()
            : $this->signedIn($door)->post(route('order-cancel', ['id' => self::ORDER]))->assertRedirect();

        $this->assertSame('delivered', DB::table('orders')->where('id', self::ORDER)->value('order_status'));
        $this->assertSame(1, (int) DB::table('order_details')->where('id', self::REFUND)->value('is_stock_decreased'));
    }

    private function askForTheRefund(string $door): void
    {
        $fields = ['order_details_id' => self::REFUND, 'amount' => 1, 'refund_reason' => 'Damaged'];

        $door === 'app'
            ? $this->signedIn($door)->postJson('/api/v1/customer/order/refund-store', $fields)->assertStatus(302)
            : $this->signedIn($door)->post(route('refund-store'), $fields)->assertRedirect();
    }

    private function signedIn(string $door): static
    {
        $customer = User::query()->findOrFail(self::CUSTOMER);

        return $door === 'app' ? $this->actingAs($customer, 'api')->withHeader('Authorization', 'Bearer test-token') : $this->actingAs($customer, 'customer');
    }

    /** Runs once: when the first transaction opens, or straight after the first reading of the table that is named. */
    private function betweenTheReadingAndTheWriting(callable $another, ?string $afterReading = null): void
    {
        $isDone = false;
        $act = static function () use (&$isDone, $another): void {
            if (!$isDone) {
                $isDone = true;
                $another();
            }
        };

        $afterReading === null
            ? Event::listen(TransactionBeginning::class, $act)
            : DB::listen(static fn (QueryExecuted $query) => str_contains(str_replace('"', '`', $query->sql), $afterReading) ? $act() : null);
    }
}
