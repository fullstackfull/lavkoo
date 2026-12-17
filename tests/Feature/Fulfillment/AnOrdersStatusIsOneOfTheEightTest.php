<?php

namespace Tests\Feature\Fulfillment;

use App\Http\Controllers\Admin\Order\OrderController as AdminOrderController;
use App\Models\Order;
use App\Services\DeliveryManWalletService;
use App\Services\OrderStatusHistoryService;
use App\Services\Refund\RefundClaims;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsReferralRewardWorld;
use Tests\TestCase;

/**
 * `orders.order_status` holds one of eight words, and five of the seven surfaces that write it checked none.
 *
 * The five that asked nothing: the admin panel's `updateStatus`, the vendor panel's `updateStatus`, seller API v3's
 * `order_detail_status`, seller API v2's `order_detail_status`, and seller API v3's `updateOrderDetails` -- the seller app's combined
 * order edit, whose validator asked for `order_id` and `payment_status` and then wrote
 * `update(['order_status' => $request['order_status']])` with whatever arrived.
 *
 * The two that did ask, and whose narrower lists are role rules and stay: the admin's bulk action
 * (`confirmed, processing, out_for_delivery, delivered, canceled` -- the five that need no per-order input) and the courier's app
 * (`delivered, canceled, returned, out_for_delivery` -- the four a delivery person may set). Both are asserted here, unchanged, so this
 * change cannot be read as having widened them.
 *
 * What an unknown word costs is not a bad string in a column:
 *
 *  - the stock writers ask `in_array($status, ['returned', 'failed', 'canceled'])` and nothing else, so an unknown word is "not a
 *    restore" and the line's units are DEDUCTED a second time, as if the parcel had gone back out to a customer;
 *  - the same word is written into `order_details.delivery_status` for every line;
 *  - `OrderStatusEvent` fires with it as the key, before the write, so the customer is told something in a word nobody translated;
 *  - the order leaves every list the panels and both apps build, because all of them are built out of these eight;
 *  - and the person who typed it is answered `status_change_successfully`.
 *
 * The vocabulary is not invented here. It is what both panels' dropdowns offer, what the seller app's own
 * `order_details_repository.dart` offers, and what `OrderIntegrityPanel::ORDER_STATUSES` already called "the order status vocabulary the
 * shop writes". `CompatibilitySpec::ORDER_STATUSES` holds a ninth, `refunded`, and is left alone on purpose: that one declares what
 * production DATA may be found holding, and `refunded` is a refund-request status that nothing writes to this column.
 */
class AnOrdersStatusIsOneOfTheEightTest extends TestCase
{
    use BuildsReferralRewardWorld;

    private const ADMINS_ORDER = 201;

    private const SELLERS_ORDER = 202;

    /** A guest order of the same shop: `customer_id` holds a guest id and `is_guest` says so, so it has no users row and never had one. */
    private const GUEST_ORDER = 203;

    /** A customer order of the same shop whose account really was deleted: `is_guest` is 0 and the users row is gone. */
    private const ORDER_OF_A_DELETED_CUSTOMER = 204;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpReferralRewardWorld();
        $this->migrateReferralRewardGrants();

        $this->makeOrder(self::ADMINS_ORDER, ['order_status' => 'confirmed', 'payment_status' => 'unpaid']);
        $this->makeOrder(self::SELLERS_ORDER, $this->undeliveredVendorOrder());
        $this->makeOrder(self::GUEST_ORDER, $this->undeliveredVendorOrder() + ['customer_id' => 9001, 'is_guest' => 1, 'customer_type' => 'guest']);
        $this->makeOrder(self::ORDER_OF_A_DELETED_CUSTOMER, $this->undeliveredVendorOrder() + ['customer_id' => 9002, 'is_guest' => 0]);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /** Words a caller can post that are not one of the eight. Non-empty, so every one of the five surfaces must refuse them. */
    public static function wordsThatAreNotAStatus(): iterable
    {
        yield 'a word of its own'           => ['banana'];
        yield 'a real word mis-cased'       => ['Delivered'];
        yield 'a real word with a space'    => ['pending '];
        yield 'a status of another column'  => ['refunded'];
        yield 'a word with the right start' => ['delivered_today'];
    }

    #[DataProvider('wordsThatAreNotAStatus')]
    public function test_the_admin_panel_refuses_a_status_that_is_not_one_of_the_eight(string $word): void
    {
        $response = $this->deliverThroughAdminPanel(self::ADMINS_ORDER, $word);

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame(0, $response->getData(true)['status']);
        $this->assertSame('confirmed', $this->statusOf(self::ADMINS_ORDER), 'and the order did not move');
    }

    #[DataProvider('wordsThatAreNotAStatus')]
    public function test_the_vendor_panel_refuses_a_status_that_is_not_one_of_the_eight(string $word): void
    {
        $response = $this->deliverThroughVendorPanel(self::SELLERS_ORDER, $word);

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame(0, $response->getData(true)['status']);
        $this->assertSame('confirmed', $this->statusOf(self::SELLERS_ORDER));
    }

    #[DataProvider('wordsThatAreNotAStatus')]
    public function test_the_seller_apps_status_endpoint_refuses_a_status_that_is_not_one_of_the_eight(string $word): void
    {
        $response = $this->deliverThroughSellerApiV3OrderDetailStatus(self::SELLERS_ORDER, $word);

        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame('order_status', $response->getData(true)['errors'][0]['code']);
        $this->assertSame('confirmed', $this->statusOf(self::SELLERS_ORDER));
    }

    #[DataProvider('wordsThatAreNotAStatus')]
    public function test_the_older_seller_apis_status_endpoint_refuses_it_too(string $word): void
    {
        $response = $this->deliverThroughSellerApiV2(self::SELLERS_ORDER, $word);

        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame('order_status', $response->getData(true)['errors'][0]['code']);
        $this->assertSame('confirmed', $this->statusOf(self::SELLERS_ORDER));
    }

    #[DataProvider('wordsThatAreNotAStatus')]
    public function test_the_combined_order_edit_refuses_it_before_it_changes_anything(string $word): void
    {
        $response = $this->deliverThroughSellerApiV3UpdateOrderDetails(self::SELLERS_ORDER, $word);

        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame('order_status', $response->getData(true)['errors'][0]['code']);
        $this->assertSame('confirmed', $this->statusOf(self::SELLERS_ORDER));
        $this->assertSame('unpaid', (string) DB::table('orders')->where('id', self::SELLERS_ORDER)->value('payment_status'),
            'the refusal comes before the validator-passing payment_status is written, so one bad word changes nothing at all');
    }

    public function test_the_four_surfaces_that_must_have_a_status_refuse_an_empty_one(): void
    {
        $empty = $this->deliverThroughAdminPanel(self::ADMINS_ORDER, '');
        $this->assertSame(422, $empty->getStatusCode(), 'the admin panel reached the UPDATE with an empty string before this');

        $this->assertSame(422, $this->deliverThroughVendorPanel(self::SELLERS_ORDER, '')->getStatusCode());
        $this->assertSame(403, $this->deliverThroughSellerApiV3OrderDetailStatus(self::SELLERS_ORDER, '')->getStatusCode());
        $this->assertSame(403, $this->deliverThroughSellerApiV2(self::SELLERS_ORDER, '')->getStatusCode());

        $this->assertSame('confirmed', $this->statusOf(self::ADMINS_ORDER));
        $this->assertSame('confirmed', $this->statusOf(self::SELLERS_ORDER));
    }

    public function test_the_combined_order_edit_still_treats_no_status_as_leave_it_alone(): void
    {
        $request = Request::create('/api/v3/seller/orders/order-detail-info-update', 'POST', [
            'order_id' => self::SELLERS_ORDER, 'payment_status' => 'paid',
        ]);
        $request['seller'] = \App\Models\Seller::find(5);

        $response = app(\App\Http\Controllers\RestAPI\v3\seller\OrderController::class)->updateOrderDetails($request);

        $this->assertNotSame(403, $response->getStatusCode(), 'this endpoint also edits the delivery details, so an absent status is not an error');
        $this->assertSame('confirmed', $this->statusOf(self::SELLERS_ORDER), 'and it left the status where it was');
    }

    public function test_every_one_of_the_eight_is_still_written_by_the_admin_panel(): void
    {
        foreach (Order::ORDER_STATUSES as $status) {
            DB::table('orders')->where('id', self::ADMINS_ORDER)->update(['order_status' => 'confirmed']);

            $response = $this->deliverThroughAdminPanel(self::ADMINS_ORDER, $status);

            $this->assertSame(1, $response->getData(true)['status'], $status . ' is one of the eight');
            $this->assertSame($status, $this->statusOf(self::ADMINS_ORDER), $status . ' was written');
        }
    }

    public function test_the_three_seller_surfaces_still_write_a_real_status(): void
    {
        foreach ([
            'the status endpoint'      => fn () => $this->deliverThroughSellerApiV3OrderDetailStatus(self::SELLERS_ORDER, 'processing'),
            'the older status endpoint' => fn () => $this->deliverThroughSellerApiV2(self::SELLERS_ORDER, 'processing'),
            'the combined order edit'  => fn () => $this->deliverThroughSellerApiV3UpdateOrderDetails(self::SELLERS_ORDER, 'out_for_delivery'),
        ] as $surface => $drive) {
            DB::table('orders')->where('id', self::SELLERS_ORDER)->update(['order_status' => 'confirmed']);

            $response = $drive();

            $this->assertNotSame(403, $response->getStatusCode(), $surface . ' accepts a word of the eight');
            $this->assertNotSame('confirmed', $this->statusOf(self::SELLERS_ORDER), $surface . ' moved the status');
        }
    }

    /**
     * Both versions refuse a status change on an order whose customer account is gone, and the older one refused a great deal more than
     * that. `RestAPI/v2/seller/OrderController::order_detail_status` asked `empty($order->customer)` alone, and `Order::customer()` is
     * `belongsTo(User::class, 'customer_id')`: a guest order carries a guest id in that column, so the relation is null for every guest
     * order and the legacy app answered "customer account has been deleted" to a seller trying to move one. v3 has always asked
     * `!$order->is_guest && empty($order->customer)`.
     */
    public function test_the_older_seller_app_still_moves_a_guest_order(): void
    {
        $this->deliverThroughSellerApiV2(self::GUEST_ORDER, 'processing');

        $this->assertSame('processing', $this->statusOf(self::GUEST_ORDER), 'a guest order has no customer account to have been deleted');
    }

    public function test_the_seller_app_moves_a_guest_order_too(): void
    {
        $this->deliverThroughSellerApiV3OrderDetailStatus(self::GUEST_ORDER, 'processing');

        $this->assertSame('processing', $this->statusOf(self::GUEST_ORDER));
    }

    /** @return iterable<string, array{0: string}> the two endpoints that read the order's customer before they move it */
    public static function theTwoSellerStatusEndpoints(): iterable
    {
        yield 'the seller app' => ['v3'];
        yield 'the older seller app' => ['v2'];
    }

    #[DataProvider('theTwoSellerStatusEndpoints')]
    public function test_both_seller_apps_still_refuse_an_order_whose_customer_account_is_gone(string $version): void
    {
        $response = $version === 'v3'
            ? $this->deliverThroughSellerApiV3OrderDetailStatus(self::ORDER_OF_A_DELETED_CUSTOMER, 'processing')
            : $this->deliverThroughSellerApiV2(self::ORDER_OF_A_DELETED_CUSTOMER, 'processing');

        $this->assertSame(202, $response->getStatusCode());
        $this->assertSame(0, $response->getData(true)['success']);
        $this->assertSame('confirmed', $this->statusOf(self::ORDER_OF_A_DELETED_CUSTOMER));
    }

    public function test_the_vendor_panel_still_writes_a_real_status(): void
    {
        $response = $this->deliverThroughVendorPanel(self::SELLERS_ORDER, 'processing');

        $this->assertSame(1, $response->getData(true)['status']);
        $this->assertSame('processing', $this->statusOf(self::SELLERS_ORDER));
    }

    public function test_the_couriers_app_keeps_its_own_narrower_four(): void
    {
        $this->assertSame(403, $this->deliverThroughDeliveryManApp(self::SELLERS_ORDER, 'processing')->getStatusCode(),
            'a courier may not put an order back into the shop: that is a role rule, not a vocabulary');
        $this->assertSame('confirmed', $this->statusOf(self::SELLERS_ORDER));

        $accepted = ['delivered', 'canceled', 'returned', 'out_for_delivery'];
        foreach ($accepted as $status) {
            $this->assertContains($status, Order::ORDER_STATUSES, $status . ' is part of the whole vocabulary');
        }
    }

    public function test_the_bulk_action_keeps_its_own_narrower_five_and_names_no_word_the_column_cannot_hold(): void
    {
        $reflected = new \ReflectionClass(AdminOrderController::class);
        $bulk = $reflected->getConstant('BULK_STATUSES');

        $this->assertSame([], array_diff($bulk, Order::ORDER_STATUSES), 'the bulk list is a subset of the eight');
        $this->assertNotSame(Order::ORDER_STATUSES, $bulk, 'and a narrower one: it leaves out the statuses that need per-order input');

        $response = app(AdminOrderController::class)->bulkUpdateStatus(
            Request::create('/admin/orders/bulk-status', 'POST', ['ids' => [self::ADMINS_ORDER], 'order_status' => 'pending']),
            app(DeliveryManWalletService::class),
            app(OrderStatusHistoryService::class),
            app(RefundClaims::class),
        );

        $this->assertSame(422, $response->getStatusCode(), 'pending is one of the eight but not one a batch may set');
        $this->assertSame('confirmed', $this->statusOf(self::ADMINS_ORDER));
    }

    public function test_the_five_surfaces_read_one_list_and_hold_no_copy_of_it(): void
    {
        foreach ([
            'app/Http/Controllers/Admin/Order/OrderController.php',
            'app/Http/Controllers/Vendor/Order/OrderController.php',
            'app/Http/Controllers/RestAPI/v3/seller/OrderController.php',
            'app/Http/Controllers/RestAPI/v2/seller/OrderController.php',
        ] as $path) {
            $source = (string) file_get_contents(base_path($path));

            $this->assertStringContainsString('Order::ORDER_STATUSES', $source, $path . ' asks the model that owns the column');
            $this->assertStringNotContainsString("'pending', 'confirmed', 'processing', 'out_for_delivery'", $source,
                $path . ' holds no second copy of the vocabulary');
        }

        $this->assertSame(
            ['pending', 'confirmed', 'processing', 'out_for_delivery', 'delivered', 'canceled', 'returned', 'failed'],
            Order::ORDER_STATUSES,
        );
    }

    private function statusOf(int $orderId): string
    {
        return (string) DB::table('orders')->where('id', $orderId)->value('order_status');
    }
}
