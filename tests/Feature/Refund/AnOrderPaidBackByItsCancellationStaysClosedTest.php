<?php

namespace Tests\Feature\Refund;

use App\Models\Admin;
use App\Models\Order;
use App\Models\Seller;
use App\Models\User;
use App\Services\Fulfillment\FulfillmentOrderGuard;
use App\Services\Payments\WhenADeliveryNeedsItsMoneyFirst;
use App\Services\Refund\CancellationRefund;
use App\Services\Refund\WhenACancellationRefundsTheWallet;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\Refund\CancelsPlacedOrders;
use Tests\Support\Refund\MovesOrdersThroughEveryDoor;
use Tests\Support\Wallet\WalletTables;

/**
 * An order whose cancellation gave its payment back stays closed, and no refund request on it is paid (e:331).
 *
 * Paying an order back once per order opened a hole beside the one it closed: reopened, such an order would hand over the goods AND the
 * money, and cancelling it again would rightly give nothing. A refund request still open on it is the same money asked for a second time.
 * So the six places that write a status refuse to make it live again, whatever closed word it carries by then, and the four desks that
 * mark a request `refunded` refuse too. Both hold under every setting. An order cancelled while nothing was given back is moved as ever.
 */
class AnOrderPaidBackByItsCancellationStaysClosedTest extends ApiAddressTestCase
{
    use CancelsPlacedOrders;
    use MovesOrdersThroughEveryDoor;

    private const OPENING = 1000.0;

    private const NOT_REOPENED = 'The payment of this order went back to the customer when it was cancelled, so it cannot be reopened';

    private const NOT_REFUNDED = 'The payment of this order went back to the customer when it was cancelled, so it cannot be refunded again';

    protected function setUp(): void
    {
        parent::setUp();

        $this->createOrderPipelineTables();
        $this->useTaxIncludedPrices();
        $this->buildWhatACancellationReads();
        $this->buildWhatTheAppsRead();
        $this->shopSetting('shipping_method', 'inhouse_shipping');
        DB::table('shipping_types')->insert(['seller_id' => 0, 'shipping_type' => 'order_wise']);
        $this->underRule(WhenACancellationRefundsTheWallet::WALLET_PAYMENTS_ONLY);
    }

    protected function tearDown(): void
    {
        $this->dropWhatTheAppsRead();
        $this->dropWhatACancellationReads();

        parent::tearDown();
    }

    /** @return array{0: User, 1: int} one order of 100 taken from the wallet at the checkout */
    private function anOrderPaidFromTheWallet(): array
    {
        $customer = $this->makeCustomer(['wallet_balance' => self::OPENING]);
        $this->putInTheCartFromTheShopOf($customer, seller: self::SHOP, price: 100);
        [$order] = $this->payFromTheWallet($customer);

        return [$customer, $order];
    }

    /** @return array{0: User, 1: int} the same order, cancelled from the admin panel and paid back */
    private function anOrderPaidBack(): array
    {
        [$customer, $order] = $this->anOrderPaidFromTheWallet();
        $this->moveAsTheAdministrator($order, 'canceled')->assertOk()->assertJsonPath('status', 1);
        $this->assertSame(self::OPENING, WalletTables::walletBalance($customer->id));

        return [$customer, $order];
    }

    /** The panels answer `status` and the apps `success`; both are the same word to a client. */
    private function assertRefused(TestResponse $answer): void
    {
        $answer->assertOk();
        $this->assertSame([0, self::NOT_REOPENED], [$answer->json('status') ?? $answer->json('success'), $answer->json('message')]);
    }

    private function stockLeft(): int
    {
        return (int) DB::table('products')->where('id', self::SHOP)->value('current_stock');
    }

    // ---- the six doors ------------------------------------------------------------------------------------------------------------------

    /** Every door, and every closed word the order can carry on the way there. */
    public static function everyDoorFromEveryClosedStatus(): array
    {
        $cases = [];
        foreach (self::everyDoor() as $door => [$move]) {
            foreach (['canceled', 'returned', 'failed'] as $closed) {
                $cases["{$door}, {$closed}"] = [$move, $closed];
            }
        }

        return $cases;
    }

    #[DataProvider('everyDoorFromEveryClosedStatus')]
    public function test_it_is_not_made_live_again(string $move, string $closed): void
    {
        [$customer, $order] = $this->anOrderPaidBack();
        if ($closed !== 'canceled') {
            $this->moveAsTheAdministrator($order, $closed)->assertOk()->assertJsonPath('status', 1);
        }
        $onTheShelf = $this->stockLeft();

        foreach ([$this->aLiveStatusOf($move), 'delivered'] as $live) {
            $this->assertRefused($this->$move($order, $live));
            $this->assertSame($closed, $this->statusOf($order));
        }

        $this->assertSame($onTheShelf, $this->stockLeft(), 'nothing was taken off the shelf for an order that stays closed');
        $this->assertSame(self::OPENING, WalletTables::walletBalance($customer->id));
        $this->assertSame(0.0, (float) DB::table('deliveryman_wallets')->value('current_balance'));
    }

    /** Found on MariaDB with the shop and the customer at one moment: the order was confirmed, with its pieces back on the shelf. */
    #[DataProvider('theDoorsOfTheApps')]
    public function test_a_move_that_was_read_before_the_cancellation_does_not_write_over_it(string $move): void
    {
        [, $order] = $this->anOrderPaidFromTheWallet();
        $live = $this->aLiveStatusOf($move);
        // The customer's cancellation lands after the last question this request asks and before it writes.
        $guard = $this->createPartialMock(FulfillmentOrderGuard::class, ['statusChangeBlockedReason']);
        $guard->method('statusChangeBlockedReason')->willReturnCallback(static function () use ($order): ?string {
            DB::table('orders')->where('id', $order)->update(['order_status' => 'canceled']);

            return null;
        });
        $this->app->instance(FulfillmentOrderGuard::class, $guard);

        $answer = $this->$move($order, $live);

        $this->assertSame([0, 'canceled'], [$answer->json('success'), $this->statusOf($order)]);
    }

    /** The bulk screen says which order was left behind and why, as for every other refusal. */
    public function test_the_bulk_screen_skips_it_and_says_why(): void
    {
        [, $order] = $this->anOrderPaidBack();

        $this->postJson('/admin/orders/bulk-status', ['ids' => [$order], 'order_status' => 'confirmed'])->assertOk()
            ->assertJson(['updated' => 0, 'skipped' => [['id' => $order, 'reason' => self::NOT_REOPENED]]]);
    }

    /** The refusal does not wait for the setting that paid, and neither does the only payment made as shipped, a counter sale's. */
    #[DataProvider('everyDoor')]
    public function test_it_is_refused_under_every_setting(string $move): void
    {
        [, $order] = $this->anOrderPaidFromTheWallet();
        DB::table('orders')->where('id', $order)->update(['order_type' => 'POS', 'payment_method' => 'wallet']);
        $this->underRule(WhenACancellationRefundsTheWallet::MANUAL_AS_TODAY);
        $this->moveAsTheAdministrator($order, 'canceled')->assertOk();
        $this->assertSame(1, DB::table('wallet_transactions')->where('reference', 'pos_order_cancel_' . $order)->count());

        foreach ([
            WhenACancellationRefundsTheWallet::MANUAL_AS_TODAY,
            WhenACancellationRefundsTheWallet::WALLET_PAYMENTS_ONLY,
            WhenACancellationRefundsTheWallet::EVERY_PAID_CANCELLATION,
        ] as $rule) {
            $this->underRule($rule);
            $this->assertRefused($this->$move($order, $this->aLiveStatusOf($move)));
        }
    }

    /** Nothing was given back when it was cancelled, so there is nothing it could be given back twice, and it is moved as it always was. */
    #[DataProvider('everyDoor')]
    public function test_an_order_cancelled_while_nothing_was_given_back_is_reopened_as_ever(string $move): void
    {
        [$customer, $order] = $this->anOrderPaidFromTheWallet();
        $this->underRule(WhenACancellationRefundsTheWallet::MANUAL_AS_TODAY);
        $this->moveAsTheAdministrator($order, 'canceled')->assertOk();

        $answer = $this->$move($order, $this->aLiveStatusOf($move))->assertOk();

        $this->assertNotSame(self::NOT_REOPENED, $answer->json('message'));
        $this->assertSame($this->aLiveStatusOf($move), $this->statusOf($order));
        $this->assertSame(self::OPENING - 100, WalletTables::walletBalance($customer->id));
    }

    /** `wallet_transactions` has no index on the reference: an ordinary move must not read the ledger to be told that it may go ahead. */
    #[DataProvider('everyDoor')]
    public function test_an_ordinary_move_never_asks_the_ledger(string $move): void
    {
        [, $order] = $this->anOrderPaidFromTheWallet();
        $asked = 0;
        DB::listen(static function ($query) use (&$asked): void {
            $asked += (int) (str_contains($query->sql, 'wallet_transactions') && str_contains($query->sql, 'reference'));
        });

        $this->$move($order, $move === 'moveAsTheCourier' ? 'out_for_delivery' : 'processing')->assertOk();

        $this->assertSame($move === 'moveAsTheCourier' ? 'out_for_delivery' : 'processing', $this->statusOf($order));
        $this->assertSame(0, $asked);
    }

    // ---- a cancellation that lands between the question and the move ---------------------------------------------------------------------

    /** Runs something once, in the instant before the next statement that would move an order. */
    private function justBeforeTheNextMove(Closure $something): void
    {
        $done = false;
        DB::connection()->beforeExecuting(static function (string $sql) use (&$done, $something): void {
            if (!$done && preg_match('/^update .orders. set .*order_status/', $sql) === 1) {
                $done = true;
                $something();
            }
        });
    }

    private function cancelItNow(int $order): void
    {
        app(CancellationRefund::class)->claimAndPay(
            order: Order::findOrFail($order),
            status: 'canceled',
            channel: WhenADeliveryNeedsItsMoneyFirst::ADMIN_PANEL,
        );
    }

    /** @return array<string, array{0: string, 1: string}> the moves that are claimed: every move of a panel, and a delivery from anywhere */
    public static function everyClaimedMove(): array
    {
        $cases = ['the admin panel, a live status' => ['moveAsTheAdministrator', 'processing'], 'the vendor panel, a live status' => ['moveAsTheSeller', 'processing']];
        foreach (self::everyDoor() as $door => [$move]) {
            $cases["{$door}, a delivery"] = [$move, 'delivered'];
        }

        return $cases;
    }

    #[DataProvider('everyClaimedMove')]
    public function test_a_cancellation_that_paid_in_between_is_not_written_over(string $move, string $live): void
    {
        [$customer, $order] = $this->anOrderPaidFromTheWallet();
        $this->justBeforeTheNextMove(fn () => $this->cancelItNow($order));

        $answer = $this->$move($order, $live);

        $this->assertRefused($answer);
        $this->assertSame('canceled', $this->statusOf($order));
        $this->assertSame(self::OPENING, WalletTables::walletBalance($customer->id));
        $this->assertSame(0, DB::table('order_status_histories')->where('order_id', $order)->where('status', $live)->count());
    }

    /** What a panel had taken off the shelf before the move was refused is put back: a closed order holds no stock. */
    #[DataProvider('thePanels')]
    public function test_the_shelf_is_left_as_the_cancellation_left_it(string $move): void
    {
        [, $order] = $this->anOrderPaidFromTheWallet();
        $this->moveAsTheAdministrator($order, 'failed')->assertOk();
        $onTheShelf = $this->stockLeft();
        $this->justBeforeTheNextMove(fn () => $this->cancelItNow($order));

        $this->assertRefused($this->$move($order, 'processing'));

        $this->assertSame('canceled', $this->statusOf($order));
        $this->assertSame($onTheShelf, $this->stockLeft());
        $this->assertSame(0, (int) DB::table('order_details')->where('order_id', $order)->value('is_stock_decreased'));
    }

    /** Closed in between with nothing given back: the move goes ahead, as it would have done had it been asked for a moment later. */
    #[DataProvider('thePanels')]
    public function test_an_order_closed_in_between_with_nothing_given_back_is_moved_as_ever(string $move): void
    {
        $this->underRule(WhenACancellationRefundsTheWallet::MANUAL_AS_TODAY);
        [, $order] = $this->anOrderPaidFromTheWallet();
        $this->justBeforeTheNextMove(fn () => $this->cancelItNow($order));

        $this->$move($order, 'processing')->assertOk()->assertJsonPath('status', 1);

        $this->assertSame('processing', $this->statusOf($order));
    }

    /** @return array<string, array{0: string}> */
    public static function thePanels(): array
    {
        return ['the admin panel' => ['moveAsTheAdministrator'], 'the vendor panel' => ['moveAsTheSeller']];
    }

    // ---- the four desks -----------------------------------------------------------------------------------------------------------------

    private function aRequestOn(User $customer, int $order): int
    {
        return DB::table('refund_requests')->insertGetId([
            'order_id' => $order, 'order_details_id' => DB::table('order_details')->where('order_id', $order)->value('id'),
            'customer_id' => $customer->id, 'product_id' => self::SHOP, 'status' => 'pending', 'amount' => 100,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @return array<string, array{0: string, 1: int, 2: string}> the desk, and how it answers a refusal */
    public static function everyDesk(): array
    {
        return [
            'the admin\'s' => ['decideAsTheAdministrator', 200, 'error'],
            'the vendor panel\'s' => ['decideAsTheVendor', 200, 'error'],
            'seller API v2\'s' => ['decideThroughSellerApiV2', 302, 'message'],
            'seller API v3\'s' => ['decideThroughSellerApiV3', 403, 'message'],
        ];
    }

    private function decideAsTheAdministrator(int $request, string $decision): TestResponse
    {
        $this->leaveTheCheckoutBehind();

        return $this->actingAs(Admin::findOrFail(1), 'admin')->postJson(self::UPDATE_REFUND_STATUS, [
            'id' => $request, 'refund_status' => $decision, 'payment_method' => 'customer_wallet', 'payment_info' => 'wallet',
            'approved_note' => 'agreed', 'rejected_note' => 'not agreed',
        ]);
    }

    private function decideAsTheVendor(int $request, string $decision): TestResponse
    {
        $this->leaveTheCheckoutBehind();

        return $this->actingAs(Seller::findOrFail(self::SHOP), 'seller')->postJson('/vendor/refund/update-status', [
            'id' => $request, 'refund_status' => $decision, 'approved_note' => 'agreed', 'rejected_note' => 'not agreed',
        ]);
    }

    private function decideThroughSellerApiV2(int $request, string $decision): TestResponse
    {
        return $this->asTheSellersApp()->postJson('/api/v2/seller/refund/refund-status-update', [
            'refund_request_id' => $request, 'refund_status' => $decision, 'note' => 'decided',
        ]);
    }

    private function decideThroughSellerApiV3(int $request, string $decision): TestResponse
    {
        return $this->asTheSellersApp()->postJson('/api/v3/seller/refund/refund-status-update', [
            'refund_request_id' => $request, 'refund_status' => $decision, 'note' => 'decided',
        ]);
    }

    /** 200 of a customer's money used to come out of one payment of 100 here: the cancellation's and the desk's. */
    #[DataProvider('everyDesk')]
    public function test_no_desk_marks_a_request_on_it_refunded(string $desk, int $status, string $field): void
    {
        [$customer, $order] = $this->anOrderPaidBack();
        $request = $this->aRequestOn($customer, $order);

        $this->$desk($request, 'refunded')->assertStatus($status)->assertExactJson([$field => self::NOT_REFUNDED]);

        $this->assertSame('pending', DB::table('refund_requests')->where('id', $request)->value('status'));
        $this->assertSame(self::OPENING, WalletTables::walletBalance($customer->id), 'paid back once');
        $this->assertSame([0, 0], [DB::table('refund_transactions')->count(), DB::table('refund_statuses')->count()], 'nothing of the decision was kept');
    }

    #[DataProvider('everyDesk')]
    public function test_the_same_request_can_still_be_rejected(string $desk): void
    {
        [$customer, $order] = $this->anOrderPaidBack();
        $request = $this->aRequestOn($customer, $order);

        $this->$desk($request, 'rejected')->assertOk()->assertJsonMissingPath('error');

        $this->assertSame('rejected', DB::table('refund_requests')->where('id', $request)->value('status'));
        $this->assertSame(self::OPENING, WalletTables::walletBalance($customer->id));
    }

    /** As shipped, a website order's cancellation gives nothing back, and the desk is where a person does: it must go on working. */
    #[DataProvider('everyDesk')]
    public function test_a_request_on_an_order_its_cancellation_did_not_pay_is_marked_as_ever(string $desk): void
    {
        [$customer, $order] = $this->anOrderPaidFromTheWallet();
        $this->underRule(WhenACancellationRefundsTheWallet::MANUAL_AS_TODAY);
        $this->moveAsTheAdministrator($order, 'canceled')->assertOk();
        $request = $this->aRequestOn($customer, $order);

        $this->$desk($request, 'refunded')->assertOk()->assertJsonMissingPath('error');

        $this->assertSame('refunded', DB::table('refund_requests')->where('id', $request)->value('status'));
        $this->assertSame(
            $desk === 'decideAsTheAdministrator' ? self::OPENING : self::OPENING - 100,
            WalletTables::walletBalance($customer->id),
            'only the admin\'s desk moves money, and it paid what the cancellation had not',
        );
    }

    /** Marked twice, a request is refused by its own claim, in the words it always was. */
    #[DataProvider('everyDesk')]
    public function test_a_request_already_refunded_is_answered_as_ever(string $desk): void
    {
        [$customer, $order] = $this->anOrderPaidFromTheWallet();
        $request = $this->aRequestOn($customer, $order);
        $this->$desk($request, 'refunded')->assertOk();
        $standing = WalletTables::walletBalance($customer->id);

        $second = $this->$desk($request, 'refunded');

        $this->assertStringNotContainsString(self::NOT_REFUNDED, (string) $second->getContent());
        $this->assertSame($standing, WalletTables::walletBalance($customer->id));
    }
}
