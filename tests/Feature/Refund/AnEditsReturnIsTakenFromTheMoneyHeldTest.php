<?php

namespace Tests\Feature\Refund;

use App\Models\Order;
use App\Models\User;
use App\Services\Refund\WhenACancellationRefundsTheWallet;
use App\Services\Settlement\DeliverySettlement;
use Illuminate\Database\Connection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\Refund\SellsPaysEditsAndGivesBack;

/**
 * An order of 100 is paid in advance, edited down to 60 and delivered. The 100 lie with the platform from the checkout on, so the 40 the customer gets back come
 * out of them, whoever sold the goods and whichever panel gives them back, and the delivery finds exactly the 60 that are left.
 *
 * The seller's panel used to take the 40 out of the shop's earnings, which had never been given them: the shop was paid 20 for goods of 60. The administrator's
 * took them from nobody when a shop had sold. Either way 40 stayed pending on the platform for ever, and a due that was paid through a gateway put the whole
 * order there a second time.
 */
class AnEditsReturnIsTakenFromTheMoneyHeldTest extends ApiAddressTestCase
{
    use SellsPaysEditsAndGivesBack;

    private const ADDED_BY_ANOTHER_SESSION = 25.0;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-20 09:00:00');
        $this->buildASaleAndWhatCanHappenToItsMoney();
        $this->theRecordOfPaymentsIsInstalled();
        $this->aReferralRowRemembersTheNoticeOfADelivery();
        $this->underRule(WhenACancellationRefundsTheWallet::WALLET_PAYMENTS_ONLY);
        $this->anAccountFor('SA', $this->aCompanyIn('SA')->id);
        $this->theShopConvertsAtTheRateOfTheDay('SAR', 2);
        $this->theRateOfBecomes('SAR', 1.0);
    }

    protected function tearDown(): void
    {
        $this->dropASaleAndWhatCanHappenToItsMoney();
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return iterable<string, array{0: string, 1: string, 2: string}> */
    public static function whoSoldAndWhoGivesBack(): iterable
    {
        yield 'the platform sold, and gives it to the wallet' => ['admin', 'admin', 'wallet'];
        yield 'the platform sold, and hands it over itself' => ['admin', 'admin', 'manually'];
        yield 'a shop sold, and the platform gives it to the wallet' => ['vendor', 'admin', 'wallet'];
        yield 'a shop sold, and the platform hands it over itself' => ['vendor', 'admin', 'manually'];
        yield 'a shop sold, and gives it to the wallet' => ['vendor', 'vendor', 'wallet'];
    }

    // ---- a return -------------------------------------------------------------------------------------------------------------------------

    #[DataProvider('whoSoldAndWhoGivesBack')]
    public function test_the_delivery_finds_exactly_what_is_left_of_the_order(string $soldBy, string $givenBy, string $method): void
    {
        [$customer, $orderId] = $this->aHundredEditedDownToSixty($soldBy);
        $this->assertTheBooksAre(held: 100, platform: 0, shop: 0);

        $this->giveBackWhatTheEditLeft($orderId, $givenBy, $method);
        $this->assertTheBooksAre(held: 60, platform: 0, shop: 0);

        $this->moveAsTheAdministrator($orderId, 'delivered')->assertOk();
        $this->assertTheBooksAre(held: 0, platform: $soldBy === 'admin' ? 60 : 0, shop: $soldBy === 'admin' ? 0 : 60);
        $this->assertSame($method === 'wallet' ? 40.0 : 0.0, $this->creditedTo($customer));
    }

    /** Only the shop says that the customer has it, so what it handed over is not paid to the shop by itself: it stays where it can be seen. */
    public function test_what_a_shop_says_it_handed_over_itself_stays_with_the_platform(): void
    {
        [, $orderId] = $this->aHundredEditedDownToSixty('vendor');

        $this->giveBackWhatTheEditLeft($orderId, 'vendor', 'manually');
        $this->moveAsTheAdministrator($orderId, 'delivered')->assertOk();

        $this->assertTheBooksAre(held: 40, platform: 0, shop: 60);
    }

    /** The courier's app does not ask whether a return is still open. The delivery has then taken the whole 100 out, so there is nothing to take it from. */
    #[DataProvider('whoSoldAndWhoGivesBack')]
    public function test_a_return_that_is_given_after_the_delivery_moves_no_total(string $soldBy, string $givenBy, string $method): void
    {
        [$customer, $orderId] = $this->aHundredEditedDownToSixty($soldBy);
        $this->deliverItWithTheReturnStillOpen($orderId);

        $this->giveBackWhatTheEditLeft($orderId, $givenBy, $method);

        $this->assertTheBooksAre(held: 0, platform: $soldBy === 'admin' ? 60 : 0, shop: $soldBy === 'admin' ? 0 : 60);
        $this->assertSame($method === 'wallet' ? 40.0 : 0.0, $this->creditedTo($customer));
    }

    // ---- an order that was never held -----------------------------------------------------------------------------------------------------

    /** @return iterable<string, array{0: string, 1: bool, 2: string}> */
    public static function whoGivesBackABankTransferAndWhen(): iterable
    {
        foreach (['inhouse_shipping' => 'the platform ships', 'sellerwise_shipping' => 'the shop ships'] as $shipping => $said) {
            yield "{$said}, and the platform gives it back before the delivery" => ['admin', true, $shipping];
            yield "{$said}, and the shop gives it back before the delivery" => ['vendor', true, $shipping];
            yield "{$said}, and the platform gives it back after the delivery" => ['admin', false, $shipping];
            yield "{$said}, and the shop gives it back after the delivery" => ['vendor', false, $shipping];
        }
    }

    #[DataProvider('whoGivesBackABankTransferAndWhen')]
    public function test_a_bank_transfer_was_never_held_and_pays_the_shop_the_goods_that_are_left(string $givenBy, bool $beforeTheDelivery, string $shipping): void
    {
        [$customer, $orderId] = $this->aHundredEditedDownToSixty('vendor');
        DB::table('orders')->where('id', $orderId)->update(['shipping_responsibility' => $shipping]);
        $this->itWasPaidByBankTransfer($orderId);

        if ($beforeTheDelivery) {
            $this->giveBackWhatTheEditLeft($orderId, $givenBy);
            $this->assertTheBooksAre(held: 0, platform: 0, shop: 0);
        }
        $this->deliverItWithTheReturnStillOpen($orderId);
        if (!$beforeTheDelivery) {
            $this->giveBackWhatTheEditLeft($orderId, $givenBy);
        }

        $this->assertTheBooksAre(held: 0, platform: 0, shop: 60);
        $this->assertSame(40.0, $this->creditedTo($customer));
    }

    // ---- an order that was paid only in part ----------------------------------------------------------------------------------------------

    /** @return iterable<string, array{0: string, 1: float, 2: float, 3: string}> */
    public static function whatWasPaidOfTheHundred(): iterable
    {
        foreach (['admin' => 'the platform sold', 'vendor' => 'a shop sold'] as $soldBy => $said) {
            yield "{$said}, and more was paid than it costs now" => [$soldBy, 75.0, 15.0, 'paid'];
            yield "{$said}, and just what it costs now was paid" => [$soldBy, 60.0, 0.0, 'paid'];
            yield "{$said}, and less was paid than it costs now" => [$soldBy, 50.0, 0.0, 'unpaid'];
        }
    }

    /** What was never paid is never given back: the return is measured from what the payment covered, not from what the order used to cost. */
    #[DataProvider('whatWasPaidOfTheHundred')]
    public function test_an_order_paid_in_part_gives_back_only_what_was_paid_beyond_it(string $soldBy, float $paid, float $givenBack, string $status): void
    {
        [$customer, $orderId, , [$kept]] = $this->anOrderOfAHundred($soldBy);
        DB::table('order_payment_shares')->where('order_id', $orderId)->update(['covered_amount' => $paid, 'covered_in_all' => $paid, 'payment_amount' => $paid]);
        DB::table('payment_requests')->update(['payment_amount' => $paid]);
        DB::table('orders')->where('id', $orderId)->update(['payment_status' => 'unpaid', 'order_status' => 'pending']);

        $this->editItTo($orderId, [$kept => 1], $soldBy);
        $order = Order::query()->findOrFail($orderId);
        $this->assertSame([$givenBack, $status], [(float) $order->edit_return_amount, $order->payment_status]);

        if ($givenBack > 0) {
            $this->giveBackWhatTheEditLeft($orderId, $soldBy);
        }
        $this->assertSame($givenBack, $this->creditedTo($customer));
        $this->assertSame(60.0, (float) Order::query()->findOrFail($orderId)->order_amount);
    }

    // ---- a due ----------------------------------------------------------------------------------------------------------------------------

    /** @return iterable<string, array{0: string, 1: string}> */
    public static function whoSoldAndHowTheDueIsPaid(): iterable
    {
        foreach (['admin' => 'the platform sold', 'vendor' => 'a shop sold'] as $soldBy => $said) {
            yield "{$said}, and a gateway takes the due" => [$soldBy, 'gateway'];
            yield "{$said}, and the wallet pays the due" => [$soldBy, 'wallet'];
        }
    }

    #[DataProvider('whoSoldAndHowTheDueIsPaid')]
    public function test_a_due_adds_what_was_paid_and_the_delivery_takes_all_of_it_out(string $soldBy, string $paidBy): void
    {
        [$customer, $orderId, , [$kept, $second]] = $this->anOrderOfAHundred($soldBy);
        $this->editItTo($orderId, [$kept => 2, $second => 1], $soldBy);

        $this->theDueIsPaid($customer, $orderId, $paidBy);
        $this->assertTheBooksAre(held: 160, platform: 0, shop: 0);

        $this->moveAsTheAdministrator($orderId, 'delivered')->assertOk();
        $this->assertTheBooksAre(held: 0, platform: $soldBy === 'admin' ? 160 : 0, shop: $soldBy === 'admin' ? 0 : 160);
    }

    #[DataProvider('whoSoldAndHowTheDueIsPaid')]
    public function test_a_due_of_an_order_that_was_never_held_is_not_held_either(string $soldBy, string $paidBy): void
    {
        [$customer, $orderId, , [$kept, $second]] = $this->anOrderOfAHundred($soldBy);
        $this->itWasPaidByBankTransfer($orderId);
        $this->editItTo($orderId, [$kept => 2, $second => 1], $soldBy);

        $this->theDueIsPaid($customer, $orderId, $paidBy);

        $this->assertTheBooksAre(held: 0, platform: 0, shop: 0);
    }

    // ---- two sessions at one moment -------------------------------------------------------------------------------------------------------

    /** @return iterable<string, array{0: string, 1: string}> */
    public static function whoGivesBack(): iterable
    {
        yield 'the administrator' => ['admin', 'admin'];
        yield 'the administrator, for a shop' => ['vendor', 'admin'];
        yield 'the shop' => ['vendor', 'vendor'];
    }

    #[DataProvider('whoGivesBack')]
    public function test_a_return_keeps_what_another_session_adds_while_it_is_given(string $soldBy, string $givenBy): void
    {
        [, $orderId] = $this->aHundredEditedDownToSixty($soldBy);
        $added = $this->anotherSessionAddsBeforeEveryWriteOf('admin_wallets', 'pending_amount');

        $this->giveBackWhatTheEditLeft($orderId, $givenBy);

        $this->assertGreaterThan(0.0, $added());
        $this->assertTheBooksAre(held: 60 + $added(), platform: 0, shop: 0);
    }

    /** @return iterable<string, array{0: string, 1: string, 2: string}> */
    public static function whoseSaleTheDeskRefunds(): iterable
    {
        yield 'a sale of the platform' => ['admin', 'admin_wallets', 'inhouse_earning'];
        yield 'a sale of a shop' => ['vendor', 'seller_wallets', 'total_earning'];
    }

    #[DataProvider('whoseSaleTheDeskRefunds')]
    public function test_a_refund_keeps_what_another_session_adds_while_the_desk_pays_it(string $soldBy, string $table, string $total): void
    {
        [$customer, $orderId, [$line]] = $this->anOrderOfAHundred($soldBy);
        $this->moveAsTheAdministrator($orderId, 'delivered')->assertOk();
        $this->assertSame(100.0, (float) DB::table($table)->sum($total));
        $added = $this->anotherSessionAddsBeforeEveryWriteOf($table, $total);

        $this->refundThroughTheDesk($customer, [$line]);

        $this->assertGreaterThan(0.0, $added());
        $this->assertSame(60.0, $this->creditedTo($customer));
        $this->assertSame(40.0 + $added(), (float) DB::table($table)->sum($total));
    }

    // ---- the world ------------------------------------------------------------------------------------------------------------------------

    /** @return array{0: User, 1: int, 2: list<int>, 3: list<int>} who bought, the order, its lines and the products on them: 60 and 40 */
    private function anOrderOfAHundred(string $soldBy): array
    {
        $products = $this->productsAt([60, 40], $soldBy);
        [$customer, $orderId, $lines] = $this->payFrom('SA', $products, 'TXN-1', self::GATEWAY, 'SAR');

        return [$customer, $orderId, $lines, $products];
    }

    /** @return array{0: User, 1: int, 2: list<int>, 3: list<int>} */
    private function aHundredEditedDownToSixty(string $soldBy): array
    {
        $sale = [, $orderId, , [$kept]] = $this->anOrderOfAHundred($soldBy);
        $this->editItTo($orderId, [$kept => 1], $soldBy);

        return $sale;
    }

    /** What the checkout leaves for one: the platform's bank has the money, and neither a row on hold nor anything pending is written. */
    private function itWasPaidByBankTransfer(int $orderId): void
    {
        DB::table('orders')->where('id', $orderId)->update(['payment_method' => 'offline_payment']);
        DB::table('order_transactions')->where('order_id', $orderId)->delete();
        DB::table('admin_wallets')->update(['pending_amount' => 0]);
    }

    private function deliverItWithTheReturnStillOpen(int $orderId): void
    {
        DB::table('orders')->where('id', $orderId)->update(['order_status' => 'delivered']);
        app(DeliverySettlement::class)->settle(order: Order::query()->findOrFail($orderId), receivedBy: 'admin');
    }

    /** A gateway confirms its payment twice, as gateways do. */
    private function theDueIsPaid(User $customer, int $orderId, string $paidBy): void
    {
        if ($paidBy === 'gateway') {
            $this->payTheDueByGateway($customer, $orderId, 'TXN-DUE', 'SAR', confirmations: 2);

            return;
        }

        DB::table('users')->where('id', $customer->id)->update(['wallet_balance' => 1000]);
        $this->payTheDueFromTheWallet($customer, $orderId);
    }

    /**
     * Directly before each statement that writes this total, another session has added to it: a total worked out from an earlier read writes over that.
     *
     * @return callable(): float how much was added by then
     */
    private function anotherSessionAddsBeforeEveryWriteOf(string $table, string $total): callable
    {
        $added = 0.0;
        $isAdding = false;
        DB::connection()->beforeExecuting(
            static function (string $query, array $bindings, Connection $connection) use ($table, $total, &$added, &$isAdding): void {
                if ($isAdding || preg_match('/^update [`"]' . $table . '[`"].*[`"]' . $total . '[`"] =/', $query) !== 1) {
                    return;
                }
                $isAdding = true;
                $connection->table($table)->increment($total, self::ADDED_BY_ANOTHER_SESSION);
                $added += self::ADDED_BY_ANOTHER_SESSION;
                $isAdding = false;
            },
        );

        return static function () use (&$added): float {
            return $added;
        };
    }

    private function aReferralRowRemembersTheNoticeOfADelivery(): void
    {
        if (!Schema::hasColumn('referral_customers', 'delivered_notify')) {
            Schema::table('referral_customers', static fn (Blueprint $table) => $table->boolean('delivered_notify')->default(false));
        }
    }

    private function assertTheBooksAre(float $held, float $platform, float $shop): void
    {
        $this->assertSame(
            ['held for orders on the way' => $held, 'earned by the platform' => $platform, 'earned by the shop' => $shop],
            [
                'held for orders on the way' => (float) DB::table('admin_wallets')->sum('pending_amount'),
                'earned by the platform' => (float) DB::table('admin_wallets')->sum('inhouse_earning'),
                'earned by the shop' => (float) DB::table('seller_wallets')->sum('total_earning'),
            ],
        );
    }
}
