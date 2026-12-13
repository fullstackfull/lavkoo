<?php

namespace Tests\Feature\Fulfillment;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsReferralRewardWorld;
use Tests\TestCase;

/**
 * An order edited after it was placed owes money, or owes money back, and its status may not move until the office has settled that.
 *
 * Editing an order writes the difference to `orders.edit_due_amount` (the customer owes more) or `orders.edit_return_amount` (the shop
 * owes the customer), and the edit history records how and whether that difference was settled. Four surfaces write an order's status,
 * and the admin panel, the vendor panel and seller API v3 all refuse the move on the same four conditions. Seller API v2 --
 * `RestAPI\v2\seller\OrderController::order_detail_status`, the live legacy seller app's route -- reads neither column anywhere and
 * applied none of them.
 *
 * **Why v2's own, stricter rule does not cover them, which is the whole of this finding.** v2 is the one channel that refuses to deliver
 * an order whose `payment_status` is not `paid`, cash on delivery included ({@see \App\Services\Payments\WhenADeliveryNeedsItsMoneyFirst}).
 * That reads the ORIGINAL payment. An order paid and then edited keeps `payment_status = 'paid'` while the newly owed money sits in
 * `edit_due_amount` until `orderDueAmountMarkAsPaid` folds it into `order_amount` -- so a paid-then-edited order passed v2's rule, was
 * marked delivered, and the delivery settled the shop and the platform's commission with the edited amount never collected. And that rule
 * only ever looks at a move to `delivered`, so it says nothing about the other seven statuses, which is where the offline-payment
 * condition lives.
 *
 * The four conditions, in the order the three surfaces ask them:
 *
 *  1. an OFFLINE payment still unpaid -- the office has not confirmed the transfer, so no status moves;
 *  2. money newly owed, not by cash on delivery, and the due payment unpaid;
 *  3. money owed BACK, not by cash on delivery, and the return still pending;
 *  4. money newly owed by cash on delivery on an in-house shipment, and the move is to `delivered`.
 *
 * Each is driven here against all four surfaces, so v2 is held to its twins rather than to a rule written here, and the worst case is
 * driven to its consequence: with (2) in force, a delivery on v2 must leave the shop unsettled.
 */
class AnEditedOrdersMoneyIsSettledBeforeItMovesTest extends TestCase
{
    use BuildsReferralRewardWorld;

    private const ORDER = 610;

    /** @return array<string, array{0: string}> */
    public static function theFourSurfacesThatWriteAnOrdersStatus(): array
    {
        return [
            'the admin panel' => ['admin panel'],
            'the vendor panel' => ['vendor panel'],
            'the seller app' => ['seller api v3'],
            'the older seller app' => ['seller api v2'],
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpReferralRewardWorld();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    private function moveTheStatusThrough(string $surface, string $status)
    {
        return match ($surface) {
            'admin panel' => $this->deliverThroughAdminPanel(self::ORDER, $status),
            'vendor panel' => $this->deliverThroughVendorPanel(self::ORDER, $status),
            'seller api v3' => $this->deliverThroughSellerApiV3OrderDetailStatus(self::ORDER, $status),
            'seller api v2' => $this->deliverThroughSellerApiV2(self::ORDER, $status),
        };
    }

    /**
     * The order as it stands after an edit, with the edit history that says how the difference was settled.
     *
     * The history row carries the SAME figures as the order, because `Order::latestEditHistory()` matches only a row whose
     * `order_due_amount` or `order_return_amount` is above zero -- a history row left at the column defaults is no history at all, and
     * every one of these gates reads the order THROUGH that relation. Measured: with the figures left off, all four surfaces moved the
     * status and three of them looked like the defect this test is about.
     */
    private function anEditedOrder(array $order, array $history): void
    {
        $this->makeOrder(id: self::ORDER, attributes: $order + [
            'order_status' => 'confirmed',
            'payment_status' => 'paid',
            'payment_method' => 'digital_payment',
            'seller_id' => self::SELLER_ID,
            'seller_is' => 'seller',
            'order_amount' => 300,
        ]);

        DB::table('order_edit_histories')->insert($history + [
            'order_id' => self::ORDER,
            'order_due_amount' => $order['edit_due_amount'] ?? 0,
            'order_return_amount' => $order['edit_return_amount'] ?? 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function theStatusOnRecord(): string
    {
        return (string) DB::table('orders')->where('id', self::ORDER)->value('order_status');
    }

    #[DataProvider('theFourSurfacesThatWriteAnOrdersStatus')]
    public function test_an_offline_payment_the_office_has_not_confirmed_holds_every_status(string $surface): void
    {
        $this->anEditedOrder(
            order: ['payment_method' => 'offline_payment', 'payment_status' => 'unpaid'],
            history: ['order_due_payment_status' => 'paid'],
        );

        $this->moveTheStatusThrough($surface, 'out_for_delivery');

        $this->assertSame(
            'confirmed',
            $this->theStatusOnRecord(),
            $surface . ' moved an order whose offline payment the office has not confirmed',
        );
    }

    #[DataProvider('theFourSurfacesThatWriteAnOrdersStatus')]
    public function test_money_newly_owed_and_not_yet_paid_holds_every_status(string $surface): void
    {
        $this->anEditedOrder(
            order: ['edit_due_amount' => 50],
            history: ['order_due_payment_method' => 'digital_payment', 'order_due_payment_status' => 'unpaid'],
        );

        $this->moveTheStatusThrough($surface, 'out_for_delivery');

        $this->assertSame(
            'confirmed',
            $this->theStatusOnRecord(),
            $surface . ' moved an order owing 50 the office has not confirmed as paid',
        );
    }

    #[DataProvider('theFourSurfacesThatWriteAnOrdersStatus')]
    public function test_money_owed_back_and_not_yet_returned_holds_every_status(string $surface): void
    {
        $this->anEditedOrder(
            order: ['edit_return_amount' => 50],
            history: ['order_due_payment_method' => 'digital_payment', 'order_return_payment_status' => 'pending'],
        );

        $this->moveTheStatusThrough($surface, 'out_for_delivery');

        $this->assertSame(
            'confirmed',
            $this->theStatusOnRecord(),
            $surface . ' moved an order owing 50 back to the customer, still pending',
        );
    }

    /**
     * The cash-on-delivery shape, which is about the delivery itself: the courier is the one who collects the newly owed money, so the
     * order may not be called delivered until somebody says the cash came in.
     */
    #[DataProvider('theFourSurfacesThatWriteAnOrdersStatus')]
    public function test_cash_newly_owed_on_an_in_house_shipment_holds_the_delivery(string $surface): void
    {
        $this->anEditedOrder(
            order: [
                'payment_method' => 'cash_on_delivery',
                'edit_due_amount' => 50,
                'shipping_responsibility' => 'inhouse_shipping',
            ],
            history: ['order_due_payment_method' => 'cash_on_delivery', 'order_due_payment_status' => 'unpaid'],
        );

        $this->moveTheStatusThrough($surface, 'delivered');

        $this->assertSame(
            'confirmed',
            $this->theStatusOnRecord(),
            $surface . ' delivered an order whose newly owed cash nobody has recorded',
        );
    }

    /**
     * THE CONSEQUENCE, and the reason this is money rather than tidiness. Marking an order delivered settles the shop and the platform's
     * commission in the same handler. With money newly owed and unconfirmed, a delivery written on v2 paid the shop for an order that is
     * 50 short, and nothing afterwards says the 50 is owed -- the status says the order is done.
     */
    public function test_a_delivery_on_the_older_seller_app_settles_nothing_while_money_is_still_owed(): void
    {
        $this->anEditedOrder(
            order: ['edit_due_amount' => 50],
            history: ['order_due_payment_method' => 'digital_payment', 'order_due_payment_status' => 'unpaid'],
        );

        $this->moveTheStatusThrough('seller api v2', 'delivered');

        $this->assertSame('confirmed', $this->theStatusOnRecord());
        $this->assertSame(
            0,
            DB::table('order_transactions')->where('order_id', self::ORDER)->count(),
            'the shop was settled for an order that is still 50 short',
        );
        $this->assertSame(
            0.0,
            (float) (DB::table('seller_wallets')->where('seller_id', self::SELLER_ID)->value('total_earning') ?? 0),
            'the shop earned on an order that is still 50 short',
        );
    }

    /** An edited order whose difference HAS been settled still moves, on every surface: the gates are about the unsettled case. */
    #[DataProvider('theFourSurfacesThatWriteAnOrdersStatus')]
    public function test_an_edited_order_whose_money_is_settled_still_moves(string $surface): void
    {
        $this->anEditedOrder(
            order: ['edit_due_amount' => 50],
            history: ['order_due_payment_method' => 'digital_payment', 'order_due_payment_status' => 'paid'],
        );

        $this->moveTheStatusThrough($surface, 'out_for_delivery');

        $this->assertSame(
            'out_for_delivery',
            $this->theStatusOnRecord(),
            $surface . ' stopped moving an order whose edited money the office has already settled',
        );
    }

    /** And an order nobody edited is untouched by any of this, which is every order on a shipped installation. */
    #[DataProvider('theFourSurfacesThatWriteAnOrdersStatus')]
    public function test_an_order_nobody_edited_still_moves(string $surface): void
    {
        $this->anEditedOrder(order: [], history: []);

        $this->moveTheStatusThrough($surface, 'out_for_delivery');

        $this->assertSame(
            'out_for_delivery',
            $this->theStatusOnRecord(),
            $surface . ' stopped moving an ordinary order that was never edited',
        );
    }
}
