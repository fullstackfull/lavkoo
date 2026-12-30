<?php

namespace Tests\Feature\Fulfillment;

use App\Http\Controllers\Admin\Order\OrderController as AdminOrderController;
use App\Http\Controllers\RestAPI\v1\OrderController as CustomerOrderController;
use App\Http\Controllers\RestAPI\v2\seller\OrderController as SellerApiV2OrderController;
use App\Http\Controllers\RestAPI\v3\seller\OrderController as SellerApiV3OrderController;
use App\Http\Controllers\Vendor\Order\OrderController as VendorOrderController;
use App\Models\Order;
use App\Models\Seller;
use App\Services\Payments\WhatTheCourierCollects;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsReferralRewardWorld;
use Tests\TestCase;

/**
 * A seller may record that money came in. Un-recording it is the admin's, and the older seller app never asked.
 *
 * Four surfaces write `orders.payment_status`, and three of them belong to the same actor -- the shop. Two of those three refuse to put a
 * PAID order back to unpaid: `Vendor\Order\OrderController::updatePaymentStatus` with its own sentence, and
 * `RestAPI\v3\seller\OrderController` with `$order['payment_status'] == 'paid' && $request['payment_status'] != 'paid'`. The third,
 * `RestAPI\v2\seller\OrderController::update_payment_status`, validated the word, scoped the lookup to the seller, and then wrote
 * whichever of the two was posted. The admin's own right to do it is a deliberate role difference, asserted below so this change cannot be
 * read as having tightened every surface. What the admin's half OWES, because it is the only surface that can take a recorded payment
 * back out of the record, is a line saying who did it: that is
 * {@see \Tests\Feature\Security\AnOrderUnPaidByHandRecordsItselfTest}, and the reason the power stays is in
 * {@see \App\Services\Fulfillment\OrderPaymentStatusByHand}.
 *
 * **What an un-paid order costs, in the two places that read the column and act on it.**
 *
 *  - The customer loses the download they paid for. `RestAPI\v1\OrderController::digital_product_download()` answers
 *    `Payment_must_be_confirmed_first` to any order whose `payment_status !== 'paid'`, before it looks at the file, the buyer or the OTP.
 *    That is driven here, in the unpaid direction, so the cost is measured rather than described.
 *  - A third-party courier is dispatched to collect the whole order amount in cash on an order already paid by card. `OrderManager` works
 *    the figure out as `$order->payment_status === 'paid' ? 0 : (float) $order->order_amount`, so the buyer is asked to pay a second time
 *    at the door by a courier the platform cannot recall.
 *
 * **What is deliberately NOT changed, and the reason is the opposite of this one.** v2 also lets a seller mark a cash-on-delivery order
 * paid BEFORE it is delivered, which v3 refuses. That is v2's workflow and not an oversight:
 * {@see \App\Services\Payments\WhenADeliveryNeedsItsMoneyFirst} says v2 is the one channel that refuses to deliver any unpaid order, cash
 * included, "and the same app has `update-payment-status` to record the cash with". Adding v3's refusal there would deadlock every COD
 * delivery on the legacy app. Pinned below so a later reader does not close it by symmetry. Card #305 asked for that symmetry and was
 * corrected rather than taken; the asymmetry is filed as a role difference, with this reason, in
 * {@see \Tests\Unit\Ci\EverySellerApiAndWebRefusalOneSideMakesAloneIsReadTest}.
 */
class APaidOrderIsNotPutBackToUnpaidTest extends TestCase
{
    use BuildsReferralRewardWorld;

    /** A card payment the gateway captured: the money is in, and nothing about a delivery is going to put it back. */
    private const PAID_ORDER = 520;

    private const SELLER_V2_TOKEN = 'characterization-fixture-seller-token-0001';

    /** The three surfaces that belong to the shop. The admin is not one of them, and is asserted on its own. */
    public static function theSurfacesThatBelongToTheShop(): array
    {
        return [
            'the vendor panel' => ['vendor panel'],
            'the seller app' => ['seller api v3'],
            'the older seller app' => ['seller api v2'],
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpReferralRewardWorld();
        $this->makeOrder(id: self::PAID_ORDER, attributes: [
            'order_status' => 'confirmed',
            'payment_status' => 'paid',
            'payment_method' => 'digital_payment',
            'seller_id' => self::SELLER_ID,
            'seller_is' => 'seller',
            'order_amount' => 240,
        ]);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    private function setThePaymentStatusThrough(string $surface, string $word)
    {
        return match ($surface) {
            'admin panel' => app(AdminOrderController::class)->updatePaymentStatus(
                Request::create('/admin/orders/payment-status', 'POST', ['id' => self::PAID_ORDER, 'payment_status' => $word]),
            ),
            'vendor panel' => $this->asTheVendor(fn () => app(VendorOrderController::class)->updatePaymentStatus(
                Request::create('/vendor/orders/payment-status', 'POST', ['id' => self::PAID_ORDER, 'payment_status' => $word]),
            )),
            'seller api v3' => app(SellerApiV3OrderController::class)->update_payment_status(
                $this->asTheSellerApp(Request::create('/api/v3/seller/orders/update-payment-status', 'POST', [
                    'order_id' => self::PAID_ORDER, 'payment_status' => $word,
                ])),
            ),
            'seller api v2' => app(SellerApiV2OrderController::class)->update_payment_status(
                Request::create('/api/v2/seller/orders/update-payment-status', 'POST', [
                    'order_id' => self::PAID_ORDER, 'payment_status' => $word,
                ], server: ['HTTP_AUTHORIZATION' => 'Bearer ' . self::SELLER_V2_TOKEN]),
            ),
        };
    }

    private function asTheSellerApp(Request $request): Request
    {
        $request['seller'] = Seller::find(self::SELLER_ID);

        return $request;
    }

    private function asTheVendor(callable $call)
    {
        $this->actingAs((new Seller())->forceFill(['id' => self::SELLER_ID, 'f_name' => 'Vendor']), 'seller');

        return $call();
    }

    private function theStatusOnRecord(): string
    {
        return (string) DB::table('orders')->where('id', self::PAID_ORDER)->value('payment_status');
    }

    #[DataProvider('theSurfacesThatBelongToTheShop')]
    public function test_no_surface_of_the_shops_puts_a_paid_order_back_to_unpaid(string $surface): void
    {
        $this->setThePaymentStatusThrough($surface, 'unpaid');

        $this->assertSame(
            'paid',
            $this->theStatusOnRecord(),
            $surface . ' took a payment the shop had received out of the record',
        );
    }

    #[DataProvider('theSurfacesThatBelongToTheShop')]
    public function test_each_surface_says_why_rather_than_answering_success(string $surface): void
    {
        $answer = $this->setThePaymentStatusThrough($surface, 'unpaid');
        $body = $answer->getData(true);

        $this->assertSame(
            0,
            $body['status'] ?? $body['success'] ?? null,
            $surface . ' answered a success to a write it did not make: ' . $answer->getContent(),
        );
    }

    /**
     * The sentence the reader sees, and the reason the two surfaces now ask for the SAME key. The vendor panel's own spelling --
     * `when_payment_status_paid_then_you_can_not_change_payment_status_paid_to_unpaid.` -- is in no language file, so `translate()`
     * answered the humanised English and WROTE that English into the reader's own file
     * ({@see getOrPutTranslateMessageValueByKey}). The key both now ask for has text in all seven locales and real Arabic in `sa`.
     */
    public function test_the_refusal_asks_for_a_key_the_locales_hold(): void
    {
        $key = 'when_payment_status_paid_then_you_can`t_change_payment_status_paid_to_unpaid';

        foreach ([
            'app/Http/Controllers/Vendor/Order/OrderController.php',
            'app/Http/Controllers/RestAPI/v2/seller/OrderController.php',
            'app/Http/Controllers/RestAPI/v3/seller/OrderController.php',
        ] as $path) {
            $source = (string) file_get_contents(base_path($path));

            $this->assertStringContainsString($key, $source, $path . ' asks for a spelling of its own');
            $this->assertStringNotContainsString(
                'paid_then_you_can_not_change',
                $source,
                $path . ' still asks for the key no locale holds',
            );
        }

        $english = include base_path('resources/lang/en/messages.php');
        $saudi = include base_path('resources/lang/sa/messages.php');

        $this->assertArrayHasKey($key, $english);
        $this->assertArrayHasKey($key, $saudi);
        $this->assertNotSame($english[$key], $saudi[$key], 'the Saudi reader is shown the English sentence');
    }

    /** The admin's right, which is the one real role difference on this action and is not touched by the refusal above. */
    public function test_the_admin_may_still_put_a_paid_order_back_to_unpaid(): void
    {
        $answer = $this->setThePaymentStatusThrough('admin panel', 'unpaid');

        $this->assertSame(1, $answer->getData(true)['status']);
        $this->assertSame('unpaid', $this->theStatusOnRecord());
    }

    /**
     * Recording the cash is what the three surfaces are for, and all three still do it. Anything but cash waits for the administration
     * ({@see OnlyTheAdministrationConfirmsATransferTest}), and v3 takes the cash of a delivered order only, so the order is both.
     */
    #[DataProvider('theSurfacesThatBelongToTheShop')]
    public function test_each_surface_still_records_a_payment(string $surface): void
    {
        DB::table('orders')->where('id', self::PAID_ORDER)->update([
            'payment_status' => 'unpaid', 'payment_method' => 'cash_on_delivery', 'order_status' => 'delivered',
        ]);

        $this->setThePaymentStatusThrough($surface, 'paid');

        $this->assertSame('paid', $this->theStatusOnRecord(), $surface . ' stopped recording a payment it has always recorded');
    }

    /**
     * Asking for the word the order already holds is not a write to refuse: the two API surfaces take it as the no-op it is.
     *
     * This is what the condition added to v2 was taken from -- v3's own `$order['payment_status'] == 'paid' && $request['payment_status']
     * != 'paid'`, which asks about the DIRECTION and not only the state. An app that re-posts `paid` is answered as it always was.
     */
    public function test_the_two_api_surfaces_take_a_repeat_of_paid_as_the_no_op_it_is(): void
    {
        foreach (['seller api v3', 'seller api v2'] as $surface) {
            $answer = $this->setThePaymentStatusThrough($surface, 'paid');
            $body = $answer->getData(true);

            $this->assertSame('paid', $this->theStatusOnRecord());
            $this->assertNotSame(
                0,
                $body['status'] ?? $body['success'] ?? null,
                $surface . ' refused a repeat of the word the order already holds: ' . $answer->getContent(),
            );
        }
    }

    /**
     * The vendor panel's rule is stricter than the one added to v2, it predates this change, and it is pinned so the difference is a
     * recorded choice rather than something a later reader harmonises away. It asks only `$order['payment_status'] == 'paid'`, so once an
     * order is paid that screen writes the column no more -- a repeat of `paid` included.
     */
    public function test_the_vendor_panel_writes_the_column_no_more_once_the_order_is_paid(): void
    {
        $answer = $this->setThePaymentStatusThrough('vendor panel', 'paid');

        $this->assertSame(0, $answer->getData(true)['status']);
        $this->assertSame('paid', $this->theStatusOnRecord());
    }

    /**
     * THE COST, driven: an order the column calls unpaid has no download, whatever the buyer paid.
     *
     * This is `RestAPI\v1\OrderController::digital_product_download()`'s first question, asked before the file, the buyer or the OTP, and
     * it is what a seller un-paying their own order did to the person who bought from them.
     */
    public function test_an_order_left_unpaid_has_no_download_for_the_customer_who_paid_for_it(): void
    {
        DB::table('order_details')->insert([
            'id' => 1, 'order_id' => self::PAID_ORDER, 'product_id' => 1, 'seller_id' => self::SELLER_ID,
            'digital_file_after_sell' => 'the-buyers-file.zip', 'qty' => 1,
        ]);
        DB::table('orders')->where('id', self::PAID_ORDER)->update(['payment_status' => 'unpaid']);

        $answer = app(CustomerOrderController::class)->digital_product_download(1, Request::create('/api/v1/digital-download/1', 'GET'));

        $this->assertSame(0, $answer->getData(true)['status']);
        $this->assertStringContainsString('ayment', (string) $answer->getData(true)['message']);
    }

    /**
     * The other reader of the column: what a courier company is told to collect. An order wrongly called unpaid sends somebody to the door to
     * collect money the buyer has already paid, so a paid order asks for nothing, and neither does a transfer that is still open.
     */
    public function test_the_cash_a_courier_is_sent_to_collect_is_read_from_this_column(): void
    {
        $toCollect = static fn (string $method, string $status): float => WhatTheCourierCollects::amountOf(
            order: (new Order())->forceFill(['payment_method' => $method, 'payment_status' => $status, 'order_amount' => 240, 'paid_amount' => 0]),
        );

        $this->assertSame(240.0, $toCollect('cash_on_delivery', 'unpaid'));
        $this->assertSame([0.0, 0.0, 0.0], [$toCollect('cash_on_delivery', 'paid'), $toCollect('digital_payment', 'paid'), $toCollect('offline_payment', 'unpaid')]);
    }

    /**
     * v2's own workflow, which looks like the same defect and is not. It is the one channel that refuses to deliver ANY unpaid order,
     * cash on delivery included, so marking the cash paid first is how a COD order is ever delivered on the legacy app. A refusal
     * copied from v3 here would deadlock it.
     */
    public function test_the_older_seller_app_still_records_cash_before_the_delivery_it_refuses_without(): void
    {
        DB::table('orders')->where('id', self::PAID_ORDER)->update([
            'payment_status' => 'unpaid', 'payment_method' => 'cash_on_delivery', 'order_status' => 'confirmed',
        ]);

        $this->setThePaymentStatusThrough('seller api v2', 'paid');

        $this->assertSame(
            'paid',
            $this->theStatusOnRecord(),
            'the legacy app can no longer record the cash, and it refuses to deliver a cash order without it',
        );
    }
}
